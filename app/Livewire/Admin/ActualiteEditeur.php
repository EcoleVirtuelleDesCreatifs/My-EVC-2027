<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Models\AuditLog;
use App\Models\News;
use App\Models\NewsletterSubscriber;
use App\Models\ProjectFile;
use App\Models\RecoCompany;
use App\Notifications\ActualiteNewsletter;
use App\Support\ProjectBrief;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;

/** Éditeur d'article pleine page : couverture, titre, chapeau, texte et images, brouillon enregistré tout seul. */
class ActualiteEditeur extends Page
{
    use WithFileUploads;

    public const MAX_TEXTE = 40000;

    #[Locked]
    public ?int $newsId = null;

    /** Couverture à l'ouverture : la configuration de l'éditeur ne doit pas changer pendant l'écriture, sinon il se relance. */
    #[Locked]
    public string $coverOuverture = '';

    public array $n = [];

    public $couverture = null;

    /** Réception d'une image à placer dans le texte ; les images acceptées rejoignent aussitôt `images`. */
    public array $nouvellesImages = [];

    public array $images = [];

    /** Images déjà rangées pendant cette session d'écriture : nom provisoire → adresse définitive. */
    #[Locked]
    public array $rangees = [];

    public function mount(?int $id = null, ?int $entreprise = null): void
    {
        $this->autoriser();
        $entreprise ??= request()->integer('entreprise') ?: null;
        $co = ! $id && $entreprise ? RecoCompany::with('pages', 'article')->findOrFail($entreprise) : null;
        // Une entreprise n'a qu'un article de présentation : s'il existe, on le reprend.
        $id ??= $co?->article?->id;
        $x = $id ? News::findOrFail($id) : new News(['title' => '', 'category' => 'Vie de l\'école', 'excerpt' => '', 'body' => '']);
        $this->newsId = $x->id;
        $this->coverOuverture = (string) $x->cover;
        $this->n = ['title' => $x->title, 'category' => $x->category, 'label' => (string) $x->label, 'excerpt' => $x->excerpt,
            'body' => $x->body ? News::sanitizeBody($x->body) : '', 'featured' => (bool) $x->featured,
            'newsletter' => ! $x->dejaParue(), 'date' => (string) $x->published_at?->format('Y-m-d\TH:i'), 'entreprise' => (string) $x->reco_company_id];
        if ($co && ! $x->exists) {
            $this->n = ['category' => 'RECO 60', 'entreprise' => (string) $co->id, 'newsletter' => false] + $co->trameArticle() + $this->n;
        }
    }

    private function autoriser(): void
    {
        abort_unless(auth()->user()->can('admin.actualites'), 403);
    }

    public function updatedCouverture(): void
    {
        $this->autoriser();
        $this->resetErrorBag('couverture');
        if ($this->couverture && ($check = validator(['couverture' => $this->couverture], ['couverture' => 'image|mimes:jpg,jpeg,png,webp|max:5120'], [], ['couverture' => 'image de couverture']))->fails()) {
            $this->reset('couverture');
            $this->addError('couverture', $check->errors()->first());
        }
    }

    private function regleImage(): string
    {
        return 'file|max:'.(ProjectFile::IMAGE_MAX_MB * 1024).'|extensions:'.implode(',', ProjectFile::IMAGES).'|mimes:'.implode(',', ProjectFile::IMAGES);
    }

    public function updatedNouvellesImages(): void
    {
        $this->autoriser();
        $this->resetErrorBag('images');
        foreach ($this->nouvellesImages as $file) {
            if (validator(['image' => $file], ['image' => $this->regleImage()])->fails()) {
                $this->addError('images', '« '.$file->getClientOriginalName().' » n’est pas une image valide (JPG, PNG, WebP ou GIF, '.ProjectFile::IMAGE_MAX_MB.' Mo max.) et ne sera pas enregistrée.');
            } else {
                $this->images[] = $file;
            }
        }
        $this->reset('nouvellesImages');
    }

