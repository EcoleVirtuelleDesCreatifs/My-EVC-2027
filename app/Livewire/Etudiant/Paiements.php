<?php

namespace App\Livewire\Etudiant;

use App\Livewire\Page;
use App\Models\Setting;
use App\Services\OnlinePaymentService;

class Paiements extends Page
{
    public $montant = null;

    public function mount(): void
    {
        $s = $this->student();
        $this->montant = $s->nextSchedule()?->remaining();
    }

    public function payerEnLigne(OnlinePaymentService $svc): void
    {
        $this->validate(['montant' => 'required|integer|min:1'], [], ['montant' => 'montant']);
        $this->redirect($svc->payerFormation($this->student(), (int) $this->montant));
    }

    public function render()
    {
        $s = $this->student();
        $s->refreshAllocation();
        $s->load('payments', 'schedules.formation');
        $schedules = $s->scheduleRows();
        $wa = Setting::get('whatsapp_ci');

        return $this->page('livewire.etudiant.paiements', compact('s', 'schedules', 'wa') + ['enLigne' => app(OnlinePaymentService::class)->disponiblePour($s)], 'Paiements', 'Espace étudiant <span class="sep">›</span> Paiements');
    }
}
