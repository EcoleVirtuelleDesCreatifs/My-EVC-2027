<?php

namespace App\Livewire\Etudiant;

use App\Livewire\Page;
use App\Models\OnlinePayment;
use App\Services\OnlinePaymentService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/** Retour de la page XPaye : affiche le résultat, relu chez XPaye et jamais déduit de l'adresse. */
class PaiementRetour extends Page
{
    #[Locked]
    public int $id;

    public function mount(OnlinePayment $paiement): void
    {
        abort_unless($paiement->student_id === $this->student()->id, 404);
        $this->id = $paiement->id;
        $this->verifier(app(OnlinePaymentService::class));
    }

    public function verifier(OnlinePaymentService $svc): void
    {
        try {
            $svc->verifier($this->paiement());
        } catch (ValidationException) {
            // XPaye injoignable : la page réessaie, puis la vérification périodique prend le relais.
        }
    }

    private function paiement(): OnlinePayment
    {
        return OnlinePayment::with('resource', 'purchase', 'schedule', 'payment')->where('student_id', $this->student()->id)->findOrFail($this->id);
    }

    public function render()
    {
        return $this->page('livewire.etudiant.paiement-retour', ['x' => $this->paiement()], 'Mon paiement', 'Espace étudiant <span class="sep">›</span> Paiements');
    }
}
