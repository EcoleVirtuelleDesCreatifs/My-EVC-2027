<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Models\AuditLog;
use App\Models\Formation;
use App\Models\Resource;
use App\Models\User;
use App\Notifications\Avis;
use App\Support\ProjectBrief;
use App\Support\TexteRiche;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/** Gestion de la bibliothèque : administration (toutes formations) et formateurs (leur formation). */
class Bibliotheque extends Page
{
    use WithFileUploads, WithPagination;

    #[Url(except: '')]
    public string $q = '';

    #[Url(except: '')]
    public string $formation = '';

    #[Url(except: '')]
    public string $rayon = '';

    #[Url(except: '')]
    public string $statut = '';

    public bool $form = false;

    public ?int $editId = null;

    public array $r = [];

    public $fichier;

    public $couverture;

    public bool $retirerCouverture = false;

    public bool $notifier = true;

    public function updated($prop): void
    {
        if (in_array($prop, ['q', 'formation', 'rayon', 'statut'])) {
            $this->resetPage();
        }
        if ($prop === 'fichier' && $this->fichier) {
            $mo = $this->fichier->getSize() / 1048576;
            $this->r['format'] = strtoupper($this->fichier->getClientOriginalExtension());
            $this->r['size'] = $mo >= 1 ? number_format($mo, 1, ',', ' ').' Mo' : max(1, round($this->fichier->getSize() / 1024)).' Ko';
            $this->r['title'] = $this->r['title'] ?: str(pathinfo($this->fichier->getClientOriginalName(), PATHINFO_FILENAME))->replace(['-', '_'], ' ')->ucfirst()->value();
        }
    }

    /** Le prix se fixe dans l'administration ; un formateur ne le voit pas et ne le change pas. */
    protected function peutVendre(): bool
    {
        return auth()->user()->can('admin.bibliotheque');
    }

    protected static function reglesCouverture(): array
    {
        return ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:min_width=200,min_height=200,max_width=4500,max_height=4500'];
    }

    public function updatedCouverture(): void
    {
        $this->resetErrorBag('couverture');
        $check = validator(['couverture' => $this->couverture], ['couverture' => self::reglesCouverture()],
            ['couverture.dimensions' => 'L’image doit mesurer entre 200 et 4 500 pixels de côté.'], ['couverture' => 'image de couverture']);
        if ($check->fails()) {
            $this->reset('couverture');
            $this->addError('couverture', $check->errors()->first());
        }
        $this->retirerCouverture = false;
    }

    public function enleverCouverture(): void
    {
        $this->reset('couverture');
        $this->resetErrorBag('couverture');
        $this->retirerCouverture = true;
    }

    /** Formations gérées par l'utilisateur (null = toutes, y compris les ressources communes). */
    protected function scope(): ?array
    {
        return auth()->user()->space() === 'formateur' ? auth()->user()->taughtFormationIds() : null;
    }

    protected function query()
    {
        return Resource::with('formation', 'formations')->when($this->scope() !== null,
            fn ($q) => $q->where(fn ($w) => $w->whereIn('formation_id', $this->scope())
                ->orWhereHas('formations', fn ($f) => $f->whereIn('formations.id', $this->scope()))));
    }

    public function creer(): void
    {
        $this->r = ['title' => '', 'category' => 'ebooks', 'formation_ids' => $this->scope() ?? [], 'description' => '', 'source' => 'fichier', 'url' => '',
            'format' => '', 'size' => '', 'licence' => 'Réservé EVC', 'compatible' => '', 'essential' => false, 'published' => true, 'paid' => false, 'price' => '', 'public_sale' => true, 'numerique' => true, 'paper' => false, 'paper_price' => '', 'stock' => '', 'author' => '', 'pages' => '', 'seo_title' => '', 'seo_description' => ''];
        $this->reset('fichier', 'editId', 'couverture', 'retirerCouverture');
        $this->notifier = true;
        $this->resetErrorBag();
        $this->form = true;
    }

    public function modifier(int $id): void
    {
        $x = $this->query()->findOrFail($id);
        $this->r = $x->only(['title', 'category', 'description', 'url', 'format', 'size', 'licence', 'compatible', 'essential', 'published', 'public_sale', 'paper', 'paper_price', 'stock', 'author', 'pages', 'seo_title', 'seo_description'])
            + ['formation_ids' => $x->formations->pluck('id')->whenEmpty(fn () => collect([$x->formation_id])->filter())->values()->all(),
               'source' => $x->url ? 'lien' : 'fichier', 'paid' => $x->isPaid(), 'numerique' => $x->numerique() || ! $x->papier(), 'price' => $x->price];
        $this->r['description'] = TexteRiche::nettoyer($x->presentation(), false);
        $this->r = array_map(fn ($v) => $v ?? '', $this->r);
        $this->editId = $id;
        $this->reset('fichier', 'couverture', 'retirerCouverture');
        $this->resetErrorBag();
        $this->form = true;
    }

