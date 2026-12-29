<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Models\Convention;
use App\Models\Formation;
use App\Models\Student;
use App\Services\ConventionService;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/** E-conventions : file d'attente de validation, suivi des stages et étudiants qui n'ont pas commencé. */
class Conventions extends Page
{
    use WithPagination;

    public const VUES = ['traiter' => 'À traiter', 'cours' => 'En cours', 'acquis' => 'Stages validés', 'sans' => 'Pas commencé'];

    #[Url(except: 'traiter')]
    public string $vue = 'traiter';

    #[Url(except: '')]
    public string $formation = '';

    #[Url(except: '')]
    public string $q = '';

    public ?string $dispenser = null;   // « studentId-formationId »

    public string $motif = '';

    public function updated(string $name): void
    {
        if (in_array($name, ['vue', 'formation', 'q'], true)) {
            $this->resetPage();
        }
    }

    public function ouvrirDispense(int $studentId, int $formationId): void
    {
        $this->resetErrorBag();
        $this->motif = '';
        $this->dispenser = $studentId.'-'.$formationId;
    }

    public function confirmerDispense(ConventionService $svc): void
    {
        $this->validate(['dispenser' => ['required', 'regex:/^\d+-\d+$/'], 'motif' => 'required|string|max:1000'], ['motif.required' => 'Indiquez le motif de la dispense.']);
        [$sid, $fid] = array_map('intval', explode('-', $this->dispenser));
        $svc->dispenser(Student::with('user', 'formations')->findOrFail($sid), Formation::findOrFail($fid), trim($this->motif));
        $this->dispenser = null;
        $this->toast('Dispense enregistrée. L’étudiant est prévenu.');
    }

    public function closeModal(): void
    {
        $this->reset('dispenser', 'motif');
    }

    public function render()
    {
        $base = fn () => Convention::query()->when($this->formation, fn ($q) => $q->where('formation_id', $this->formation))
            ->when(trim($this->q) !== '', fn ($q) => $q->where(fn ($w) => $w->where('company_name', 'like', '%'.trim($this->q).'%')->orWhere('number', 'like', '%'.trim($this->q).'%')
                ->orWhereHas('student', fn ($s) => $s->where('matricule', 'like', '%'.trim($this->q).'%')->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.trim($this->q).'%')))));
        $filtre = fn ($q, $vue) => match ($vue) {
            'traiter' => $q->whereIn('status', Convention::A_TRAITER),
            'acquis' => $q->whereIn('status', Convention::ACQUIS),
            default => $q->whereNotIn('status', [...Convention::A_TRAITER, ...Convention::ACQUIS]),
        };
        $sans = $this->sansConvention();
        $counts = ['traiter' => $filtre($base(), 'traiter')->count(), 'cours' => $filtre($base(), 'cours')->count(), 'acquis' => $filtre($base(), 'acquis')->count(), 'sans' => $sans->count()];
        $rows = $this->vue === 'sans' ? null : $filtre($base(), $this->vue)->with('student.user', 'formation')
            ->orderBy('updated_at', $this->vue === 'traiter' ? 'asc' : 'desc')->paginate(25);

        return $this->page('livewire.admin.conventions', ['rows' => $rows, 'sans' => $sans, 'counts' => $counts, 'formations' => Formation::active()->get()],
            'E-conventions de stage', 'Administration <span class="sep">›</span> Scolarité <span class="sep">›</span> E-conventions');
    }

    /** Étudiants actifs soumis au stage et sans aucune convention : [étudiant, formation]. */
    private function sansConvention()
    {
        return Student::with('user', 'formations', 'enrollments.promotion', 'promotion', 'conventions')->where('status', 'actif')
            ->when(trim($this->q) !== '', fn ($q) => $q->where(fn ($w) => $w->where('matricule', 'like', '%'.trim($this->q).'%')->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.trim($this->q).'%'))))
            ->get()->flatMap(fn ($s) => $s->formations
                ->filter(fn ($f) => (! $this->formation || $f->id == $this->formation) && ! $s->conventions->contains('formation_id', $f->id) && $s->stageRequis($f))
                ->map(fn ($f) => ['s' => $s, 'f' => $f]))->sortBy(fn ($r) => $r['s']->user->name)->values();
    }
}
