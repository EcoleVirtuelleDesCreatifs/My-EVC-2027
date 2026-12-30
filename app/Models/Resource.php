<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Resource extends Model
{
    protected $guarded = ['id'];

    /** Rayons de la bibliothèque : libellé, mention de couverture, icône, couvertures [fond, accent]. */
    public const CATEGORIES = [
        'logiciels' => ['Logiciels', 'Logiciel', 'fa-laptop-code', [['#26346B', '#8FB3FF'], ['#0E5E6F', '#9FE3D6'], ['#3C3489', '#FF8A6B'], ['#173B2F', '#A7E3B5']]],
        'ebooks' => ['E-books', 'E-book', 'fa-book', [['#1E1B4B', '#F2C76E'], ['#7A1F3D', '#F6D7A7'], ['#0F4C5C', '#F2C76E'], ['#4B2A7B', '#FF8A6B'], ['#8C3B1F', '#F6D7A7'], ['#1F5130', '#E9D8A6']]],
        'polices' => ['Polices', 'Polices', 'fa-font', [['#F4EEE2', '#7A1F3D'], ['#ECE8F6', '#3A3591'], ['#E6EFE8', '#1F5130'], ['#F7E9E2', '#C2401F']]],
        'graphiques' => ['Ressources graphiques', 'Ressources', 'fa-images', [['#EE5A36', '#FFD9A8'], ['#C2255C', '#FFC9DC'], ['#2F6BD8', '#BFD4FF'], ['#D88A17', '#FFF0C2']]],
        'modeles' => ['Modèles', 'Modèle', 'fa-file-lines', [['#2F5FB8', '#DCE7FF'], ['#1F8F5A', '#D5F2E3'], ['#3A3591', '#E4E2F3']]],
        'supports' => ['Supports de cours', 'Support de cours', 'fa-chalkboard', [['#1E1B4B', '#EE5A36'], ['#2B2766', '#FF8A6B'], ['#123B4A', '#EE5A36']]],
        'tutos' => ['Tutoriels vidéo', 'Tutoriel vidéo', 'fa-circle-play', [['#14182B', '#EE5A36'], ['#1B1640', '#FF8A6B']]],
    ];

    public const LICENCES = ['Réservé EVC', 'Libre et gratuit', 'Gratuit', 'Gratuit (version Pro payante)', 'Libre (OFL)', 'Licence payante'];

    public const NEW_DAYS = 7;

    /** Hors de l'espace étudiant, un livre coûte deux fois le prix étudiant fixé par l'administration. */
    public const COEF_PUBLIC = 2;

    protected function casts(): array
    {
        return ['essential' => 'boolean', 'published' => 'boolean', 'public_sale' => 'boolean', 'paper' => 'boolean'];
    }

    /** Formation principale (legacy) — la liste complète passe par formations(). */
    public function formation(): BelongsTo
    {
        return $this->belongsTo(Formation::class);
    }

    /** Formations ciblées par la ressource ; vide = commune à toutes les formations. */
    public function formations(): BelongsToMany
    {
        return $this->belongsToMany(Formation::class);
    }

    public function downloads(): HasMany
    {
        return $this->hasMany(ResourceDownload::class);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(ResourcePurchase::class);
    }

    /** Vendu, sous une forme ou une autre : le fichier ne s'ouvre alors qu'aux acheteurs de la version numérique. */
    public function isPaid(): bool
    {
        return $this->numerique() || $this->papier();
    }

    /** Version numérique en vente. */
    public function numerique(): bool
    {
        return (int) $this->price > 0;
    }

    /** Version imprimée proposée, même momentanément épuisée. */
    public function papier(): bool
    {
        return $this->paper && (int) $this->paper_price > 0;
    }

    public function papierDisponible(): bool
    {
        return $this->papier() && ($this->stock === null || $this->stock > 0) && DeliveryZone::actives()->exists();
    }

    public function maxExemplaires(): int
    {
        return min(\App\Support\CommandePapier::MAX, $this->stock ?? \App\Support\CommandePapier::MAX);
    }

    /** Prix d'un exemplaire, hors livraison et frais de paiement. */
    public function prix(string $support = 'numerique', bool $public = false): int
    {
        return (int) ($support === 'papier' ? $this->paper_price : $this->price) * ($public ? self::COEF_PUBLIC : 1);
    }

    /** « 5 500 FCFA », ou « dès 5 500 FCFA » si les deux formats n'ont pas le même prix. */
    public function prixAffiche(bool $public = false): string
    {
        $prix = array_filter([$this->numerique() ? $this->prix('numerique', $public) : null, $this->papier() ? $this->prix('papier', $public) : null]);

        return $prix ? (count(array_unique($prix)) > 1 ? 'dès ' : '').fcfa(min($prix)) : '';
    }

    public function formatsVendus(): string
    {
        return implode(' ou ', array_filter([$this->numerique() ? 'numérique' : null, $this->papier() ? 'imprimé' : null]));
    }

    /** Livre payant que l'on peut acheter sans compte, par le lien que les étudiants partagent. */
    public function partageable(): bool
    {
        return $this->isPaid() && $this->published && $this->public_sale;
    }

    /** Livres de la librairie publique : mêmes conditions que partageable(). */
    public function scopeEnVente(Builder $q): Builder
    {
        return $q->where(fn ($w) => $w->where('price', '>', 0)->orWhere(fn ($p) => $p->where('paper', true)->where('paper_price', '>', 0)))->where('published', true)->where('public_sale', true);
    }

    /** Page de vente publique ; $reseau sert à la mesure d'audience. */
    public function lienPublic(?string $reseau = null): string
    {
        return route('livre.public', ['resource' => $this->id, 'slug' => str($this->title)->slug()->value() ?: 'livre']
            + ($reseau ? ['utm_source' => $reseau, 'utm_medium' => 'partage-etudiant', 'utm_campaign' => 'livre-'.$this->id] : []));
    }

    /** Présentation mise en forme ; les anciennes fiches n'ont que le résumé. */
    public function presentation(): string
    {
        return $this->details ?: (string) $this->description;
    }

    /** Image envoyée → WebP de 720 × 1080 pixels au plus, pour garder des étagères rapides à charger. */
    public static function rangerCouverture(\Illuminate\Http\UploadedFile $file): ?string
    {
        $src = @imagecreatefromstring((string) $file->get());
        if (! $src) {
            return null;
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        $k = min(1, 720 / $w, 1080 / $h);
        $out = imagecreatetruecolor(max(1, (int) round($w * $k)), max(1, (int) round($h * $k)));
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $src, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $h);
        ob_start();
        $ok = imagewebp($out, null, 84);
        $bytes = (string) ob_get_clean();
        $path = 'bibliotheque/'.str()->uuid().'.webp';

        return $ok && $bytes !== '' && \Illuminate\Support\Facades\Storage::disk('public')->put($path, $bytes) ? '/storage/'.$path : null;
    }

    public static function supprimerCouverture(?string $url): void
    {
        if ($url && str_starts_with($url, '/storage/bibliotheque/')) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete(substr($url, 9));
        }
    }

    public function scopeVisibleFor(Builder $q, array $formationIds): Builder
    {
        return $q->where('published', true)
            ->where(fn ($w) => $w->whereNull('formation_id')->orWhereIn('formation_id', $formationIds)
                ->orWhereHas('formations', fn ($f) => $f->whereIn('formations.id', $formationIds)));
    }

    public function isExternal(): bool
    {
        return (bool) $this->url;
    }

    public function isVideo(): bool
    {
        return $this->format === 'Vidéo';
    }

    public function isNew(): bool
    {
        return $this->created_at && $this->created_at->gt(now()->subDays(self::NEW_DAYS));
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category][0] ?? $this->category;
    }

    public function kicker(): string
    {
        return self::CATEGORIES[$this->category][1] ?? '';
    }

    public function icon(): string
    {
        return self::CATEGORIES[$this->category][2] ?? 'fa-book';
    }

    /** Couleurs de couverture, stables pour une ressource donnée. */
    public function cover(): array
    {
        $palette = self::CATEGORIES[$this->category][3] ?? self::CATEGORIES['supports'][3];

        return $palette[crc32((string) $this->id) % count($palette)];
    }

    /** Dimensions du livre sur l'étagère (légères variations, comme en vrai). */
    public function bookSize(): array
    {
        $h = crc32('size'.$this->id);

        return [124 + $h % 3 * 8, 178 + ($h >> 3) % 4 * 8];
    }

    public function coverTitle(): string
    {
        return preg_replace('/\s*\([^)]*\)\s*$/', '', $this->title);
    }

    public function formationCode(): string
    {
        $codes = $this->formations->pluck('code');

        return $codes->isNotEmpty() ? $codes->implode('+') : 'EVC';
    }
}
