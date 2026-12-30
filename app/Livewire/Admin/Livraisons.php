<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Models\AuditLog;
use App\Models\DeliveryZone;
use App\Models\ResourcePurchase;
use App\Services\LibrairieService;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/** Livres imprimés : commandes à préparer et à expédier, zones et frais de livraison. */
class Livraisons extends Page
{
    use WithPagination;

    #[Url(except: 'a_preparer')]
    public string $vue = 'a_preparer';

    public ?int $departId = null;

    public string $message = '';

    /** Zone en cours de saisie ; vide = formulaire fermé. */
    public array $z = [];

    public function updatedVue(): void
    {
        $this->resetPage();
    }

    private function commande(int $id): ResourcePurchase
    {
        abort_unless(auth()->user()->can('admin.finances'), 403);

        return ResourcePurchase::with('resource', 'student.user', 'onlinePayment')->where('support', 'papier')->where('status', 'valide')->findOrFail($id);
    }

    public function ouvrirDepart(int $id): void
    {
        $this->departId = $this->commande($id)->id;
        $this->message = '';
    }

    public function partir(LibrairieService $svc): void
    {
        $this->validate(['message' => 'nullable|string|max:300']);
        $svc->avancerLivraison($this->commande((int) $this->departId), trim($this->message) ?: null);
        $this->departId = null;
        $this->toast('L’acheteur est prévenu par e-mail.');
    }

    public function terminer(int $id, LibrairieService $svc): void
    {
        $x = $this->commande($id);
        abort_unless($x->delivery_status === 'expedie', 409);
        $svc->avancerLivraison($x);
        $this->toast('Commande terminée.');
    }

    public function editerZone(?int $id = null): void
    {
        abort_unless(auth()->user()->can('admin.finances'), 403);
        $x = $id ? DeliveryZone::findOrFail($id) : null;
        $this->z = ['id' => $id, 'name' => (string) $x?->name, 'fee' => $x?->fee ?? '', 'delay' => (string) $x?->delay, 'pickup' => (bool) $x?->pickup, 'abroad' => (bool) $x?->abroad, 'active' => $x?->active ?? true];
        $this->resetErrorBag();
    }

    public function enregistrerZone(): void
    {
        abort_unless(auth()->user()->can('admin.finances'), 403);
        $this->validate(['z.name' => 'required|string|max:120', 'z.fee' => 'required|integer|min:0|max:200000', 'z.delay' => 'nullable|string|max:80', 'z.pickup' => 'boolean', 'z.abroad' => 'boolean', 'z.active' => 'boolean'],
            [], ['z.name' => 'nom de la zone', 'z.fee' => 'frais', 'z.delay' => 'délai']);
        $x = DeliveryZone::updateOrCreate(['id' => $this->z['id'] ?? null], ['name' => trim($this->z['name']), 'fee' => (int) $this->z['fee'], 'delay' => trim((string) $this->z['delay']) ?: null, 'pickup' => (bool) $this->z['pickup'], 'abroad' => (bool) ($this->z['abroad'] ?? false), 'active' => (bool) $this->z['active']]);
        AuditLog::record('Zone de livraison enregistrée', $x->libelle().($x->active ? '' : ' — fermée'));
        $this->z = [];
        $this->toast('Zone enregistrée.');
    }

    public function closeModal(): void
    {
        $this->departId = null;
        $this->z = [];
    }

    public function render()
    {
        abort_unless(auth()->user()->can('admin.finances'), 403);
        $vue = isset(ResourcePurchase::LIVRAISON[$this->vue]) ? $this->vue : 'a_preparer';
        $q = ResourcePurchase::where('support', 'papier')->where('status', 'valide');

        return $this->page('livewire.admin.livraisons', [
            'items' => (clone $q)->with('resource.formations', 'student.user', 'onlinePayment')->where('delivery_status', $vue)->orderBy('id', $vue === 'livre' ? 'desc' : 'asc')->paginate(20),
            'n' => (clone $q)->selectRaw('delivery_status, COUNT(*) as n')->groupBy('delivery_status')->pluck('n', 'delivery_status'),
            'zones' => DeliveryZone::orderByDesc('active')->orderByDesc('pickup')->orderBy('fee')->get(),
            'depart' => $this->departId ? $this->commande($this->departId) : null,
        ], 'Livres à livrer', 'Administration <span class="sep">›</span> Finances <span class="sep">›</span> Livres à livrer');
    }
}
