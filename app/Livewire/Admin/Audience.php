<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Models\SiteVisit;
use Livewire\Attributes\Url;

class Audience extends Page
{
    /** Période analysée : 7, 30 ou 90 jours (persistée dans l'URL). */
    #[Url(as: 'jours')]
    public int $periode = 30;

    public function render()
    {
        $periode = in_array($this->periode, [7, 30, 90]) ? $this->periode : 30;
        $debut = now()->subDays($periode - 1)->startOfDay();
        $base = fn () => SiteVisit::where('created_at', '>=', $debut);

        $visites = $base()->count();
        $visiteurs = $base()->distinct('visitor')->count('visitor');
        $enDirect = SiteVisit::enLigne();

        $kpis = [
            'visites' => $visites,
            'visiteurs' => $visiteurs,
            'pages_visiteur' => $visiteurs ? round($visites / $visiteurs, 1) : 0,
            'enligne' => $enDirect->count(),
        ];

        // Courbe : visites par jour, jours sans visite inclus pour une lecture régulière.
        $parJour = $base()->selectRaw('date(created_at) as d, count(*) as n')->groupBy('d')->pluck('n', 'd');
        $courbe = collect(range($periode - 1, 0))->map(fn ($i) => [
            'date' => now()->subDays($i)->toDateString(),
            'label' => now()->subDays($i)->translatedFormat('j M'),
            'n' => (int) $parJour->get(now()->subDays($i)->toDateString(), 0),
        ]);

        // Canaux d'acquisition et sources détaillées (domaines référents, utm_source).
        $canaux = $base()->selectRaw('channel, count(*) as n')->groupBy('channel')->orderByDesc('n')->get();
        $sources = $base()->whereNotNull('source')
            ->selectRaw('source, channel, count(*) as n')->groupBy('source', 'channel')
            ->orderByDesc('n')->take(10)->get();

        $pays = $base()->whereNotNull('country')
            ->selectRaw('country, country_code, count(*) as n')->groupBy('country', 'country_code')
            ->orderByDesc('n')->take(10)->get();
        $villes = $base()->whereNotNull('city')
            ->selectRaw('city, country_code, count(*) as n')->groupBy('city', 'country_code')
            ->orderByDesc('n')->take(10)->get();
        $pages = $base()->selectRaw('path, count(*) as n, count(distinct visitor) as v')
            ->groupBy('path')->orderByDesc('n')->take(10)->get();
        $appareils = $base()->selectRaw('device, count(*) as n')->groupBy('device')->orderByDesc('n')->get();

        return $this->page('livewire.admin.audience',
            compact('kpis', 'courbe', 'canaux', 'sources', 'pays', 'villes', 'pages', 'appareils', 'enDirect', 'periode'),
            'Audience du site', 'Visiteurs, provenance et contenus consultés');
    }
}
