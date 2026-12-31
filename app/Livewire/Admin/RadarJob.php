<?php

namespace App\Livewire\Admin;

use App\Models\JobLead;
use App\Models\JobRadarSource;
use App\Services\Radar\Annuaire;
use App\Services\Radar\Lecteur;
use App\Services\Radar\RadarJob as Radar;
use App\Services\Radar\Reglages;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Radar Job EVC : tri des annonces repérées, avant leur transfert vers les offres des étudiants. */
class RadarJob extends Component
{
    use WithPagination;

    public const ONGLETS = ['trier' => 'À trier', 'gardee' => 'Gardées', 'transferee' => 'Transférées', 'ecartee' => 'Écartées', 'toutes' => 'Toutes les annonces'];

    #[Url(as: 'radar', except: 'trier')]
    public string $onglet = 'trier';

    #[Url(except: '')]
    public string $metier = '';

    #[Url(except: '')]
    public string $zone = '';

    #[Url(except: '')]
    public string $source = '';

    public string $recherche = '';

    public ?int $ouvert = null;

    public bool $coller = false;

    public string $collerTexte = '';

    public string $collerUrl = '';

    public string $collerTitre = '';

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('admin.etudiants'), 403);
    }

    public function updated($p): void
    {
        if (in_array($p, ['onglet', 'metier', 'zone', 'source', 'recherche'], true)) {
            $this->resetPage();
            $this->ouvert = null;
        }
    }

    /** Appelée site par site depuis l'écran, pour montrer l'avancement. */
    public function scanner(string $cle, Radar $radar): array
    {
        abort_unless(isset(Reglages::sources()[$cle]), 404);
        $s = JobRadarSource::find($cle);
        if ($s && (! $s->active || $s->pause_jusqua?->isFuture() || $s->passage_at?->gt(now()->subMinutes(10)))) {
            return ['nouvelles' => 0, 'utiles' => 0];   // site en pause ou lu il y a moins de dix minutes
        }
        $r = $radar->scanner($cle);

        return ['nouvelles' => $r['nouvelles'], 'utiles' => $r['utiles']];
    }

    public function basculerSource(string $cle): void
    {
        abort_unless(isset(Reglages::sources()[$cle]), 404);
        $s = JobRadarSource::firstOrNew(['cle' => $cle]);
        $s->fill(['active' => ! $s->active, 'pause_jusqua' => null])->save();
    }

    public function ouvrir(int $id): void
    {
        $this->ouvert = $this->ouvert === $id ? null : $id;
    }

    public function classer(int $id, string $statut): void
    {
        abort_unless(in_array($statut, ['nouvelle', 'gardee', 'ecartee'], true), 422);
        JobLead::whereKey($id)->where('status', '!=', 'transferee')->update(['status' => $statut]);
        $this->ouvert = null;
        $this->dispatch('toast', message: ['nouvelle' => 'Annonce remise à trier.', 'gardee' => 'Annonce gardée.', 'ecartee' => 'Annonce écartée.'][$statut]);
    }

    public function transferer(int $id): void
    {
        $this->dispatch('radar-transferer', lead: $id);
    }

    public function ajouter(Radar $radar): void
    {
        $this->validate(['collerTexte' => 'required|string|min:30|max:12000', 'collerUrl' => ['nullable', 'url:http,https', 'max:700'], 'collerTitre' => 'nullable|string|max:190'],
            ['collerTexte.required' => 'Collez le texte de l’annonce.', 'collerTexte.min' => 'Le texte est trop court pour être analysé.', 'collerUrl.url' => 'Le lien doit commencer par https://']);
        $lead = $radar->ajouter($this->collerTexte, $this->collerUrl, $this->collerTitre);
        $this->reset('coller', 'collerTexte', 'collerUrl', 'collerTitre', 'metier', 'zone', 'source', 'recherche');
        $this->onglet = ['transferee' => 'transferee', 'ecartee' => 'ecartee', 'nouvelle' => 'toutes'][$lead->status] ?? 'gardee';
        $this->ouvert = $lead->id;
        $this->dispatch('toast', message: $lead->wasRecentlyCreated ? 'Annonce analysée et ajoutée aux offres gardées.' : 'Cette annonce est déjà dans le radar.');
    }

    public function closeModal(): void
    {
        $this->coller = false;
    }

    public function render()
    {
        $q = trim($this->recherche);
        $base = JobLead::visible()
            ->when($this->metier, fn ($x) => $x->whereJsonContains('formations', $this->metier))
            ->when(isset(Lecteur::ZONES[$this->zone]), fn ($x) => $x->zone($this->zone))
            ->when($this->source, fn ($x) => $x->where('source', $this->source))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('title', 'like', "%$q%")->orWhere('company', 'like', "%$q%")->orWhere('location', 'like', "%$q%")));
        $leads = (clone $base)
            ->when($this->onglet === 'trier', fn ($x) => $x->aTrier())
            ->when(in_array($this->onglet, ['gardee', 'transferee', 'ecartee'], true), fn ($x) => $x->where('status', $this->onglet))
            ->when($this->onglet === 'trier', fn ($x) => $x->orderByRaw('date(created_at) desc')->orderByDesc('score'))
            ->latest('id')->paginate(12);
        $etats = JobRadarSource::all()->keyBy('cle');

        return view('livewire.admin.radar-job', ['reglages' => Reglages::tout(),
            'leads' => $leads, 'etats' => $etats, 'sources' => Reglages::sources(), 'annuaire' => Annuaire::liens($this->metier),
            'compteurs' => ['trier' => JobLead::aTrier()->count()] + JobLead::selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status')->all() + ['toutes' => JobLead::visible()->count()],
            'aujourdhui' => JobLead::visible()->where('created_at', '>=', now()->startOfDay())->count(),
            'dernier' => $etats->max('passage_at'),
            'formations' => Reglages::noms(),
        ]);
    }
}
