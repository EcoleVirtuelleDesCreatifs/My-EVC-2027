<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/** Entreprise partenaire du RECO 60. Son responsable reçoit une invitation, puis crée son compte « Entreprise ». */
class RecoCompany extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['access_token', 'access_hash'];

    public const PLATFORMS = ['Facebook', 'Instagram', 'TikTok', 'LinkedIn', 'YouTube', 'WhatsApp Business', 'Site web', 'Autre'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'access_token' => 'encrypted', 'last_access_at' => 'datetime', 'invited_at' => 'datetime', 'accepted_at' => 'datetime', 'declined_at' => 'datetime'];
    }

    public function pages(): HasMany
    {
        return $this->hasMany(RecoPage::class)->orderBy('id');
    }

    public function projects(): HasMany
    {
        return $this->hasMany(RecoProject::class)->latest('id');
    }

    /** Attribution en cours : une entreprise n'accueille qu'un étudiant à la fois. */
    public function current(): HasOne
    {
        return $this->hasOne(RecoProject::class)->whereIn('status', RecoProject::OPEN)->latest('id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(RecoDocument::class)->orderBy('title');
    }

    /** Article qui présente l'entreprise sur le site. */
    public function article(): HasOne
    {
        return $this->hasOne(News::class)->latestOfMany();
    }

    /** Article prérempli depuis la fiche. Rien de privé : ni téléphone, ni besoin, ni objectifs, ni notes. */
    public function trameArticle(): array
    {
        $bloc = fn (string $titre, ?string $texte) => blank($texte) ? '' : '<h2>'.e($titre).'</h2>'.collect(preg_split('/\R\s*\R/u', trim($texte)))->map(fn ($p) => '<p>'.nl2br(e(trim($p)), false).'</p>')->implode('');
        $corps = $bloc('Qui est '.$this->name.' ?', $this->description).$bloc('Ses produits et services', $this->products).$bloc('À qui s’adresse l’entreprise', $this->audience);
        $infos = collect(['Adresse' => collect([$this->address, $this->city])->filter()->implode(', '), 'Horaires' => $this->hours])->filter(fn ($v) => filled($v))->map(fn ($v, $k) => '<li><strong>'.$k.' :</strong> '.e($v).'</li>');
        $liens = $this->pages->filter(fn ($p) => filled($p->url))->map(fn ($p) => [$p->platform.' : '.$p->name, $p->url])->when(filled($this->website), fn ($c) => $c->prepend(['Site web', $this->website]))
            ->map(fn ($l) => '<li><a href="'.e($l[1]).'">'.e($l[0]).'</a></li>');
        $liste = $infos->values()->concat($liens->values())->implode('');

        return [
            'title' => Str::limit($this->name.', entreprise partenaire de la RECO 60', 177),
            'excerpt' => Str::limit($this->name.($this->sector ? ' ('.$this->sector.')' : '').($this->city ? ', à '.$this->city.',' : '').' participe à la RECO 60, le programme de l’École Virtuelle des Créatifs qui confie à un étudiant la communication d’une entreprise pendant 60 jours.', 397),
            'body' => ($corps ?: '<h2>'.e('Qui est '.$this->name.' ?').'</h2><p><br></p>').($liste ? '<h2>Infos pratiques</h2><ul>'.$liste.'</ul>' : ''),
        ];
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? '/storage/'.ltrim($this->logo_path, '/') : null;
    }

    /* ---------- Saisie des pages, commune à l'administration et au responsable ---------- */

    public const TELEPHONE = '/^(\D*\d){8,15}\D*$/';

    public const REGLES_PAGES = ['pages' => 'array|max:20', 'pages.*.platform' => 'required|in:Facebook,Instagram,TikTok,LinkedIn,YouTube,WhatsApp Business,Site web,Autre', 'pages.*.name' => 'required|string|max:150',
        'pages.*.url' => 'nullable|url:http,https|max:500', 'pages.*.followers_start' => 'nullable|integer|min:0|max:2000000000'];

    public const MESSAGES = ['c.manager_phone.regex' => 'Saisissez un numéro WhatsApp valide.', 'pages.*.url.url' => 'Le lien doit commencer par https://', 'c.website.url' => 'L\'adresse doit commencer par https://'];

    public const LIBELLES = ['c.website' => 'site web', 'logo' => 'logo', 'c.name' => 'nom de l\'entreprise', 'c.manager_name' => 'nom du responsable', 'c.manager_phone' => 'numéro WhatsApp', 'c.manager_email' => 'e-mail', 'pages.*.name' => 'nom de la page', 'pages.*.followers_start' => 'abonnés au départ'];

    public const EFFECTIFS = ['1 personne', '2 à 5', '6 à 20', '21 à 50', 'Plus de 50'];

    /** Règles communes de la fiche (administration et responsable). */
    public static function reglesFiche(): array
    {
        $long = 'nullable|string|max:3000';

        return [
            'c.name' => 'required|string|max:150', 'c.sector' => 'nullable|string|max:120', 'c.city' => 'nullable|string|max:120', 'c.address' => 'nullable|string|max:200',
            'c.website' => 'nullable|url:http,https|max:250', 'c.hours' => 'nullable|string|max:200', 'c.team_size' => 'nullable|in:'.implode(',', self::EFFECTIFS),
            'c.description' => $long, 'c.products' => $long, 'c.audience' => $long, 'c.tone' => $long, 'c.to_avoid' => $long, 'c.need' => $long, 'c.objectives' => $long,
            'c.brand_colors' => 'nullable|string|max:200', 'c.manager_name' => 'required|string|max:120', 'c.manager_role' => 'nullable|string|max:120',
            'c.manager_phone' => ['required', 'string', 'max:40', 'regex:'.self::TELEPHONE], 'logo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
        ] + self::REGLES_PAGES;
    }

    /** Retire les lignes laissées vides et normalise les nombres d'abonnés. */
    public static function nettoyerPages(array $pages): array
    {
        $pages = array_values(array_filter($pages, fn ($p) => ($p['id'] ?? null) || trim(($p['name'] ?? '').($p['url'] ?? '')) !== ''));

        return array_map(fn ($p) => ['followers_start' => ($p['followers_start'] ?? '') === '' ? null : $p['followers_start']] + $p, $pages);
    }

    public function enregistrerPages(array $pages): void
    {
        $garde = [];
        foreach ($pages as $p) {
            $page = ($p['id'] ?? null) ? $this->pages()->findOrFail($p['id']) : $this->pages()->make();
            $page->fill(['platform' => $p['platform'], 'name' => trim($p['name']), 'url' => trim((string) $p['url']) ?: null, 'followers_start' => $p['followers_start']])->save();
            $garde[] = $page->id;
        }
        $this->pages()->whereNotIn('id', $garde)->delete();
    }

    /** Rubriques que le responsable remplit : [champ => libellé]. */
    public const FICHE = ['logo_path' => 'logo', 'description' => 'présentation', 'sector' => 'secteur', 'city' => 'ville', 'products' => 'produits et services', 'audience' => 'clients visés', 'tone' => 'ton', 'need' => 'besoin', 'objectives' => 'objectifs', 'hours' => 'horaires'];

    /** Rubriques encore vides. */
    public function manquants(): array
    {
        return array_values(array_filter(self::FICHE, fn ($l, $k) => blank($this->$k), ARRAY_FILTER_USE_BOTH));
    }

    public function completude(): int
    {
        return (int) round((1 - count($this->manquants()) / count(self::FICHE)) * 100);
    }

    /* ---------- Invitation ---------- */

    public const INVITATION_JOURS = 30;

    /** État du responsable : [libellé, ton]. */
    public function etatResponsable(): array
    {
        return match (true) {
            $this->user?->status === 'suspendu' => ['Accès coupé', 'bad'],
            (bool) $this->user_id => ['Compte actif', 'ok'],
            (bool) $this->declined_at => ['Invitation refusée', 'bad'],
            (bool) $this->access_hash && $this->invitationExpiree() => ['Invitation expirée', 'warn'],
            (bool) $this->access_hash => ['En attente de réponse', 'info'],
            default => ['Pas encore invité', 'mute'],
        };
    }

    public function invitationExpiree(): bool
    {
        return ! $this->invited_at || $this->invited_at->copy()->addDays(self::INVITATION_JOURS)->isPast();
    }

    public function messageInvitation(): string
    {
        return 'Bonjour '.$this->manager_name.', bonne nouvelle : « '.$this->name.' » a été sélectionnée pour le programme RECO 60 de l\'École Virtuelle des Créatifs. Un étudiant travaillera gratuitement avec vous pendant 60 jours. Pour accepter et créer votre espace : '.$this->lien().' (lien personnel, valable '.self::INVITATION_JOURS.' jours).';
    }

    public static function parJeton(string $token): ?self
    {
        return strlen($token) === 48 ? static::where('access_hash', hash('sha256', $token))->first() : null;
    }

    /** Crée une nouvelle invitation ; l'ancien cesse aussitôt de fonctionner. */
    public function renouvelerLien(): void
    {
        $token = Str::random(48);
        $this->update(['access_token' => $token, 'access_hash' => hash('sha256', $token), 'last_access_at' => null, 'invited_at' => now(), 'declined_at' => null, 'declined_reason' => null]);
    }

    public function couperLien(): void
    {
        $this->update(['access_token' => null, 'access_hash' => null]);
    }

    public function lien(): ?string
    {
        return $this->access_hash ? route('reco.invitation', $this->access_token) : null;
    }

    /** Numéro au format wa.me ; un numéro ivoirien à 10 chiffres reçoit l'indicatif 225. */
    public function whatsapp(string $text = ''): string
    {
        $n = preg_replace('/^00/', '', preg_replace('/\D/', '', (string) $this->manager_phone));
        if (strlen($n) === 10 && str_starts_with($n, '0')) {
            $n = '225'.$n;
        }

        return 'https://wa.me/'.$n.($text !== '' ? '?text='.rawurlencode($text) : '');
    }
}