    public function enregistrer(): void
    {
        $lien = ($this->r['source'] ?? 'fichier') === 'lien';
        $scope = $this->scope();
        $x = $this->editId ? $this->query()->findOrFail($this->editId) : new Resource(['created_by' => auth()->id()]);
        $vente = $this->peutVendre() ? (bool) ($this->r['paid'] ?? false) : $x->isPaid();
        $papier = $this->peutVendre() ? $vente && ($this->r['paper'] ?? false) : $x->papier();
        $numerique = $this->peutVendre() ? $vente && ($this->r['numerique'] ?? true) : $x->numerique();
        $sansFichier = $papier && ! $numerique;   // livre imprimé seulement : aucun fichier à fournir
        if ($vente && ! $papier && ! $numerique) {
            throw \Illuminate\Validation\ValidationException::withMessages(['r.numerique' => 'Choisissez au moins un format : numérique, imprimé, ou les deux.']);
        }
        $this->validate([
            'r.source' => 'required|in:fichier,lien', 'r.essential' => 'boolean', 'r.published' => 'boolean',
            'r.title' => 'required|string|max:150', 'r.category' => 'required|in:'.implode(',', array_keys(Resource::CATEGORIES)),
            'r.formation_ids' => $scope !== null ? 'required|array|min:1' : 'nullable|array',
            'r.formation_ids.*' => $scope !== null ? 'required|in:'.implode(',', $scope) : 'required|exists:formations,id',
            'r.description' => TexteRiche::regles(5000, true), 'r.licence' => 'required|in:'.implode(',', Resource::LICENCES),
            'r.url' => $lien ? 'required|url:http,https|max:255' : 'nullable', 'r.format' => 'nullable|string|max:60', 'r.size' => 'nullable|string|max:30', 'r.compatible' => 'nullable|string|max:120',
            'fichier' => (! $lien && ! $x->path && ! $sansFichier ? 'required|' : 'nullable|').'file|max:51200',
            'couverture' => self::reglesCouverture(),
            'r.author' => 'nullable|string|max:120', 'r.pages' => 'nullable|integer|min:1|max:5000', 'r.seo_title' => 'nullable|string|max:60', 'r.seo_description' => 'nullable|string|max:160',
            'r.public_sale' => 'boolean', 'r.paid' => 'boolean', 'r.numerique' => 'boolean', 'r.paper' => 'boolean', 'r.stock' => 'nullable|integer|min:0|max:60000',
            'r.paper_price' => $this->peutVendre() && $papier ? 'required|integer|min:100|max:500000' : 'nullable', 'r.price' => $this->peutVendre() && $numerique ? 'required|integer|min:100|max:1000000' : 'nullable',
        ], ['r.price.required' => 'Indiquez le montant du livre.', 'r.paper_price.required' => 'Indiquez le prix du livre imprimé.', 'couverture.dimensions' => 'L’image doit mesurer entre 200 et 4 500 pixels de côté.'], ['r.author' => 'auteur', 'r.pages' => 'nombre de pages', 'r.seo_title' => 'titre pour Google', 'r.seo_description' => 'description pour Google', 'r.price' => 'montant', 'r.paper_price' => 'prix du livre imprimé', 'r.stock' => 'stock', 'couverture' => 'image de couverture', 'r.title' => 'titre', 'r.description' => 'description', 'r.url' => 'adresse du site officiel', 'r.formation_ids' => 'formations']);

        $formationIds = collect($this->r['formation_ids'] ?? [])->map(fn ($v) => (int) $v)->filter(fn ($id) => $id > 0)->unique()->values();
        $details = TexteRiche::nettoyer($this->r['description'], false);
        $resume = str(ProjectBrief::text($details))->squish()->value();
        $x->fill([
            'title' => $this->r['title'], 'category' => $this->r['category'], 'formation_id' => $formationIds->first(), 'details' => $details,
            'description' => mb_strlen($resume) > 300 ? mb_substr($resume, 0, 299).'…' : $resume,
            'format' => $this->r['format'] ?: ($sansFichier ? 'Livre imprimé' : ($lien ? 'Site officiel' : 'Fichier')), 'size' => $this->r['size'] ?: null, 'licence' => $this->r['licence'],
            'compatible' => $this->r['compatible'] ?: null, 'url' => $lien ? $this->r['url'] : null, 'essential' => (bool) $this->r['essential'], 'published' => (bool) $this->r['published'],
        ]);
        if ($this->fichier && ! $lien) {
            $extension = strtolower($this->fichier->getClientOriginalExtension());
            $extension = preg_match('/\A[a-z0-9]{1,12}\z/', $extension) ? $extension : 'bin';
            $path = $this->fichier->storeAs('library', str($this->r['title'])->slug().'-'.str()->uuid().'.'.$extension, 'local');
            if (! $path || ! Storage::disk('local')->exists($path)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['fichier' => 'Le stockage du fichier a échoué. Le fichier précédent est conservé. Réessayez ou contactez l’administration.']);
            }
            $x->path = $path;
            $bytes = $this->fichier->getSize();
            $x->size = $bytes >= 1048576 ? round($bytes / 1048576, 1).' Mo' : ceil($bytes / 1024).' Ko';
            if (! $this->r['format']) {
                $x->format = strtoupper($extension);
            }
        }
        if ($lien) {
            $x->path = null;
        }
        if ($this->peutVendre()) {
            $x->price = $numerique ? (int) $this->r['price'] : null;
            $x->paper = $papier;
            $x->paper_price = $papier ? (int) $this->r['paper_price'] : $x->paper_price;
            $x->stock = $papier && trim((string) ($this->r['stock'] ?? '')) !== '' ? (int) $this->r['stock'] : null;
            foreach (['author', 'pages', 'seo_title', 'seo_description'] as $k) {
                $x->$k = trim((string) ($this->r[$k] ?? '')) ?: null;
            }
            $x->public_sale = (bool) ($this->r['public_sale'] ?? true);
        }
        $ancienne = $x->cover_image;
        if ($this->couverture) {
            $x->cover_image = Resource::rangerCouverture($this->couverture)
                ?? throw \Illuminate\Validation\ValidationException::withMessages(['couverture' => 'Cette image n’a pas pu être enregistrée. Essayez un autre fichier JPG, PNG ou WebP.']);
        } elseif ($this->retirerCouverture) {
            $x->cover_image = null;
        }
        $isNew = ! $x->exists;
        $x->save();
        if ($ancienne !== $x->cover_image) {
            Resource::supprimerCouverture($ancienne);
        }
        $x->formations()->sync($formationIds);

