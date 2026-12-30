<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Models\OnlinePayment;
use App\Services\OnlinePaymentService;
use App\Services\XpayeClient;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/** Suivi des paiements XPaye : montants, frais, incidents. */
class PaiementsEnLigne extends Page
{
    use WithPagination;

    #[Url(except: '')]
    public string $statut = '';

    public function updatedStatut(): void
    {
        $this->resetPage();
    }

    public function verifier(int $id, OnlinePaymentService $svc): void
    {
        abort_unless(auth()->user()->can('admin.finances'), 403);
        try {
            $x = $svc->verifier(OnlinePayment::findOrFail($id));
            $this->toast('Statut chez XPaye : '.OnlinePayment::STATUSES[$x->status][0].'.', $x->status === 'reussi' ? 'ok' : 'info');
        } catch (ValidationException $e) {
            $this->toast($e->getMessage(), 'warn');
        }
    }

    public function render(XpayeClient $client)
    {
        abort_unless(auth()->user()->can('admin.finances'), 403);
        $recus = OnlinePayment::where('livemode', true)->where('status', 'reussi');

        return $this->page('livewire.admin.paiements-en-ligne', [
            'items' => OnlinePayment::with('student.user', 'resource', 'purchase', 'schedule', 'payment')->when(isset(OnlinePayment::STATUSES[$this->statut]), fn ($q) => $q->where('status', $this->statut))->latest('id')->paginate(25),
            'total' => (int) (clone $recus)->sum('amount'), 'frais' => (int) (clone $recus)->sum('fee'), 'nb' => (clone $recus)->count(),
            'incidents' => OnlinePayment::where('status', 'a_verifier')->count(), 'actif' => $client->configured(), 'live' => $client->live(),
        ], 'Paiements en ligne', 'Administration <span class="sep">›</span> Finances <span class="sep">›</span> Paiements en ligne');
    }
}