    /** Enregistre sans publier. Un titre suffit ; l'article reste invisible sur le site. */
    public function enregistrerBrouillon(bool $auto = false): array
    {
        $this->autoriser();
        $x = $this->article();
        abort_if((bool) $x->published_at, 409);
        $this->valider(false);
        $nouveau = ! $x->exists;
        $this->remplir($x)->save();
        $this->newsId = $x->id;
        if ($nouveau || ! $auto) {
            AuditLog::record($nouveau ? 'Article commencé' : 'Brouillon enregistré', $x->title);
        }

        return ['url' => route('admin.actualite.modifier', $x->id), 'heure' => now()->format('H:i')];
    }

    /** Publie l'article, le programme si la date est à venir, ou met à jour un article déjà en ligne. */
    public function publier(): bool
    {
        $this->autoriser();
        $x = $this->article();
        $this->valider(true, (bool) $x->cover);
        $enLigne = (bool) $x->published_at;
        $this->remplir($x);
        // Une date laissée telle quelle garde l'heure exacte de première publication.
        $date = $this->n['date'] ? Carbon::parse($this->n['date']) : null;
        if ($date && $x->published_at?->format('Y-m-d H:i') !== $date->format('Y-m-d H:i')) {
            $x->published_at = $date;
        }
        $x->published_at ??= now();
        $programme = $x->published_at->isFuture();
        DB::transaction(function () use ($x) {
            if ($x->featured) {
                News::where('id', '!=', $x->id ?? 0)->where('featured', true)->toBase()->update(['featured' => false]);
            }
            $x->save();
        });
        $this->newsId = $x->id;
        AuditLog::record($enLigne ? 'Actualité modifiée' : ($programme ? 'Actualité programmée' : 'Actualité publiée'), $x->title);
        // Pas d'e-mail pour un article programmé : le lien ne répondrait pas encore.
        $envoyes = $this->n['newsletter'] && ! $programme ? $this->diffuserNewsletter($x) : 0;
        session()->flash('toast', ($enLigne && ! $programme ? 'Article mis à jour.' : ($programme ? 'Article programmé pour le '.$x->published_at->translatedFormat('j F Y à H:i').'.' : 'Article publié.'))
            .($envoyes ? " Newsletter envoyée à $envoyes abonné".($envoyes > 1 ? 's' : '').'.' : ''));
        $this->redirectRoute($this->retour(), navigate: true);

        return true;
    }

    /** Retire l'article du site en gardant son texte, son adresse et ses lecteurs. */
    public function depublier(): bool
    {
        $this->autoriser();
        $x = $this->article();
        $this->valider(false);
        $this->remplir($x)->fill(['published_at' => null, 'featured' => false])->save();
        AuditLog::record('Actualité retirée du site', $x->title);
        session()->flash('toast', 'Article retiré du site : il est de nouveau en brouillon.');
        $this->redirectRoute('admin.actualite.modifier', $x->id, navigate: true);

        return true;
    }

    private function retour(): string
    {
        return ($this->n['entreprise'] ?? '') && auth()->user()->can('admin.reco') ? 'admin.reco.entreprises' : 'admin.actualites';
    }

    private function article(): News
    {
        return $this->newsId ? News::findOrFail($this->newsId) : new News();
    }

    private function valider(bool $complet, bool $aCouverture = false): void
    {
        $requis = $complet ? 'required' : 'nullable';
        $this->validate([
            'n.title' => 'required|string|max:180', 'n.category' => 'required|string|max:60', 'n.label' => 'nullable|string|max:60',
            'n.excerpt' => $requis.'|string|max:400', 'n.body' => $requis.'|string|max:100000', 'n.date' => 'nullable|date',
            'n.entreprise' => 'nullable|integer|exists:reco_companies,id', 'n.featured' => 'boolean', 'n.newsletter' => 'boolean', 'images.*' => $this->regleImage(),
            'couverture' => ($complet && ! $aCouverture ? 'required' : 'nullable').'|image|mimes:jpg,jpeg,png,webp|max:5120',
        ], [
            'n.title.required' => 'Donnez un titre à l’article.', 'n.excerpt.required' => 'Rédigez le chapeau : une ou deux phrases qui résument l’article.',
            'n.body.required' => 'Rédigez le texte de l’article avant de le publier.', 'couverture.required' => 'Ajoutez une image de couverture.',
        ], ['n.title' => 'titre', 'n.category' => 'catégorie', 'n.excerpt' => 'chapeau', 'n.body' => 'texte', 'n.date' => 'date', 'couverture' => 'image de couverture', 'images.*' => 'image']);
        $texte = ProjectBrief::text(News::sanitizeBody((string) $this->n['body']));
        if ($complet && $texte === '') {
            throw ValidationException::withMessages(['n.body' => 'Rédigez le texte de l’article avant de le publier.']);
        }
        if (mb_strlen($texte) > self::MAX_TEXTE) {
            throw ValidationException::withMessages(['n.body' => 'Le texte dépasse 40 000 caractères.']);
        }
    }