        if ($isNew && $x->published && $this->notifier) {
            $users = User::role('etudiant')->whereHas('student', fn ($s) => $s->actifs()
                ->when($formationIds->isNotEmpty(), fn ($q) => $q->whereHas('enrollments', fn ($e) => $e->whereIn('formation_id', $formationIds)->where('enrollments.status', 'en_cours'))))->get();
            $users->each->notify(new Avis('Nouvelle ressource', '« '.$x->title.' » est disponible dans votre bibliothèque.', route('etudiant.bibliotheque'), 'fa-book-bookmark', 'lav'));
        }
        AuditLog::record($isNew ? 'Ressource ajoutée' : 'Ressource modifiée', 'Bibliothèque — '.$x->title);
        $this->form = false;
        $this->toast($isNew ? ($x->published ? '« '.$x->title.' » est publiée.' : 'Ressource enregistrée en brouillon.') : 'Ressource mise à jour.');
    }

    public function publier(int $id): void
    {
        $x = $this->query()->findOrFail($id);
        $x->update(['published' => ! $x->published]);
        AuditLog::record($x->published ? 'Ressource publiée' : 'Ressource masquée', 'Bibliothèque — '.$x->title);
        $this->toast($x->published ? 'Ressource publiée.' : 'Ressource repassée en brouillon.', $x->published ? 'ok' : 'info');
    }

    public function supprimer(int $id): void
    {
        $x = $this->query()->findOrFail($id);
        if ($x->purchases()->exists()) {
            $this->toast('Ce livre a des achats : repassez-le en brouillon. Les acheteurs gardent leur accès.', 'info');

            return;
        }
        Resource::supprimerCouverture($x->cover_image);
        if ($x->path) {
            Storage::disk('local')->delete($x->path);
        }
        $x->delete();
        AuditLog::record('Ressource supprimée', 'Bibliothèque — '.$x->title);
        $this->toast('Ressource supprimée.');
    }

    public function closeModal(): void
    {
        $this->form = false;
    }

    public function render()
    {
        $base = $this->query();
        $all = (clone $base)->get();
        $items = (clone $base)
            ->when($this->q, fn ($q) => $q->where('title', 'like', "%{$this->q}%"))
            ->when($this->formation !== '', fn ($q) => $this->formation === 'ALL' ? $q->whereNull('formation_id')
                : $q->where(fn ($w) => $w->where('formation_id', $this->formation)->orWhereHas('formations', fn ($f) => $f->where('formations.id', $this->formation))))
            ->when($this->rayon, fn ($q) => $q->where('category', $this->rayon))
            ->when($this->statut, fn ($q) => $q->where('published', $this->statut === 'pub'))
            ->latest()->paginate(20);
        $formations = Formation::active()->when($this->scope(), fn ($q, $ids) => $q->whereIn('id', $ids))->get();
        $trainer = auth()->user()->space() === 'formateur';

        return $this->page('livewire.admin.bibliotheque', compact('all', 'items', 'formations', 'trainer'),
            $trainer ? 'Bibliothèque de ma formation' : 'Bibliothèque des étudiants',
            ($trainer ? 'Espace formateur' : 'Administration <span class="sep">›</span> Contenus').' <span class="sep">›</span> Bibliothèque',
            '<a class="btn btn-primary t-cta" href="'.route(($trainer ? 'formateur' : 'admin').'.ressource.nouvelle').'" wire:navigate><i class="fa-solid fa-plus"></i>Ajouter une ressource</a>');
    }
}
