<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class News extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['featured' => 'boolean', 'published_at' => 'datetime', 'newsletter_sent_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function scopePublished($q)
    {
        return $q->whereNotNull('published_at')->where('published_at', '<=', now())->orderByDesc('published_at');
    }

    /** Entreprise RECO 60 présentée par l'article. */
    public function recoCompany(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(RecoCompany::class);
    }

    public function enLigne(): bool
    {
        return $this->published_at !== null && ! $this->published_at->isFuture();
    }

    /** Vrai dès que l'article a pu être lu : en ligne, déjà lu ou envoyé aux abonnés. */
    public function dejaParue(): bool
    {
        return $this->published_at || $this->views || $this->newsletter_sent_at;
    }

    public static function slugLibre(string $title, ?int $saufId = null): string
    {
        $base = \Illuminate\Support\Str::slug($title) ?: 'actualite';
        $slug = $base;
        for ($i = 2; self::where('slug', $slug)->where('id', '!=', $saufId ?? 0)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    /** Images admises : celles envoyées depuis l'éditeur d'article, jamais une adresse externe. */
    public static function sanitizeBody(string $body, bool $provisoires = false): string
    {
        $body = trim($body);
        if (! preg_match('/<\/?[a-z][^>]*>/i', $body)) {
            $body = collect(preg_split('/\n\s*\n/', $body))->map(fn ($p) => '<p>'.nl2br(e(trim($p))).'</p>')->implode("\n");
        }

        return \App\Support\ProjectBrief::sanitize($body, fn (string $src) => preg_match('#^/storage/actualites/[\w/-]+\.(?:jpe?g|png|webp|gif)$#i', $src)
            || ($provisoires && str_starts_with($src, \App\Support\ProjectBrief::TEMP_IMAGE)) ? $src : null);
    }

    public function bodyHtml(): string
    {
        return str_replace('<img ', '<img loading="lazy" decoding="async" ', self::sanitizeBody($this->body ?? ''));
    }

    public function readingTime(): int
    {
        return max(1, (int) ceil(count(preg_split('/\s+/u', \App\Support\ProjectBrief::text($this->body ?? ''), -1, PREG_SPLIT_NO_EMPTY)) / 220));
    }
}