    private function remplir(News $x): News
    {
        // L'adresse suit le titre tant que l'article n'a jamais été en ligne ; ensuite elle ne bouge plus.
        if (! $x->exists || (! $x->dejaParue() && $x->title !== trim($this->n['title']))) {
            $x->slug = News::slugLibre($this->n['title'], $x->id);
        }
        $x->fill(['title' => trim($this->n['title']), 'category' => trim($this->n['category']), 'label' => trim((string) $this->n['label']) ?: null,
            'excerpt' => trim((string) $this->n['excerpt']), 'body' => $this->rangerImages(News::sanitizeBody((string) $this->n['body'], true)), 'featured' => (bool) $this->n['featured'], 'reco_company_id' => $this->n['entreprise'] ?: null]);
        if ($this->couverture) {
            $x->cover = '/storage/'.$this->couverture->store('actualites', 'public');
            $this->reset('couverture');
        }
        $x->cover ??= '';

        return $x;
    }

    /** Range dans l'espace public les images ajoutées au texte et écrit leur adresse définitive. */
    private function rangerImages(string $body): string
    {
        $envoyees = collect($this->images)->keyBy(fn ($file) => $file->getFilename());

        return ProjectBrief::mapImages($body, function (string $src) use ($envoyees) {
            if (! str_starts_with($src, ProjectBrief::TEMP_IMAGE)) {
                return $src;
            }
            $nom = rawurldecode(substr($src, strlen(ProjectBrief::TEMP_IMAGE)));
            if (! isset($this->rangees[$nom]) && ($file = $envoyees->get($nom))) {
                $this->rangees[$nom] = '/storage/'.$file->store('actualites/images', 'public');
            }

            return $this->rangees[$nom] ?? null;
        });
    }

    /* Diffuse l'actualité par e-mail aux abonnés de la newsletter (désabonnés exclus). */
    private function diffuserNewsletter(News $x): int
    {
        $abonnes = NewsletterSubscriber::actifs()->get();
        foreach ($abonnes as $abonne) {
            Notification::route('mail', $abonne->email)->notify(new ActualiteNewsletter($x, $abonne));
        }
        $x->update(['newsletter_sent_at' => now()]);
        AuditLog::record('Newsletter envoyée', $x->title.' — '.$abonnes->count().' abonné(s)');

        return $abonnes->count();
    }

    public function render()
    {
        $article = $this->article();
        $etat = ! $article->published_at ? 'brouillon' : ($article->published_at->isFuture() ? 'programme' : 'publie');

        return $this->page('livewire.admin.actualite-editeur', ['article' => $article, 'etat' => $etat, 'retour' => $this->retour(), 'entreprises' => RecoCompany::orderBy('name')->get(['id', 'name']), 'abonnes' => NewsletterSubscriber::actifs()->count(),
            'categories' => collect(['Vie de l\'école', 'Partenariats', 'Studio Creative', 'Événements', 'Engagement', 'Résultats', 'Innovation', 'RECO 60'])->merge(News::distinct()->pluck('category'))->unique()->values()],
            $etat === 'brouillon' ? 'Rédiger un article' : 'Modifier l’article', 'Administration <span class="sep">›</span> Contenus <span class="sep">›</span> Éditeur d’article');
    }
}
