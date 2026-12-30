<?php

namespace Tests\Feature;

use App\Console\Commands\LivresGoogle;
use App\Livewire\Admin\RessourceEditeur;
use App\Models\Formation;
use App\Models\Resource;
use App\Services\XpayeClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Référencement des livres : titres, descriptions, données structurées, liens internes et plan du site. */
class LivresSeoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        Storage::fake('local');
        Storage::fake('public');
        XpayeClient::ranger('xpaye_cle', 'xp_live_sk_abcdefgh12345678');
    }

    private function livre(string $titre, array $x = []): Resource
    {
        return Resource::create($x + ['category' => 'ebooks', 'title' => $titre, 'description' => 'Un livre de test.', 'format' => 'PDF', 'path' => 'a.pdf', 'price' => 5500,
            'details' => '<p>Intro</p><p><strong>Au programme :</strong></p><ul><li>A</li></ul><p>Auteur : Bilé Bossombra</p>', 'cover_image' => '/storage/bibliotheque/a.webp']);
    }

    private function graphe(string $html): \Illuminate\Support\Collection
    {
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);

        return collect(json_decode($m[1], true, 512, JSON_THROW_ON_ERROR)['@graph']);
    }

    public function test_textes_google_des_livres(): void
    {
        foreach (LivresGoogle::LIVRES as $slug => [$titre, $description, $pages]) {
            $this->assertLessThanOrEqual(54, mb_strlen($titre), $titre);
            $this->assertLessThanOrEqual(160, mb_strlen($description), $slug);
            $this->assertGreaterThan(100, mb_strlen($description), $slug);
        }
        $r = $this->livre("L'AME DU LOGO");
        $garde = $this->livre('LE BUREAU DU MONSTRE', ['seo_title' => 'Mon titre']);
        $this->artisan('evc:livres-google')->assertSuccessful();
        $this->assertSame(['L’Âme du Logo : livre pour créer un logo professionnel', 'Bilé Bossombra', 296], [$r->fresh()->seo_title, $r->fresh()->author, (int) $r->fresh()->pages]);
        $this->assertSame('Mon titre', $garde->fresh()->seo_title);
        $this->assertSame(LivresGoogle::CLE, file_get_contents(public_path(LivresGoogle::CLE.'.txt')));
        Http::fake(['api.indexnow.org/*' => Http::response('', 202)]);
        $this->artisan('evc:livres-google', ['--signaler' => true])->assertSuccessful();
        Http::assertSent(fn ($q) => count($q['urlList']) === 3 && str_ends_with($q['urlList'][0], '/livres'));
    }

    public function test_page_d_un_livre(): void
    {
        $r = $this->livre("L'AME DU LOGO");
        $autre = $this->livre('LE BUREAU DU MONSTRE');
        $this->artisan('evc:livres-google');
        $html = $this->get($r->lienPublic())->assertOk()->assertSee('<title>L’Âme du Logo : livre pour créer un logo professionnel | EVC</title>', false)
            ->assertSee('<h2>Au programme</h2>', false)->assertSee('À lire aussi')->assertSee($autre->lienPublic())->assertSee('296 pages')->getContent();
        $this->assertSame(1, substr_count($html, '<h1'));
        $g = $this->graphe($html);
        $p = $g->first(fn ($x) => is_array($x['@type']) && in_array('Book', $x['@type']));
        $this->assertSame([11580, 'XOF', 'https://schema.org/InStock'], [$p['offers']['price'], $p['offers']['priceCurrency'], $p['offers']['availability']]);
        $this->assertSame(['Bilé Bossombra', 296], [$p['author']['name'], $p['numberOfPages']]);
        $this->assertCount(2, $p['image']);
        $this->assertArrayNotHasKey('aggregateRating', $p);   // aucun avis inventé
        $this->assertSame(['Accueil', 'Librairie', "L'AME DU LOGO"], array_column($g->firstWhere('@type', 'BreadcrumbList')['itemListElement'], 'name'));
        $this->assertStringContainsString('Payer 11 580 FCFA', $html);
    }

    public function test_librairie_plan_du_site_et_formations(): void
    {
        $r = $this->livre("L'AME DU LOGO");
        $r->formations()->sync([Formation::where('code', 'DG')->value('id')]);
        $html = $this->get('/livres')->assertOk()->getContent();
        preg_match('#<title>(.*?)</title>#', $html, $m);
        $this->assertLessThanOrEqual(60, mb_strlen(html_entity_decode($m[1])));
        $g = $this->graphe($html);
        $this->assertSame(1, $g->firstWhere('@type', 'ItemList')['numberOfItems']);
        $this->assertCount(4, $g->firstWhere('@type', 'FAQPage')['mainEntity']);
        $this->get('/formation-design')->assertSee('Des livres pour aller plus loin')->assertSee($r->lienPublic());
        $this->get('/formation-bureautique')->assertDontSee('Des livres pour aller plus loin');
        $xml = simplexml_load_string($this->get('/sitemap.xml')->assertOk()->getContent());
        $this->assertNotEmpty($xml->xpath('//*[local-name()="image"]/*[local-name()="loc"]'));
    }

    public function test_reglages_dans_l_administration(): void
    {
        $r = $this->livre('Livre');
        $this->actingAs($this->makeStaff('Super Administrateur'));
        Livewire::test(RessourceEditeur::class, ['resource' => $r])->assertSee('Référencement Google')->set('r.seo_title', str_repeat('a', 61))->call('enregistrer')->assertHasErrors('r.seo_title')
            ->set('r.seo_title', 'Titre Google')->set('r.pages', 120)->call('enregistrer')->assertHasNoErrors();
        $this->assertSame(['Titre Google', 120, null], [$r->fresh()->seo_title, (int) $r->fresh()->pages, $r->fresh()->author]);
    }
}
