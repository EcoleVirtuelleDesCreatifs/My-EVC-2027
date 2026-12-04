<?php

namespace Tests\Feature;

use App\Models\SiteVisit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteVisitTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_une_visite_publique_est_journalisee_avec_empreinte_anonymisee(): void
    {
        $this->get('/formations')->assertOk();

        $v = SiteVisit::sole();
        $this->assertSame('/formations', $v->path);
        $this->assertSame(64, strlen($v->visitor));
        $this->assertNull($v->referrer_host);
        $this->assertSame('Direct', $v->channel);
        $this->assertNotNull($v->device);
    }

    public function test_le_canal_d_acquisition_vient_de_l_attribution_de_session(): void
    {
        // Arrivée depuis Facebook : le référent social est mémorisé pour toute la session.
        $this->withHeader('referer', 'https://www.facebook.com/post/123')->get('/')->assertOk();
        $this->get('/formations')->assertOk();

        $this->assertSame('Réseaux sociaux', SiteVisit::first()->channel);
        $this->assertSame('www.facebook.com', SiteVisit::latest('id')->first()->source);
        $this->assertSame('Réseaux sociaux', SiteVisit::latest('id')->first()->channel);

        // Arrivée via une campagne UTM : canal « Campagne ».
        $this->flushSession();
        $this->get('/?utm_source=newsletter&utm_medium=email')->assertOk();
        $this->assertSame('Campagne', SiteVisit::latest('id')->first()->channel);
    }

    public function test_les_bots_et_myevc_ne_sont_pas_journalises(): void
    {
        $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1)')->get('/formations')->assertOk();
        $this->actingAs($this->makeStaff('Super Administrateur'))->get('/myevc/admin')->assertOk();
        $this->get('/sitemap.xml')->assertOk();

        $this->assertSame(0, SiteVisit::count());
    }

    public function test_visiteurs_en_ligne_et_audience_du_dashboard(): void
    {
        SiteVisit::create(['visitor' => str_repeat('a', 64), 'country' => 'Côte d\'Ivoire', 'country_code' => 'CI', 'city' => 'Abidjan', 'path' => '/', 'created_at' => now()]);
        SiteVisit::create(['visitor' => str_repeat('b', 64), 'country' => 'France', 'country_code' => 'FR', 'city' => 'Paris', 'path' => '/formations', 'created_at' => now()->subDays(2)]);

        $this->assertSame(1, SiteVisit::enLigne()->count());

        $this->actingAs($this->makeStaff('Super Administrateur'))->get('/myevc/admin')
            ->assertSee('Audience du site')->assertSee('Abidjan')->assertSee('en ligne');

        // Page statistiques complète : KPIs, canaux, géographie, pages.
        $this->get('/myevc/admin/audience')
            ->assertOk()->assertSee('Sources de trafic')->assertSee('Abidjan')
            ->assertSee('Visites par jour')->assertSee('/formations');
    }
}
