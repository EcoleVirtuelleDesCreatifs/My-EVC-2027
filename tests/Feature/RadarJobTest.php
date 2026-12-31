<?php

namespace Tests\Feature;

use App\Livewire\Admin\Offres;
use App\Livewire\Admin\RadarJob;
use App\Livewire\Etudiant\Offres as OffresEtudiant;
use App\Models\JobLead;
use App\Models\JobOffer;
use App\Models\JobRadarSource;
use App\Notifications\Avis;
use App\Services\Radar\Analyste;
use App\Services\Radar\Lecteur;
use App\Services\Radar\RadarJob as Radar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** Radar Job EVC : lecture des sites, note, tri, transfert vers les étudiants. */
class RadarJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        Http::preventStrayRequests();
        $this->travelTo('2026-12-31 09:00:00');
    }

    private const GO = '<a href="https://www.goafricaonline.com/ci/emploi/job-23892-infographiste-junior"><h2>INFOGRAPHISTE JUNIOR</h2></a><p>Posté le <span>30 déc. 2026</span></p><img alt="x"><span>PREMIUM</span><div>STUDIO NOVA</div><div>Communication, publicité</div>
        <a href="https://www.goafricaonline.com/ci/emploi/job-23775-nounou-a-domicile"><h2>NOUNOU À DOMICILE</h2></a><p>Posté le 30 déc. 2026</p><div>AGENCE X</div>';

    private const GO_DETAIL = '<header>Menu</header><p>Posté le 30 décembre 2026</p><h1>INFOGRAPHISTE JUNIOR</h1><div>CDI</div><div>Temps complet</div><p>Adresse du poste :</p><p>Cocody Abidjan - Côte d’Ivoire</p><h2>Description du poste :</h2>
        <p>MISSIONS PRINCIPALES</p><ul><li>Créer des visuels sur Photoshop et Illustrator</li><li>Décliner la charte graphique &lt;script&gt;alert(1)&lt;/script&gt;</li></ul><p>Limite de dépôt des candidatures</p><p>vendredi 15 janvier 2027 à 00:00</p><h2>À propos de l’entreprise</h2>';

    private function reponses(array $plus = []): void
    {
        Http::fake($plus + ['www.goafricaonline.com/ci/emploi' => Http::response(self::GO), 'www.goafricaonline.com/ci/emploi?page=*' => Http::response(''), 'www.goafricaonline.com/ci/emploi/job-23892*' => Http::response(self::GO_DETAIL)]);
    }

    public function test_lecture_go_africa_note_et_doublons(): void
    {
        $this->reponses();
        $r = app(Radar::class)->scanner('goafrica');
        $this->assertSame(['ok', 2, 1, 1], [$r['etat'], $r['lues'], $r['nouvelles'], $r['utiles']]);
        $l = JobLead::where('score', '>', 0)->sole();
        $this->assertSame(['STUDIO NOVA', 'CDI', '2026-12-30', '2027-01-15', ['DG']], [$l->company, $l->contract_type, $l->published_on->toDateString(), $l->expires_on->toDateString(), $l->formations]);
        $this->assertGreaterThanOrEqual(75, $l->score);
        $this->assertStringContainsString('Cocody Abidjan', $l->location);
        $this->assertSame(0, app(Radar::class)->scanner('goafrica')['nouvelles']);
        Http::assertNotSent(fn ($q) => str_contains($q->url(), 'nounou'));   // seules les offres utiles sont ouvertes
    }

    public function test_lecture_des_autres_sites(): void
    {
        $edu = Lecteur::liste('educarriere', '<a href="https://emploi.educarriere.ci/offre-160488-community-manager.html"><b>Community Manager</b><span>GROUPE ABC</span><span>Limite : 06/01/2027</span><span>stage</span></a><a href="/offre-160487-jardinier.html">JARDINIER</a><p>Une entreprise</p><p>Publié le 30/12/2026</p><p>Expire le 31/01/2027</p>');
        $this->assertSame(['Community Manager', 'GROUPE ABC', '2027-01-06', 'Stage'], [$edu[0]['title'], $edu[0]['company'], $edu[0]['expires_on'], $edu[0]['contract_type']]);
        $this->assertSame(['https://emploi.educarriere.ci/offre-160487-jardinier.html', '2026-12-30', '2027-01-31'], [$edu[1]['url'], $edu[1]['published_on'], $edu[1]['expires_on']]);
        $d = Lecteur::detail('educarriere', '<div>Lieu <b>Abidjan</b></div><div>Niveau BAC+2</div><div>Date limite 30/01/2027</div><div>Publiée le 30/12/2026 220 vues</div><h2>Détails de l\'offre</h2><p>Animer les réseaux.</p><p>🔔 Avis important aux candidats</p>');
        $this->assertSame(['2026-12-30', '2027-01-30', 'Abidjan'], [$d['published_on'], $d['expires_on'], $d['location']]);
        $this->assertStringContainsString('Animer les réseaux.', $d['description']);
        $this->assertStringNotContainsString('Avis important', $d['description']);

        $n = Lecteur::liste('novojob', '<a href="mailto:?subject=Annonce consultée sur Novojob.com - Graphiste PAO&body=Bonjour,%0D%0AVoici une annonce : Graphiste PAO : https://www.novojob.com/cote-d-ivoire/offres-d-emploi/offre-d-emploi/cote-d-ivoire/136902-graphiste-pao">x</a>');
        $this->assertSame('Graphiste PAO', $n[0]['title']);
        $lien = fn ($t, $u) => '<a href="mailto:?subject=Annonce consultée sur Novojob.com - '.$t.'&body=Bonjour : https://www.novojob.com/cote-d-ivoire/offres-d-emploi/offre-d-emploi/cote-d-ivoire/'.$u.'">x</a>';
        $n = Lecteur::liste('novojob', $lien('AGENT DE PAIE', 'abidjan/12-agent-de-paie').$lien('Directeur', '11-directeur'));
        $this->assertSame([['AGENT DE PAIE', 'Abidjan, Côte d’Ivoire'], ['Directeur', 'Côte d’Ivoire']], array_map(fn ($o) => [$o['title'], $o['location']], $n));
        $this->assertStringEndsWith('/abidjan/12-agent-de-paie', $n[0]['url']);
        $d = Lecteur::detail('novojob', '<p>Lieu de travail</p><p>Abidjan</p><p>Date d\'expiration</p><p>24 Février 2027</p><p>Niveau de poste Confirmé</p><p>Type de contrat</p><p>CDD</p><p>Créer des maquettes.</p><p>Postuler</p>');
        $this->assertSame(['2027-02-24', 'CDD'], [$d['expires_on'], $d['contract_type']]);
        $this->assertStringContainsString('Créer des maquettes.', $d['description']);

        $j = Lecteur::liste('remotive', json_encode(['jobs' => [['url' => 'https://remotive.com/x/1', 'title' => 'Graphic Designer', 'company_name' => 'Acme', 'job_type' => 'full_time', 'publication_date' => '2026-12-30T10:00:00', 'candidate_required_location' => 'Worldwide', 'description' => '<p>Figma</p>']]]));
        $this->assertSame(['CDI', '2026-12-30', true], [$j[0]['contract_type'], $j[0]['published_on'], $j[0]['remote']]);
        $h = Lecteur::liste('himalayas', json_encode(['jobs' => [['guid' => 'https://himalayas.app/a', 'title' => 'Social Media Manager', 'companyName' => 'B', 'employmentType' => 'Contractor', 'locationRestrictions' => ['United States'], 'pubDate' => 1798600000, 'description' => 'x']]]));
        $this->assertSame(['Freelance', 'United States'], [$h[0]['contract_type'], $h[0]['location']]);
        $w = Lecteur::liste('wwr', '<rss><channel><item><title>Acme: Brand Designer</title><link>https://weworkremotely.com/r/1</link><region>Anywhere in the World</region><pubDate>Wed, 30 Dec 2026 10:00:00 +0000</pubDate><description><![CDATA[<p>Hi</p>]]></description></item></channel></rss>');
        $this->assertSame(['Brand Designer', 'Acme', '2026-12-30'], [$w[0]['title'], $w[0]['company'], $w[0]['published_on']]);
        $this->assertSame([], Lecteur::liste('wwr', 'pas du xml'));
        $this->assertSame([], Lecteur::liste('remotive', 'pas du json'));
    }

    public function test_radar_centre_sur_les_trois_familles_de_metiers(): void
    {
        $f = fn (string $t, string $d = '') => Analyste::analyser(['title' => $t, 'description' => $d])['formations'];
        foreach (['Infographiste PAO', 'Graphiste junior (H/F)', 'Graphic Designer', 'Designer graphique', 'Directrice artistique', 'Maquettiste'] as $t) {
            $this->assertSame(['DG'], $f($t), $t);
        }
        foreach (['Community manager', 'Social Media Manager', 'Responsable réseaux sociaux', 'Chargé de communication digitale'] as $t) {
            $this->assertSame(['CM'], $f($t), $t);
        }
        foreach (['ASSISTANTE DE DIRECTION', 'Assistant(e) de direction', 'Secrétaire-comptable', 'Secrétaire bilingue', 'Assistant(e) Administratif(ve) & RH', 'Assistante du DG', 'Executive Assistant', 'Secrétariat médical'] as $t) {
            $this->assertSame(['GIA'], $f($t), $t);
        }
        foreach (['Video Editor', 'Full Stack Web Designer', 'Media Buyer', 'SEO Specialist', 'Copywriter', 'Data Entry Clerk', 'Agent administratif et paie', 'Assistante commerciale', 'Assistante comptable', 'Secrétaire général', 'Conseiller promotion'] as $t) {
            $this->assertSame([], $f($t, 'Word, Excel, Photoshop, Canva, Facebook, Instagram'), $t);
        }
        $this->assertSame([], $f('Chargé de communication', 'Relations avec la presse.'));
        $this->assertSame(['CM'], $f('Chargé de communication', 'Animer la page Facebook et Instagram.'));
    }

    public function test_renoter_masque_les_anciennes_offres_hors_metier(): void
    {
        $l = fn ($t, $st) => JobLead::create(['source' => 'wwr', 'url' => 'https://x.test/'.$t, 'url_hash' => sha1($t), 'title' => $t, 'remote' => true, 'location' => 'Worldwide', 'score' => 70, 'formations' => ['DG'], 'status' => $st]);
        $video = $l('Video Editor', 'nouvelle');
        $garde = $l('Product Designer', 'gardee');
        $l('Graphic Designer', 'nouvelle');
        $this->artisan('evc:radar', ['--renoter' => true])->assertSuccessful();
        $this->assertSame(0, $video->fresh()->score);
        $this->assertSame(70, $garde->fresh()->score);
        Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(RadarJob::class)->set('onglet', 'toutes')
            ->assertSee('Graphic Designer')->assertSee('Product Designer')->assertDontSee('Video Editor')->assertSee('Assistanat de direction et secrétariat');
    }

    public function test_les_rubriques_metier_sont_lues_sans_doublon(): void
    {
        $x = fn ($id, $t) => '<item><title>Acme: '.$t.'</title><link>https://weworkremotely.com/r/'.$id.'</link><region>Anywhere in the World</region><description>d</description></item>';
        Http::fake(['*remote-design-jobs.rss' => Http::response('<rss><channel>'.$x(1, 'Graphic Designer').'</channel></rss>'),
            '*sales-and-marketing-jobs.rss' => Http::response('<rss><channel>'.$x(1, 'Graphic Designer').$x(2, 'Social Media Manager').$x(3, 'Sales Rep').'</channel></rss>'),
            '*all-other-remote-jobs.rss' => Http::response('non', 500)]);
        $r = app(Radar::class)->scanner('wwr');
        $this->assertSame(['ok', 3, 2, 2], [$r['etat'], $r['lues'], $r['nouvelles'], $r['utiles']]);
        $this->assertSame(2, JobLead::count());
    }

    public function test_note_selon_le_metier_le_lieu_et_les_arnaques(): void
    {
        $n = fn (array $o) => Analyste::analyser($o + ['published_on' => '2026-12-30']);
        $this->assertSame(0, $n(['title' => 'Électromécanicien', 'description' => 'Réparer des véhicules'])['score']);
        $this->assertSame(['CM'], $n(['title' => 'Community Manager (H/F)'])['formations']);
        $this->assertSame(['GIA'], $n(['title' => 'Assistante administrative'])['formations']);
        $monde = $n(['title' => 'Graphic Designer', 'remote' => true, 'location' => 'Worldwide'])['score'];
        $usa = $n(['title' => 'Graphic Designer', 'remote' => true, 'location' => 'USA'])['score'];
        $this->assertGreaterThanOrEqual(JobLead::SEUIL, $monde);
        $this->assertLessThan(JobLead::SEUIL, $usa);
        $a = $n(['title' => 'Infographiste', 'description' => 'Payez 10 000 FCFA de frais de dossier par Wave.']);
        $this->assertNotNull($a['alerte']);
        $this->assertNull($n(['title' => 'Infographiste', 'description' => 'Aucun paiement ne vous sera demandé, ni frais de dossier.'])['alerte']);
    }

    public function test_site_qui_refuse_mis_en_pause_et_page_modifiee_signalee(): void
    {
        $this->reponses(['www.novojob.com/*' => Http::response('non', 403), 'emploi.educarriere.ci*' => Http::response('<p>autre page</p>')]);
        $this->assertSame('refus', app(Radar::class)->scanner('novojob')['etat']);
        $this->assertTrue(JobRadarSource::find('novojob')->pause_jusqua->isFuture());
        $this->assertNotContains('novojob', app(Radar::class)->dues(9));
        $this->assertSame('erreur', app(Radar::class)->scanner('educarriere')['etat']);
    }

    public function test_commande_planifiee_previent_une_fois(): void
    {
        Notification::fake();
        $admin = $this->makeStaff('Super Administrateur');
        $this->reponses();
        $this->artisan('evc:radar', ['--source' => 'goafrica'])->assertSuccessful();
        $this->artisan('evc:radar', ['--source' => 'goafrica'])->assertSuccessful();
        Notification::assertSentToTimes($admin, Avis::class, 1);
        $this->artisan('evc:radar', ['--source' => 'inconnue'])->assertFailed();
    }

    public function test_tri_transfert_mise_en_page_et_attribution(): void
    {
        Notification::fake();
        $this->reponses();
        $admin = $this->makeStaff('Super Administrateur');
        $dg = $this->makeStudent(['DG']);
        $cm = $this->makeStudent(['CM']);
        app(Radar::class)->scanner('goafrica');
        $l = JobLead::aTrier()->sole();
        Livewire::actingAs($admin)->test(RadarJob::class)->assertSee('1 offre à trier')->assertSee('INFOGRAPHISTE JUNIOR')->assertDontSee('NOUNOU')
            ->call('ouvrir', $l->id)->assertSee('Pourquoi cette note')->assertSee('Le titre correspond au métier')->assertDontSee('<script>alert(1)', false)
            ->set('onglet', 'toutes')->assertDontSee('NOUNOU')->call('transferer', $l->id)->assertDispatched('radar-transferer', lead: $l->id);

        $form = Livewire::actingAs($admin)->test(Offres::class)->dispatch('radar-transferer', lead: $l->id)
            ->assertSet('title', 'INFOGRAPHISTE JUNIOR')->assertSet('ciblage', 'formations')->assertSet('expires_on', '2027-01-15');
        $this->assertStringContainsString('<h3>Missions principales</h3>', $form->get('description'));
        $this->assertStringContainsString('<li>Créer des visuels', $form->get('description'));
        $this->assertStringNotContainsString('<script', $form->get('description'));
        $form->set('ciblage', 'etudiants')->assertSee('Étudiants recommandés pour cette offre')->assertSee($dg->user->name)->assertDontSee($cm->user->name)
            ->call('ajouterRecommandes')->call('enregistrer', true)->assertHasNoErrors()->assertSet('vue', 'offres');

        $offre = JobOffer::sole();
        $this->assertSame(['publiee', $offre->id, 'transferee'], [$offre->status, $l->fresh()->job_offer_id, $l->fresh()->status]);
        $this->assertTrue(JobOffer::visibleFor($dg)->exists());
        $this->assertFalse(JobOffer::visibleFor($cm)->exists());
        Notification::assertSentTo($dg->user, Avis::class);
        Notification::assertNotSentTo($cm->user, Avis::class);
        Livewire::actingAs($dg->user)->test(OffresEtudiant::class)->assertSee('INFOGRAPHISTE JUNIOR')->assertSee('Voir l’annonce complète');
    }

    public function test_coller_une_annonce_linkedin(): void
    {
        $admin = $this->makeStaff('Super Administrateur');
        $texte = "NOUS RECRUTONS\nPoste : Community Manager\nEntreprise : Agence Baobab\nLieu : Abidjan, Marcory\nContrat : stage de 6 mois\nMissions : animer Facebook, Instagram et TikTok\nDate limite : 20/01/2027";
        $page = Livewire::actingAs($admin)->test(RadarJob::class)->set('coller', true)->set('collerTexte', 'court')->call('ajouter')->assertHasErrors('collerTexte')
            ->set('collerTexte', $texte)->set('collerUrl', 'https://www.linkedin.com/jobs/view/42/?trk=x')->call('ajouter')->assertHasNoErrors()->assertSet('onglet', 'gardee')->assertSee('Agence Baobab');
        $l = JobLead::sole();
        $this->assertSame(['linkedin', 'Community Manager', 'Agence Baobab', 'Abidjan, Marcory', 'Stage', '2027-01-20', ['CM']],
            [$l->source, $l->title, $l->company, $l->location, $l->contract_type, $l->expires_on->toDateString(), $l->formations]);
        $page->set('coller', true)->set('collerTexte', $texte)->set('collerUrl', 'https://www.linkedin.com/jobs/view/42/')->call('ajouter');
        $this->assertSame(1, JobLead::count());
        Http::assertNothingSent();   // LinkedIn n'est jamais lu par le serveur
    }

    public function test_acces_reserve_a_l_administration(): void
    {
        Livewire::actingAs($this->makeStudent()->user)->test(RadarJob::class)->assertForbidden();
    }
}
