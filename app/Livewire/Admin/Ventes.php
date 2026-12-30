<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Models\ResourcePurchase;
use App\Services\LibrairieService;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/** Ventes de livres : vérification des paiements déclarés par les étudiants. */
class Ventes extends Page
{
    use WithPagination;

    #[Url(except: 'en_attente')]
    public string $vue = 'en_attente';

    public ?int $refusId = null;

    public string $motif = '';

    public function updatedVue(): void
    {
        $this->resetPage();
    }

    private function achat(int $id): ResourcePurchase
    {
        abort_unless(auth()->user()->can('admin.finances'), 403);

        return ResourcePurchase::with('resource', 'student.user')->where('status', 'en_attente')->findOrFail($id);
    }

    public function valider(int $id, LibrairieService $svc): void
    {
        $svc->valider($this->achat($id));
        $this->toast('Paiement confirmé : l’étudiant peut télécharger son livre.');
    }

    public function ouvrirRefus(int $id): void
    {
        $this->refusId = $this->achat($id)->id;
        $this->motif = '';
        $this->resetErrorBag();
    }

    public function refuser(LibrairieService $svc): void
    {
        $this->validate(['motif' => 'required|string|min:5|max:300']);
        $svc->refuser($this->achat((int) $this->refusId), $this->motif);
        $this->refusId = null;
        $this->toast('Paiement refusé : l’étudiant est prévenu.', 'info');
    }

    public function closeModal(): void
    {
        $this->refusId = null;
    }

    public function render()
    {
        abort_unless(auth()->user()->can('admin.finances'), 403);
        $vue = isset(ResourcePurchase::STATUSES[$this->vue]) ? $this->vue : 'en_attente';

        return $this->page('livewire.admin.ventes', [
            'items' => ResourcePurchase::with('resource.formations', 'student.user')->where('status', $vue)->latest()->paginate(20),
            'n' => ResourcePurchase::selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
            'total' => (int) ResourcePurchase::where('status', 'valide')->sum('amount'),
            'mois' => (int) ResourcePurchase::where('status', 'valide')->where('decided_at', '>=', now()->startOfMonth())->sum('amount'),
        ], 'Ventes de livres', 'Administration <span class="sep">›</span> Finances <span class="sep">›</span> Ventes de livres');
    }
}
