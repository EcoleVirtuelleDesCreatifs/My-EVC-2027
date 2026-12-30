<?php

namespace App\Livewire\Etudiant;

use App\Livewire\Page;
use App\Models\Payment;
use App\Models\Resource;
use App\Models\Setting;
use App\Services\LibrairieService;
use App\Services\OnlinePaymentService;
use App\Support\AchatsLivres;
use App\Support\StatsLivres;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;

/** Bibliothèque numérique : livres rangés par rayon, recherche, fiche du livre, « Mon étagère ». */
class Bibliotheque extends Page
{
    use ChoixFormation, WithFileUploads;

    #[Url(except: '')]
    public string $rayon = '';

    #[Url(except: '')]
    public string $q = '';

    #[Url(except: 'recent')]
    public string $tri = 'recent';

    #[Url(as: 'livre')]
    public ?int $ficheId = null;

    public bool $achat = false;

    public string $moyen = '';

    public string $reference = '';

    public $preuve;

    /** Commande du livre imprimé. */
    public bool $papier = false;

    public array $commande = [];

    public function choisirRayon(string $k): void
    {
        $this->rayon = $k;
        $this->q = '';
    }

    public function mount(): void
    {
        $this->compterConsultation();   // fiche ouverte directement par un lien
    }

    private function compterConsultation(): void
    {
        $s = $this->student();
        if ($this->ficheId && Resource::visibleFor($s->formations->pluck('id')->all())->whereKey($this->ficheId)->exists()) {
            StatsLivres::consulter($this->ficheId, $s->id);
        }
    }

    public function voir(int $id): void
    {
        $this->ficheId = $id;
        $this->reset('achat', 'moyen', 'reference', 'preuve');
        $this->papier = false;
        $this->resetErrorBag();
        $this->compterConsultation();
    }

    /** Ouvre la commande du livre imprimé, avec les coordonnées déjà connues. */
    public function commanderPapier(): void
    {
        $s = $this->student();
        $this->commande = ['quantite' => 1, 'zone' => '', 'telephone' => (string) $s->user->phone, 'ville' => (string) $s->city, 'adresse' => '', 'pays' => '', 'precision' => ''];
        $this->papier = true;
    }

    public function payerPapier(OnlinePaymentService $svc): void
    {
        $s = $this->student();
        $livre = Resource::visibleFor($s->formations->pluck('id')->all())->findOrFail((int) $this->ficheId);
        abort_unless($livre->papier(), 404);
        $this->redirect($svc->payerLivre($s, $livre, $this->commande));
    }

    /** Ouvre le formulaire de paiement dans la fiche du livre. */
    public function acheter(): void
    {
        $this->achat = true;
    }

    public function payerEnLigne(OnlinePaymentService $svc): void
    {
        $s = $this->student();
        $livre = Resource::visibleFor($s->formations->pluck('id')->all())->findOrFail((int) $this->ficheId);
        abort_unless($livre->numerique(), 404);
        $this->redirect($svc->payerLivre($s, $livre));
    }

    public function envoyerAchat(LibrairieService $svc): void
    {
        $s = $this->student();
        $livre = Resource::visibleFor($s->formations->pluck('id')->all())->findOrFail((int) $this->ficheId);
        abort_unless($livre->numerique(), 404);
        abort_if(app(OnlinePaymentService::class)->disponiblePour($s), 403);   // paiement en ligne actif : seul chemin d'achat
        $this->validate([
            'moyen' => 'required|in:'.implode(',', Payment::METHODS),
            'reference' => $this->moyen === 'Espèces' ? 'nullable|string|max:80' : 'required_without:preuve|nullable|string|max:80',
            'preuve' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
        ], ['moyen.required' => 'Choisissez votre moyen de paiement.', 'reference.required_without' => 'Indiquez la référence de la transaction ou joignez une capture.'],
            ['moyen' => 'moyen de paiement', 'reference' => 'référence', 'preuve' => 'preuve de paiement']);
        $svc->declarer($s, $livre, $this->moyen, trim($this->reference), $this->preuve ?: null);
        $this->reset('achat', 'moyen', 'reference', 'preuve');
        $this->toast('Paiement transmis. Vous serez prévenu dès que votre livre est disponible.');
    }

