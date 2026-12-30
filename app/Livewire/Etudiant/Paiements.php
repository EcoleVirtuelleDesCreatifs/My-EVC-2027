<?php

namespace App\Livewire\Etudiant;

use App\Livewire\Page;
use App\Models\Setting;
use App\Services\OnlinePaymentService;
use App\Support\AchatsLivres;

class Paiements extends Page
{
    /** Aucun montant ne vient du navigateur : l'échéance et la somme sont calculées par le serveur. */
    public function payerTranche(OnlinePaymentService $svc): void
    {
        $this->redirect($svc->payerTranche($this->student()));
    }

    public function render()
    {
        $s = $this->student();
        $s->refreshAllocation();
        $s->load('payments', 'schedules.formation');
        $schedules = $s->scheduleRows();
        $wa = Setting::get('whatsapp_ci');

        $svc = app(OnlinePaymentService::class);
        $enLigne = $svc->disponiblePour($s);
        $tranche = $enLigne ? $svc->tranche($s) : null;

        return $this->page('livewire.etudiant.paiements', compact('s', 'schedules', 'wa', 'enLigne', 'tranche') + ['total' => $tranche ? $svc->total($tranche->remaining() + $tranche->penaltyDue()) : 0, 'penalite' => $tranche?->penaltyDue() ?? 0, 'historique' => AchatsLivres::pour($s)->where('paye', '>', 0)], 'Paiements', 'Espace étudiant <span class="sep">›</span> Paiements');
    }
}
