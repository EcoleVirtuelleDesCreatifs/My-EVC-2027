<?php

namespace App\Console\Commands;

use App\Models\News;
use App\Models\Setting;
use App\Support\SiteSeo;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/** Signale les articles publiés ou modifiés aux moteurs IndexNow (Bing, Yandex…). Google lit, lui, le sitemap et le flux RSS. */
class ArticlesMoteurs extends Command
{
    protected $signature = 'evc:articles-moteurs {--tous : signaler tous les articles}';

    protected $description = 'Prévenir Bing et les moteurs IndexNow des nouveaux articles';

    private const REPERE = 'articles_signales_le';

    public function handle(): int
    {
        $base = rtrim((string) config('app.url'), '/');
        if (! app()->isProduction() && ! app()->runningUnitTests()) {
            return self::SUCCESS;
        }
        $maintenant = now();
        $depuis = $this->option('tous') ? null : Setting::get(self::REPERE);
        $news = News::published()->when($depuis, fn ($q) => $q->where(fn ($w) => $w->where('published_at', '>', Carbon::parse($depuis))->orWhere('updated_at', '>', Carbon::parse($depuis))))->take(1000)->get();
        if ($news->isNotEmpty()) {
            $urls = $news->map(fn ($n) => SiteSeo::absolute(route('site.actualite', $n, false)))->prepend($base.'/actualites')->values()->all();
            $r = rescue(fn () => Http::timeout(20)->post('https://api.indexnow.org/indexnow', ['host' => parse_url($base, PHP_URL_HOST), 'key' => LivresGoogle::CLE,
                'keyLocation' => $base.'/'.LivresGoogle::CLE.'.txt', 'urlList' => $urls]), null, false);
            if (! $r || ! in_array($r->status(), [200, 202], true)) {
                $this->warn('IndexNow : refusé ('.($r?->status() ?? 'injoignable').'), nouvel essai au prochain passage.');

                return self::SUCCESS;
            }
            $this->info('IndexNow : '.count($urls).' adresses transmises.');
        }
        Setting::put(self::REPERE, $maintenant->toDateTimeString());

        return self::SUCCESS;
    }
}
