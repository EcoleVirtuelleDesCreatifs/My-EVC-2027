<?php

namespace App\Livewire\Gestion;

use App\Livewire\Concerns\PorteeFormations;
use App\Livewire\Page;
use App\Models\AuditLog;
use App\Models\Quiz as QuizModel;
use Livewire\Attributes\Url;

class Quiz extends Page
{
    use PorteeFormations;

    #[Url(except: '')]
    public string $formation = '';

    #[Url(except: 'quiz')]
    public string $vue = 'quiz';

    /** Résultats : reussi, arepasser ou vide. */
    #[Url(except: '')]
    public string $resultat = '';

    #[Url(as: 'q', except: '')]
    public string $cherche = '';

    public bool $form = false;

    public array $q = [];

    public function creer(): void
    {
        $this->q = ['formation_id' => $this->listeFormations()->first()?->id, 'title' => '', 'description' => '', 'duration_min' => 15, 'attempts_allowed' => 2, 'pass_percent' => 60, 'required' => false];
        $this->resetErrorBag();
        $this->form = true;
    }

    public function enregistrer()
    {
        $this->validate(['q.formation_id' => 'required|exists:formations,id', 'q.title' => 'required|string|max:150', 'q.description' => 'nullable|string|max:2000',
            'q.duration_min' => 'required|integer|min:1|max:240', 'q.attempts_allowed' => 'required|integer|min:1|max:10', 'q.pass_percent' => 'required|integer|min:1|max:100', 'q.required' => 'boolean'],
            [], ['q.title' => 'titre', 'q.duration_min' => 'durée', 'q.attempts_allowed' => 'tentatives', 'q.pass_percent' => 'seuil de réussite']);
        $this->verifierFormation((int) $this->q['formation_id']);
        $quiz = QuizModel::create($this->q + ['created_by' => auth()->id(), 'published' => false]);
        AuditLog::record('Quiz créé', $quiz->title);
        session()->flash('toast', 'Quiz créé : ajoutez maintenant les questions.');

        return $this->redirect(gestion_route('quiz.editeur', $quiz), navigate: true);
    }

    public function supprimer(int $id): void
    {
        $quiz = QuizModel::withCount('attempts')->findOrFail($id);
        $this->verifierFormation($quiz->formation_id);
        AuditLog::record('Quiz supprimé', $quiz->title.' ('.$quiz->questions()->count().' question(s), '.$quiz->attempts_count.' passage(s))');
        $quiz->delete();
        $this->toast('Quiz « '.$quiz->title.' » supprimé.');
    }

    public function closeModal(): void
    {
        $this->form = false;
    }

    /** Par formation : chaque étudiant, sa meilleure note à chaque quiz, sa moyenne et son dernier passage. */
    private function resultats(): \Illuminate\Support\Collection
    {
        $quiz = QuizModel::with(['formation', 'attempts' => fn ($a) => $a->whereNotNull('submitted_at')->select('id', 'quiz_id', 'student_id', 'score', 'total', 'percent', 'submitted_at')])
            ->when($this->formationsGerees(), fn ($q, $ids) => $q->whereIn('formation_id', $ids))->when($this->formation, fn ($q) => $q->where('formation_id', $this->formation))
            ->where(fn ($q) => $q->where('published', true)->orWhereHas('attempts', fn ($a) => $a->whereNotNull('submitted_at')))->oldest()->get()->groupBy('formation_id');
        $terme = mb_strtolower(trim($this->cherche));

        return $quiz->map(function ($liste) use ($terme) {
            $f = $liste->first()->formation;
            $essais = $liste->flatMap->attempts->groupBy('student_id');
            $lignes = \App\Models\Student::with('user', 'formations', 'certificates', 'schedules', 'payments')->where(fn ($q) => $q->whereIn('id', $essais->keys())
                ->orWhere(fn ($w) => $w->where('status', 'actif')->whereHas('enrollments', fn ($e) => $e->where('formation_id', $f->id))))->get()
                ->when($terme !== '', fn ($c) => $c->filter(fn ($s) => str_contains(mb_strtolower($s->user->name.' '.$s->matricule), $terme)))
                ->map(function ($s) use ($liste, $essais) {
                    $parQuiz = ($essais->get($s->id) ?? collect())->groupBy('quiz_id');
                    $notes = $liste->filter(fn ($q) => $parQuiz->has($q->id))->map(function ($q) use ($parQuiz) {
                        $best = $parQuiz[$q->id]->sortByDesc('percent')->first();

                        return ['quiz' => $q, 'percent' => $best->percent, 'score' => $best->score, 'total' => $best->total, 'fois' => $parQuiz[$q->id]->count(), 'reussi' => $best->percent >= $q->pass_percent];
                    })->values();

                    return ['s' => $s, 'notes' => $notes, 'moyenne' => $notes->isNotEmpty() ? (int) round($notes->avg('percent')) : null, 'dernier' => $parQuiz->flatten(1)->max('submitted_at')];
                })
                ->when($this->resultat === 'reussi', fn ($c) => $c->filter(fn ($r) => $r['notes']->isNotEmpty() && $r['notes']->every('reussi')))
                ->when($this->resultat === 'arepasser', fn ($c) => $c->filter(fn ($r) => $r['notes']->contains('reussi', false)));

            return ['f' => $f, 'n' => $liste->count(), 'passes' => $lignes->filter(fn ($r) => $r['notes']->isNotEmpty())->sortByDesc('moyenne')->values(),
                'attente' => $this->resultat ? collect() : $lignes->filter(fn ($r) => $r['notes']->isEmpty())->sortBy(fn ($r) => $r['s']->user->name)->values()];
        })->sortBy(fn ($g) => [$g['f']->position ?? 999, $g['f']->short_name])->values();
    }

    public function render()
    {
        $fids = $this->formationsGerees();
        $groupes = QuizModel::with('formation')->withCount(['questions', 'attempts as passages' => fn ($a) => $a->whereNotNull('submitted_at')])
            ->withAvg(['attempts as moyenne' => fn ($a) => $a->whereNotNull('submitted_at')], 'percent')
            ->when($fids, fn ($q, $ids) => $q->whereIn('formation_id', $ids))->when($this->formation, fn ($q) => $q->where('formation_id', $this->formation))->latest()->get()
            ->groupBy('formation_id')
            ->map(fn ($qs) => ['f' => $qs->first()->formation, 'items' => $qs])
            ->sortBy(fn ($g) => [$g['f']->position ?? 999, $g['f']->short_name])->values();

        return $this->page('livewire.gestion.quiz', ['groupes' => $groupes, 'resultats' => $this->vue === 'resultats' ? $this->resultats() : collect(), 'formations' => $this->listeFormations()], 'Quiz', $this->filAriane('Quiz'),
            '<button class="btn btn-primary t-cta" wire:click="creer"><i class="fa-solid fa-plus"></i>Nouveau quiz</button>');
    }
}
