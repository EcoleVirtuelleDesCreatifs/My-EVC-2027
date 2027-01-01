<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\News;

class NewsController extends Controller
{
    public function index(\Illuminate\Http\Request $request)
    {
        $category = $request->query('category');
        $query = News::published()->when($category, fn ($q) => $q->where('category', $category));

        // L'article à la une n'apparaît qu'en tête de la première page : il est retiré du reste de la liste.
        $featured = null;
        if (! $category && $featured = (clone $query)->where('featured', true)->first() ?? (clone $query)->first()) {
            $query->where('id', '!=', $featured->id);
        }
        $news = $query->paginate(9)->withQueryString();
        abort_if($news->currentPage() > max(1, $news->lastPage()), 404);

        return view('site.news.index', [
            'featured' => $news->onFirstPage() ? $featured : null,
            'news' => $news,
            'canonical' => \App\Support\SiteSeo::absolute('/actualites').(! $category && ! $news->onFirstPage() ? '?page='.$news->currentPage() : ''),
            'categories' => News::published()->distinct()->pluck('category'),
            'category' => $category,
        ]);
    }

    public function show(\Illuminate\Http\Request $request, News $news)
    {
        abort_unless($news->published_at && $news->published_at->isPast(), 404);
        $this->countReader($request, $news);
        $others = News::published()->where('id', '!=', $news->id)->take(4)->get();

        return view('site.news.show', compact('news', 'others'));
    }

    /** Flux RSS des 30 derniers articles, lu par les moteurs et les agrégateurs d'actualités. */
    public function flux()
    {
        return response()->view('site.news.flux', ['news' => News::published()->take(30)->get()])->header('Content-Type', 'application/rss+xml; charset=UTF-8');
    }

    /**
     * Compte un lecteur : une fois par session et par article, hors robots et hors équipe connectée
     * (sans modifier la date de mise à jour de l'article, utilisée pour le référencement).
     */
    private function countReader(\Illuminate\Http\Request $request, News $news): void
    {
        $agent = (string) $request->userAgent();
        $key = 'news_read.'.$news->id;
        if ($agent === '' || preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|telegram|curl|wget|python|headless|lighthouse/i', $agent)
            || ($request->user() && $request->user()->space() !== 'etudiant') || $request->session()->has($key)) {
            return;
        }
        $request->session()->put($key, true);
        \Illuminate\Support\Facades\DB::table('news')->where('id', $news->id)->increment('views');
    }
}
