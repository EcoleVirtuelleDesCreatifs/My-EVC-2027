<?php

namespace App\Support;

use App\Models\News;
use App\Models\SiteVisit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Lecture des actualités, d'après les visites du site : une lecture = un visiteur, un article, un jour. */
class StatsArticles
{
    /** Un visiteur qui ouvre plus d'articles que cela dans la journée est un robot : ses visites ne comptent pas. */
    public const MAX_PAR_JOUR = 10;

    private const NOMS = ['google' => 'Google', 'bing' => 'Bing', 'yahoo' => 'Yahoo', 'baidu' => 'Baidu', 'duckduckgo' => 'DuckDuckGo', 'yandex' => 'Yandex',
        'facebook' => 'Facebook', 'fb.' => 'Facebook', 'instagram' => 'Instagram', 'whatsapp' => 'WhatsApp', 'wa.me' => 'WhatsApp', 'linkedin' => 'LinkedIn', 'lnkd' => 'LinkedIn',
        'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'telegram' => 'Telegram', 'twitter' => 'X (Twitter)', 'chatgpt' => 'ChatGPT', 'newsletter' => 'Newsletter EVC'];

    public const DIRECT = 'Accès direct ou partage privé';

    /** @return array{total: int, articles: Collection, jours: Collection, sources: Collection} */
    public static function depuis(Carbon $debut, ?Carbon $fin = null): array
    {
        $debut = $debut->copy()->startOfDay();
        $fin = ($fin ?? today())->copy()->startOfDay();
        $visites = SiteVisit::where('path', 'like', '/actualites/%')->where('created_at', '>=', $debut)->where('created_at', '<', $fin->copy()->addDay())->toBase()
            ->selectRaw('path, visitor, date(created_at) as jour, min(channel) as channel, min(source) as source')->groupBy('path', 'visitor', 'jour')->get();
        $robots = $visites->groupBy(fn ($v) => $v->visitor.'|'.$v->jour)->filter(fn ($g) => $g->count() > self::MAX_PAR_JOUR);
        $visites = $visites->reject(fn ($v) => $robots->has($v->visitor.'|'.$v->jour));

        $parArticle = $visites->countBy(fn ($v) => rawurldecode(substr($v->path, strlen('/actualites/'))));
        $articles = News::published()->whereIn('slug', $parArticle->keys())->get()
            ->map(fn ($x) => (object) ['article' => $x, 'n' => $parArticle[$x->slug]])->sortByDesc('n')->values();
        $parJour = $visites->countBy('jour');
        $jours = collect(range(0, (int) $debut->diffInDays($fin)))->map(fn ($i) => (object) ['date' => $d = $debut->copy()->addDays($i), 'n' => (int) ($parJour[$d->toDateString()] ?? 0)]);

        return ['total' => $visites->count(), 'articles' => $articles, 'jours' => $jours, 'sources' => $visites->countBy(fn ($v) => self::source($v->source, $v->channel))->sortDesc()];
    }

    /** Nom lisible d'une provenance : « www.google.com » → « Google ». */
    public static function source(?string $source, ?string $canal = null): string
    {
        $s = mb_strtolower(trim((string) $source));
        if ($s === '') {
            return $canal && $canal !== 'Direct' ? $canal : self::DIRECT;
        }
        if (str_ends_with($s, 'ecolevirtuelledescreatifs.com')) {
            return 'Autres pages de l’EVC';
        }
        if (in_array($s, ['t.co', 'x.com', 'www.x.com'], true)) {
            return 'X (Twitter)';
        }
        foreach (self::NOMS as $mot => $nom) {
            if (str_contains($s, $mot)) {
                return $nom.($canal === 'Publicité' ? ' (publicité)' : '');
            }
        }

        return $s === 'meta' ? 'Meta (publicité)' : preg_replace('/^www\./', '', $s);
    }
}
