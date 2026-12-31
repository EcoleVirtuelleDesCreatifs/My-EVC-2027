<?php

namespace Tests\Feature;

use App\Livewire\Admin\Actualites;
use App\Models\News;
use App\Models\SiteVisit;
use App\Support\StatsArticles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StatsArticlesTest extends TestCase
{
    use RefreshDatabase;

    private function lecture(string $slug, string $visiteur, int $jours = 0, ?string $source = null, string $canal = 'Direct'): void
    {
        SiteVisit::create(['visitor' => $visiteur, 'path' => '/actualites/'.$slug, 'channel' => $canal, 'source' => $source, 'created_at' => now()->subDays($jours)]);
    }

    public function test_plus_lus_sources_et_publications_par_jour_sur_la_page_actualites(): void
    {
        $this->travelTo('2026-12-31 12:00:00');
        $this->seedBase();
        [$a, $b] = News::published()->take(2)->get()->all();
        $a->update(['published_at' => '2026-12-31 08:00:00']);
        foreach (['v1', 'v2', 'v3'] as $v) {
            $this->lecture($b->slug, $v, 1, 'www.google.com', 'Recherche');
        }
        $this->lecture($b->slug, 'v1', 1, 'www.google.com', 'Recherche');   // relu le même jour : une seule lecture
        $this->lecture($a->slug, 'v1');
        $this->lecture($a->slug, 'v4', 20, 'myevc.ecolevirtuelledescreatifs.com', 'Référent');
        foreach (range(1, 11) as $i) {
            $this->lecture('page-'.$i, 'robot');
        }
        $this->lecture($a->slug, 'robot');

        $s = StatsArticles::depuis(today()->subDays(6));
        $this->assertSame(4, $s['total']);
        $this->assertSame([$b->id, $a->id], $s['articles']->pluck('article.id')->all());
        $this->assertSame(['Google' => 3, StatsArticles::DIRECT => 1], $s['sources']->all());
        $this->assertSame([0, 0, 0, 0, 0, 3, 1], $s['jours']->pluck('n')->all());

        Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(Actualites::class)
            ->assertSee('Les plus lus de la semaine')->assertSee('Les plus lus depuis le début')->assertSee('4 lectures sur la période, dont 1 aujourd’hui')
            ->assertSee('Articles publiés par jour')->assertSee('Jeudi 31 décembre 2026')->assertSee('1 article aujourd’hui')->assertSee('Source de lecture des articles')->assertSee('75 %')
            ->set('periode', 30)->assertSee('Les plus lus des 30 derniers jours')->assertSee('Autres pages de l’EVC')
            ->set('periode', 999)->assertSee('Les plus lus de la semaine');
        $this->assertSame('X (Twitter)', StatsArticles::source('t.co'));
        $this->assertSame('voxtechglobal.com', StatsArticles::source('www.voxtechglobal.com'));
    }
}
