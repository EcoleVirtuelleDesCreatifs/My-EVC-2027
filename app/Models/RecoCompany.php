<?php

namespace App\Models;

use App\Support\ProjectBrief;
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

    /* ---------- Présentation rédigée avec l'éditeur ---------- */

    public const PRESENTATION_MAX = 10000;

    /** Texte mis en forme, débarrassé de tout code ; seules les images envoyées depuis l'éditeur sont admises. */
    public static function nettoyerPresentation(?string $html, bool $provisoires = false): string
    {
        $html = trim((string) $html);
        if ($html !== '' && ! preg_match('/<\/?[a-z][^>]*>/i', $html)) {   // anciennes fiches, en texte simple
            $html = collect(preg_split('/\R\s*\R/u', $html))->map(fn ($p) => '<p>'.nl2br(e(trim($p)), false).'</p>')->implode('');
        }
        $html = ProjectBrief::sanitize($html, fn (string $src) => preg_match('#^/storage/reco-presentations/[\w-]+\.(?:jpe?g|png|webp|gif)$#i', $src)
            || ($provisoires && str_starts_with($src, ProjectBrief::TEMP_IMAGE)) ? $src : null);

        return ProjectBrief::text($html) === '' && ! str_contains($html, '<img') ? '' : $html;
    }

    public function presentation(): string
    {
        return self::nettoyerPresentation($this->description);
    }

    /** Fichiers images cités par la présentation. */
    public function imagesPresentation(): array
    {
        preg_match_all('#/storage/(reco-presentations/[\w-]+\.\w+)#', (string) $this->description, $m);

        return array_values(array_unique($m[1]));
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

    public const LIBELLES = ['c.website' => 'site web', 'c.description' => 'présentation', 'logo' => 'logo', 'c.name' => 'nom de l\'entreprise', 'c.manager_name' => 'nom du responsable', 'c.manager_phone' => 'numéro WhatsApp', 'c.manager_email' => 'e-mail', 'pages.*.name' => 'nom de la page', 'pages.*.followers_start' => 'abonnés au départ'];

    public const EFFECTIFS = ['1 personne', '2 à 5', '6 à 20', '21 à 50', 'Plus de 50'];

    /** Règles communes de la fiche (administration et responsable). */
    public static function reglesFiche(): array
    {
        $long = 'nullable|string|max:3000';

        return [
            'c.name' => 'required|string|max:150', 'c.sector' => 'nullable|string|max:120', 'c.city' => 'nullable|string|max:120', 'c.address' => 'nullable|string|max:200',
            'c.website' => 'nullable|url:http,https|max:250', 'c.hours' => 'nullable|string|max:200', 'c.team_size' => 'nullable|in:'.implode(',', self::EFFECTIFS),
            'c.description' => ['nullable', 'string', function ($champ, $valeur, $refuser) {
                $html = self::nettoyerPresentation($valeur, true);
                if (mb_strlen(ProjectBrief::text($html)) > self::PRESENTATION_MAX || strlen($html) > 60000) {
                    $refuser('La présentation est trop longue : 10 000 caractères au maximum.');
                }
            }],
            'c.products' => $long, 'c.audience' => $long, 'c.tone' => $long, 'c.to_avoid' => $long, 'c.need' => $long, 'c.objectives' => $long,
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
