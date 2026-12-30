<?php

namespace App\Livewire;

use App\Models\OnlinePayment;
use App\Services\OnlinePaymentService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Commande d'un livre par un acheteur sans compte : état du paiement, relu chez XPaye, puis livre et reçu. */
#[Layout('layouts.entreprise')]
class CommandeLivre extends Component
{
    #[Locked]
    public string $token;

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->verifier(app(OnlinePaymentService::class));
    }

    public function verifier(OnlinePaymentService $svc): void
    {
        try {
            $svc->verifier($this->commande());
        } catch (ValidationException) {
            // XPaye injoignable : la page réessaie, puis la vérification périodique prend le relais.
        }
    }

    private function commande(): OnlinePayment
    {
        return OnlinePayment::with('resource', 'purchase')->where('buyer_token', $this->token)->firstOrFail();
    }

    public function render()
    {
        return view('livewire.commande-livre', ['x' => $this->commande()])->layoutData(['title' => 'Mon livre', 'programme' => 'Librairie EVC']);
    }
}