    public function closeModal(): void
    {
        $this->reset('papier', 'ficheId', 'achat', 'moyen', 'reference', 'preuve');
        $this->resetErrorBag();
    }

    public function render()
    {
        $s = $this->student();
        $achats = $s->purchases()->where('support', 'numerique')->get()->keyBy('resource_id');
        $payes = $achats->where('status', 'valide')->keys()->all();
        $all = Resource::where(fn ($q) => $q->where(fn ($w) => $w->visibleFor($this->formationIds()))->orWhereIn('id', $payes))->with('formation', 'formations')->get();
        $got = $s->downloads()->pluck('resource_id')->merge($payes)->unique()->values()->all();
        $sort = fn ($c) => match ($this->tri) {
            'populaire' => $c->sortByDesc('downloads_count'), 'az' => $c->sortBy('title', SORT_NATURAL | SORT_FLAG_CASE), default => $c->sortByDesc('created_at'),
        };
        $q = mb_strtolower(trim($this->q));
        $view = match (true) {
            $q !== '' => ['mode' => 'grid', 'title' => 'Résultats pour « '.$this->q.' »', 'items' => $sort($all->filter(fn ($r) => str_contains(mb_strtolower($r->title.' '.$r->description.' '.$r->format.' '.$r->categoryLabel()), $q)))],
            $this->rayon === 'achats' => ['mode' => 'achats'],
            $this->rayon === 'mes' => ['mode' => 'grid', 'title' => 'Mon étagère', 'plate' => '<i class="fa-solid fa-bookmark"></i>', 'items' => $sort($all->whereIn('id', $got))],
            $this->rayon !== '' => ['mode' => 'grid', 'title' => Resource::CATEGORIES[$this->rayon][0] ?? '', 'plate' => 'Rayon '.(array_search($this->rayon, array_keys(Resource::CATEGORIES)) + 1), 'items' => $sort($all->where('category', $this->rayon))],
            default => ['mode' => 'shelves'],
        };
        $shelves = [];
        if ($view['mode'] === 'shelves') {
            $shelves[] = ['<i class="fa-solid fa-star"></i>', 'Indispensables de votre formation', $all->where('essential', true), null];
            $shelves[] = ['<i class="fa-solid fa-cart-shopping"></i>', 'Livres en vente', $sort($all->filter->isPaid()->whereNotIn('id', $payes)), null];
            $shelves[] = ['<i class="fa-solid fa-wand-magic-sparkles"></i>', 'Nouveautés', $sort($all->filter->isNew()), null];
            $i = 0;
            foreach (Resource::CATEGORIES as $k => $c) {
                $shelves[] = ['Rayon '.++$i, $c[0], $sort($all->where('category', $k)), $k];
            }
        }
        $counts = $all->countBy('category');
        $fiche = $this->ficheId ? $all->firstWhere('id', $this->ficheId) : null;
        $historique = AchatsLivres::pour($s);
        $wa = Setting::get('whatsapp_ci');
        $vitrine = $sort($all->where('category', 'ebooks'))->take(4);
        $lastUpdate = $all->max('created_at');

        return $this->page('livewire.etudiant.bibliotheque', compact('s', 'all', 'got', 'view', 'shelves', 'counts', 'fiche', 'vitrine', 'lastUpdate', 'achats', 'payes', 'wa', 'historique') + ['zones' => $fiche?->papierDisponible() ? \App\Models\DeliveryZone::actives()->get() : collect(), 'partage' => $fiche?->partageable() && app(OnlinePaymentService::class)->disponiblePublic(), 'enLigne' => app(OnlinePaymentService::class)->disponiblePour($s), 'total' => $fiche?->numerique() ? OnlinePaymentService::total((int) $fiche->price) : 0],
            'Bibliothèque', 'Espace étudiant <span class="sep">›</span> Bibliothèque');
    }
}
