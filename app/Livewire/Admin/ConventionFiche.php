<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Models\Convention;
use App\Services\ConventionService;

/** Contrôle d'une e-convention : l'administration fait avancer l'état de validation. */
class ConventionFiche extends Page
{
    public Convention $convention;

    public string $message = '';

    /** Notes reportées depuis la fiche de notation signée. */
    public array $notes = [];

    public function decider(string $decision, ConventionService $svc): void
    {
        $this->validate(['message' => 'nullable|string|max:2000']);
        try {
            $svc->decider($this->convention, $decision, $this->message, $this->notes);
        } finally {
            $this->convention->refresh();
        }
        $this->reset('message', 'notes');
        $this->resetErrorBag();
        $this->toast('Étape enregistrée. L’étudiant est prévenu.');
    }

    public function ouvrirDepot(ConventionService $svc): void
    {
        try {
            $svc->ouvrirDepot($this->convention);
        } finally {
            $this->convention->refresh();
        }
        $this->toast('Dépôt ouvert. L’étudiant est prévenu.');
    }

    public function annulerDispense(ConventionService $svc): void
    {
        $svc->annulerDispense($this->convention);
        $this->convention->refresh();
        $this->toast('Dispense annulée. L’étudiant est prévenu.');
    }

    public function render()
    {
        $c = $this->convention->load('student.user', 'student.promotion', 'formation', 'validator', 'files', 'events.user');

        return $this->page('livewire.admin.convention-fiche', ['c' => $c], 'Convention de '.$c->student->user->name, 'Administration <span class="sep">›</span> <a href="'.route('admin.conventions').'" wire:navigate>E-conventions</a>');
    }
}
