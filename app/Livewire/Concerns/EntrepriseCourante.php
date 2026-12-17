<?php

namespace App\Livewire\Concerns;

use App\Models\RecoCompany;
use App\Models\RecoProject;
use App\Notifications\Avis;

/** Entreprise du responsable connecté, revérifiée à chaque action : un accès coupé cesse aussitôt de fonctionner. */
trait EntrepriseCourante
{
    protected function company(): RecoCompany
    {
        $u = auth()->user()?->fresh();
        abort_unless($u && $u->status === 'actif' && $u->space() === 'entreprise' && $u->recoCompany, 403);

        return $u->recoCompany;
    }

    protected function projet(bool $modifiable = true): RecoProject
    {
        $p = $this->company()->current;
        abort_unless($p && (! $modifiable || $p->status === 'en_cours'), 422, 'Ce RECO 60 n\'est plus modifiable.');

        return $p;
    }

    protected function prevenir(RecoProject $p, string $titre, string $texte, string $ton = 'info', bool $mail = false): void
    {
        $p->student->user->notify(new Avis($titre, $texte, route('etudiant.reco'), 'fa-building', $ton, $mail));
    }
}
