<?php

namespace App\Livewire\Jury;

use App\Models\StudioEvaluation;
use App\Services\JuryService;
use App\Support\Excellence;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Page privée d'un membre du jury : accusé de réception, projet, grille de notation. Accès par lien signé. */
#[Layout('layouts.entreprise')]
class Evaluation extends Component
{
    #[Locked]
    public int $evaluationId;

    public array $notes = [];

    public array $perso = [];

    public array $controles = [];

    public string $avis = '';

    public bool $desistement = false;

    public string $motif = '';

    public function mount(StudioEvaluation $evaluation): void
    {
        $this->evaluationId = $evaluation->id;
        $this->notes = array_fill_keys(array_keys(Excellence::STUDIO), null);
        $this->perso = $evaluation->groupe->membres->mapWithKeys(fn ($m) => [$m->id => null])->all();
        $this->controles = array_fill_keys(array_keys(Excellence::CONTROLES), false);
    }

    private function evaluation(): StudioEvaluation
    {
        return StudioEvaluation::with('membre', 'groupe.formation', 'groupe.membres.student.user')->findOrFail($this->evaluationId);
    }

    /** Un clic, et non la simple ouverture : les filtres de messagerie visitent parfois les liens. */
    public function confirmer(JuryService $svc): void
    {
        $svc->confirmerReception($this->evaluation());
    }

    public function envoyer(JuryService $svc): void
    {
        $e = $this->evaluation();
        abort_unless($e->ouverte() && $e->recu_at, 422);
        $m = $e->groupe->membres;
        $this->validate(Excellence::regles('notes', Excellence::STUDIO) + $m->mapWithKeys(fn ($x) => ['perso.'.$x->id => 'required|integer|min:0|max:100'])->all() + ['avis' => 'nullable|string|max:4000', 'controles.*' => 'boolean'],
            [], Excellence::libelles('notes', Excellence::STUDIO) + $m->mapWithKeys(fn ($x) => ['perso.'.$x->id => 'part personnelle de '.$x->student->user->name])->all());
        $svc->rendre($e, $this->notes, array_intersect_key($this->perso, $m->keyBy('id')->all()), array_intersect_key($this->controles, Excellence::CONTROLES), trim($this->avis) ?: null);
    }

    public function decliner(JuryService $svc): void
    {
        $this->validate(['motif' => 'nullable|string|max:300']);
        $svc->decliner($this->evaluation(), trim($this->motif) ?: null);
    }

    public function render()
    {
        return view('livewire.jury.evaluation', ['e' => $this->evaluation()])->layoutData(['title' => 'Jury Studio Creative', 'programme' => 'Jury Studio Creative']);
    }
}
