<?php

namespace App\Livewire\Etudiant;

use App\Livewire\Page;
use App\Models\Student;
use App\Models\StudioGroupe;
use App\Models\StudioIntensif;
use App\Models\StudioMembre;
use App\Services\ExcellenceService;
use Livewire\WithFileUploads;

/** EVC Excellence côté étudiant : conditions, groupe du Studio Creative et passage au Studio Intensif. */
class Excellence extends Page
{
    use WithFileUploads;

    public const MIMES = 'pdf,zip,jpg,jpeg,png,webp,ppt,pptx,doc,docx,mp4';

    public $fichier = null;

    public string $lien = '';

    public string $message = '';

    public string $part = '';

    public ?int $depot = null;

    public ?int $report = null;

    public string $motif = '';

    /** Rubrique affichée dès que l'étudiant a une session activée, un groupe ou un passage. */
    public static function visible(Student $s): bool
    {
        return $s->formations->contains(fn ($f) => ExcellenceService::concerne($s, $f))
            || StudioMembre::where('student_id', $s->id)->exists() || StudioIntensif::where('student_id', $s->id)->exists();
    }

    public function mount(): void
    {
        abort_unless(self::visible($this->student()), 404);
    }

    private function groupe(int $id): StudioGroupe
    {
        return StudioGroupe::with('membres.student.user', 'formation')->whereHas('membres', fn ($q) => $q->where('student_id', $this->student()->id))->findOrFail($id);
    }

    public function ouvrirDepot(int $id): void
    {
        $g = $this->groupe($id);
        abort_unless(in_array($g->status, StudioGroupe::DEPOT, true), 422);
        $this->resetErrorBag();
        $this->depot = $g->id;
        $this->lien = (string) $g->lien;
        $this->message = (string) $g->message;
        $this->part = (string) $g->membres->firstWhere('student_id', $this->student()->id)->part;
    }

    public function deposer(ExcellenceService $svc): void
    {
        $g = $this->groupe((int) $this->depot);
        $this->validate(['fichier' => ($g->path || trim($this->lien) !== '' ? 'nullable' : 'required').'|file|max:20480|mimes:'.self::MIMES, 'lien' => 'nullable|url:https,http|max:500', 'message' => 'nullable|string|max:3000', 'part' => 'required|string|min:20|max:3000'],
            ['fichier.required' => 'Joignez un fichier ou indiquez un lien.', 'fichier.max' => 'Le fichier ne doit pas dépasser 20 Mo. Pour un fichier plus lourd, donnez un lien.', 'part.required' => 'Décrivez votre part exacte dans le projet.', 'part.min' => 'Décrivez votre part en quelques phrases.'], ['lien' => 'lien']);
        $s = $this->student();
        $path = $this->fichier?->store('studio/'.$g->id, 'local');
        $svc->deposer($g, $s, $path, $this->fichier?->getClientOriginalName(), trim($this->lien) ?: null, trim($this->message) ?: null, trim($this->part));
        $this->closeModal();
        $this->toast('Projet déposé. L’équipe le contrôle avant le jury.');
    }

    public function ouvrirReport(int $id): void
    {
        $p = StudioIntensif::where('student_id', $this->student()->id)->findOrFail($id);
        abort_unless($p->peutDemanderReport(), 422);
        $this->report = $p->id;
        $this->motif = '';
    }

    public function demanderReport(ExcellenceService $svc): void
    {
        $this->validate(['motif' => 'required|string|min:10|max:2000'], ['motif.required' => 'Expliquez votre motif.', 'motif.min' => 'Expliquez votre motif en une phrase au moins.']);
        $svc->demanderReport(StudioIntensif::with('student.user')->where('student_id', $this->student()->id)->findOrFail((int) $this->report), trim($this->motif));
        $this->closeModal();
        $this->toast('Demande envoyée. Votre passage reste prévu tant que l’équipe n’a pas répondu.');
    }

    public function closeModal(): void
    {
        $this->reset('fichier', 'lien', 'message', 'part', 'depot', 'report', 'motif');
        $this->resetErrorBag();
    }

    public function render(ExcellenceService $svc)
    {
        $s = $this->student()->load('enrollments.promotion', 'promotion', 'schedules', 'payments');
        $bilans = $s->formations->filter(fn ($f) => ExcellenceService::concerne($s, $f))->map(fn ($f) => ['f' => $f] + $svc->bilan($s, $f))->values();
        $membres = StudioMembre::with('groupe.formation', 'groupe.evaluations', 'groupe.membres.student.user')->where('student_id', $s->id)->latest('id')->get();
        $passages = StudioIntensif::with('formation')->where('student_id', $s->id)->latest('starts_at')->get();

        return $this->page('livewire.etudiant.excellence', compact('s', 'bilans', 'membres', 'passages'), 'EVC Excellence', 'Espace étudiant <span class="sep">›</span> EVC Excellence');
    }
}
