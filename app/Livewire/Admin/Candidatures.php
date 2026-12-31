<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Models\Candidature;
use App\Support\Inscrits;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

class Candidatures extends Page
{
    use WithPagination;

    #[Url(except: 'actives')]
    public string $etape = 'actives';

    #[Url(except: '')]
    public string $q = '';

    public function updated($prop): void
    {
        if (in_array($prop, ['etape', 'q'])) {
            $this->resetPage();
        }
    }

    public function render()
    {
        $counts = Candidature::saufAnciens()->selectRaw('stage, count(*) as n')->groupBy('stage')->pluck('n', 'stage');
        $raisons = Inscrits::raisons();
        $etape = $this->etape === 'activee' ? 'inscrits' : $this->etape;
        $items = Candidature::with('files')
            ->when(! in_array($etape, ['inscrits', 'toutes', 'qualifiees', 'saop'], true), fn ($q) => $q->admission())
            ->when($etape === 'inscrits', fn ($q) => $q->whereIn('id', array_keys($raisons)))
            ->when($this->etape === 'actives', fn ($q) => $q->whereNotIn('stage', ['paiement', 'refusee']))
            // Une recherche porte aussi sur les anciens dossiers : personne ne devient introuvable.
            ->when(in_array($this->etape, ['actives', 'recue'], true) && ! $this->q, fn ($q) => $q->saufAnciens())
            ->when($this->etape === 'anciens', fn ($q) => $q->anciens())
            ->when($this->etape === 'qualifiees', fn ($q) => $q->whereIn('stage', ['eligible', 'test', 'paiement', 'activee']))
            ->when($this->etape === 'saop', fn ($q) => $q->whereNotNull('saop_submitted_at'))
            ->when($this->etape === 'evaluer', fn ($q) => $q->aEvaluer())
            ->when(! in_array($etape, ['inscrits', 'actives', 'toutes', 'qualifiees', 'saop', 'evaluer', 'anciens']), fn ($q) => $q->where('stage', $this->etape))
            ->when($this->q, fn ($q) => $q->where(fn ($w) => $w->where('reference', 'like', "%{$this->q}%")->orWhere('first_name', 'like', "%{$this->q}%")
                ->orWhere('last_name', 'like', "%{$this->q}%")->orWhere('email', 'like', "%{$this->q}%")->orWhere('phone', 'like', "%{$this->q}%")))
            // Les dossiers reçus d'abord, puis les dossiers déjà traités (tests à évaluer en tête).
            ->orderByRaw("case when stage = 'recue' then 0 when stage = 'eligible' and (saop_submitted_at is not null or saop_started_at <= ?) then 1 else 2 end", [now()->subMinutes(30)->toDateTimeString()])
            ->latest()->latest('id')->paginate(15);
        $groupes = in_array($this->etape, ['actives', 'toutes'], true);

        return $this->page('livewire.admin.candidatures', compact('items', 'counts', 'groupes', 'raisons', 'etape') + ['anciens' => Candidature::anciens()->count(), 'aEvaluer' => Candidature::aEvaluer()->count()], 'Préinscriptions', 'Administration <span class="sep">›</span> Préinscriptions');
    }
}
