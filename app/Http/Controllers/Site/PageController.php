<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Formation;
use App\Models\News;

class PageController extends Controller
{
    /** Pages statiques du site (resources/views/site/pages). */
    public const PAGES = [
        'ecole', 'formations', 'formation-design', 'formation-community-management', 'formation-bureautique', 'pedagogie',
        'studio-creative', 'admissions', 'preinscription', 'jury-certification', 'realisations', 'phototheque', 'entreprises',
        'contact', 'mentions-legales', 'confidentialite', 'conditions-utilisation', 'conditions-generales-vente', 'reglement-interieur',
    ];

    public function home()
    {
        return view('site.pages.accueil', ['latestNews' => News::published()->latest('published_at')->limit(3)->get(), 'livres' => \App\Models\Resource::enVente()->latest()->limit(8)->get()]);
    }

    public function show(string $page)
    {
        return view('site.pages.'.$page, [
            'registrationFormations' => $page === 'preinscription' ? Formation::active()->orderBy('position')->get() : collect(),
            'uploadLimits' => $page === 'preinscription' ? FormController::uploadLimits() : null,
            'saleFormations' => $page === 'conditions-generales-vente' ? Formation::active()->orderBy('position')->get() : collect(),
            'livres' => isset(\App\Support\SiteSeo::COURSES[$page]) ? \App\Models\Resource::enVente()->withCount('formations')
                ->whereHas('formations', fn ($q) => $q->where('code', \App\Support\SiteSeo::COURSES[$page]))->orderBy('formations_count')->latest()->limit(4)->get() : collect(),
            'publicCourse' => isset(\App\Support\SiteSeo::COURSES[$page]) ? Formation::where('code', \App\Support\SiteSeo::COURSES[$page])->firstOrFail() : null,
        ]);
    }

    /** Offres validées par l'équipe : l'essentiel seulement, la candidature se fait dans MY EVC. */
    public function offres()
    {
        return view('site.offres', ['offres' => \App\Models\JobOffer::publiques()->orderByDesc('published_at')->orderByDesc('id')->limit(60)->get()]);
    }

    public function sitemap()
    {
        $news = News::published()->get();
        $sharedModified = max(filemtime(resource_path('views/layouts/site.blade.php')), filemtime(app_path('Support/SiteSeo.php')));
        $formationModified = Formation::max('updated_at');
        $newsModified = $news->map(fn ($n) => ($n->updated_at ?? $n->published_at)->max($n->published_at))->max();
        $urls = collect(['' => 'accueil'])->merge(array_combine(self::PAGES, self::PAGES))->put('actualites', null)->map(function ($view, $path) use ($sharedModified, $formationModified, $newsModified) {
            $modified = \Illuminate\Support\Carbon::createFromTimestampUTC(max($sharedModified, $view ? filemtime(resource_path('views/site/pages/'.$view.'.blade.php')) : filemtime(resource_path('views/site/news/index.blade.php'))));
            if ($formationModified && ($path === '' || in_array($path, ['formations', 'admissions', 'preinscription', 'conditions-generales-vente']) || isset(\App\Support\SiteSeo::COURSES[$path]))) {
                $modified = $modified->max(\Illuminate\Support\Carbon::parse($formationModified));
            }
            if ($newsModified && in_array($path, ['', 'actualites'])) {
                $modified = $modified->max($newsModified);
            }

            return ['loc' => \App\Support\SiteSeo::absolute($path), 'lastmod' => $modified->toAtomString()];
        });

        if ($offre = \App\Models\JobOffer::publiques()->max('updated_at')) {
            $urls->put('offres-emploi', ['loc' => \App\Support\SiteSeo::absolute('/offres-emploi'), 'lastmod' => \Illuminate\Support\Carbon::parse($offre)->toAtomString()]);
        }

        return response()->view('site.sitemap', compact('urls', 'news') + ['livres' => \App\Models\Resource::enVente()->orderBy('id')->get()])->header('Content-Type', 'application/xml');
    }
}
