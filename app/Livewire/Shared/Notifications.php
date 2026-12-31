<?php

namespace App\Livewire\Shared;

use App\Livewire\Page;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/** Une notification ouverte quitte la liste ; elle reste dans « Déjà ouvertes ». */
class Notifications extends Page
{
    use WithPagination;

    #[Url(except: 'nouvelles')]
    public string $vue = 'nouvelles';

    public function updatedVue(): void
    {
        $this->resetPage();
    }

    public function ouvrir(string $ids): void
    {
        $notifs = auth()->user()->notifications()->whereIn('id', explode(',', $ids))->get();
        abort_unless($notifs->isNotEmpty(), 404);
        $notifs->markAsRead();
        $this->dispatch('menu-actualiser');
        if ($url = $notifs->first()->data['url'] ?? null) {
            $this->redirect($url, navigate: true);
        }
    }

    /** Retire de la liste sans ouvrir la page concernée. */
    public function ranger(string $ids): void
    {
        auth()->user()->notifications()->whereIn('id', explode(',', $ids))->get()->markAsRead();
        $this->dispatch('menu-actualiser');
    }

    public function remettre(string $ids): void
    {
        auth()->user()->notifications()->whereIn('id', explode(',', $ids))->get()->markAsUnread();
        $this->dispatch('menu-actualiser');
        $this->toast('Notification remise dans la liste.');
    }

    public function toutLu(): void
    {
        auth()->user()->unreadNotifications->markAsRead();
        $this->resetPage();
        $this->dispatch('menu-actualiser');
        $this->toast('Toutes les notifications sont rangées dans « Déjà ouvertes ».');
    }

    public function render()
    {
        $archives = $this->vue === 'ouvertes';
        $u = auth()->user();
        $nb = ['nouvelles' => $u->unreadNotifications()->count(), 'ouvertes' => $u->readNotifications()->count()];
        $items = $archives ? $u->readNotifications()->reorder()->latest('read_at')->latest('id')->paginate(20) : $u->unreadNotifications()->paginate(20);
        // Regroupement : même titre + même destination = une seule ligne « × N ».
        $items->setCollection($items->getCollection()
            ->groupBy(fn ($n) => ($n->data['title'] ?? '').'|'.($n->data['url'] ?? ''))
            ->map(fn ($g) => ['n' => $g->first(), 'count' => $g->count(), 'ids' => $g->pluck('id')->implode(','),
                'unread' => $g->contains(fn ($x) => $x->read_at === null)])
            ->values());

        return $this->page('livewire.shared.notifications', compact('items', 'archives', 'nb'), 'Notifications', 'MY EVC <span class="sep">›</span> Notifications',
            $nb['nouvelles'] && ! $archives ? '<button class="btn btn-ghost t-cta" wire:click="toutLu"><i class="fa-solid fa-check-double"></i>Tout ranger</button>' : null);
    }
}
