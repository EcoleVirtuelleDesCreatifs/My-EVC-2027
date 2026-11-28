<?php

namespace App\Livewire\Shared;

use App\Livewire\Page;
use Livewire\WithPagination;

class Notifications extends Page
{
    use WithPagination;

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

    public function toutLu(): void
    {
        auth()->user()->unreadNotifications->markAsRead();
        $this->dispatch('menu-actualiser');
        $this->toast('Toutes les notifications sont lues.');
    }

    public function render()
    {
        $items = auth()->user()->notifications()->paginate(20);
        // Regroupement : même titre + même destination = une seule ligne « × N ».
        $items->setCollection($items->getCollection()
            ->groupBy(fn ($n) => ($n->data['title'] ?? '').'|'.($n->data['url'] ?? ''))
            ->map(fn ($g) => ['n' => $g->first(), 'count' => $g->count(), 'ids' => $g->pluck('id')->implode(','),
                'unread' => $g->contains(fn ($x) => $x->read_at === null)])
            ->values());

        return $this->page('livewire.shared.notifications', compact('items'), 'Notifications', 'MY EVC <span class="sep">›</span> Notifications',
            auth()->user()->unreadNotifications()->exists() ? '<button class="btn btn-ghost t-cta" wire:click="toutLu"><i class="fa-solid fa-check-double"></i>Tout marquer comme lu</button>' : null);
    }
}
