<?php

namespace Tests\Feature;

use App\Livewire\Admin\CandidatureFiche;
use App\Models\Candidature;
use App\Notifications\Avis;
use App\Notifications\CandidatureMiseAJour;
use App\Notifications\RelanceQuestionnaire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class SaopTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    private function candidate(array $attributes = []): Candidature
    {
        return Candidature::create($attributes + ['reference' => Candidature::nextReference(), 'first_name' => 'Awa',
            'last_name' => 'Kouassi', 'email' => 'awa@example.test', 'phone' => '0700', 'formations' => ['DG'], 'stage' => 'eligible']);
    }

    public function test_acces_signe_et_eligibilite_obligatoires(): void
    {
        $c = $this->candidate();
        $this->get(route('candidature.questionnaire', $c))->assertForbidden();
        $this->postJson(route('candidature.questionnaire', $c), ['action' => 'start'])->assertForbidden();
        $other = $this->candidate();
        $this->get(str_replace('/'.$c->id.'/questionnaire', '/'.$other->id.'/questionnaire', $c->saopUrl()))->assertForbidden();
        $c->update(['stage' => 'recue']);
        $this->get($c->saopUrl())->assertForbidden();
    }

    public function test_demarrage_unique_et_rechargement_sans_remise_a_zero(): void
    {
        $c = $this->candidate();
        $url = $c->saopUrl();
        $this->get($url)->assertOk()->assertSee('Avant de commencer');
        $this->assertNull($c->fresh()->saop_started_at);
        $this->postJson($url, ['action' => 'save', 'answers' => [1 => 'Réponse']])->assertStatus(409);
        $this->postJson($url, ['action' => 'start'])->assertOk()->assertJsonPath('remaining', 1800);
        $start = $c->fresh()->saop_started_at;
        $this->travel(5)->minutes();
        $this->postJson($url, ['action' => 'start'])->assertOk()->assertJsonPath('remaining', 1500);
        $this->assertTrue($start->equalTo($c->fresh()->saop_started_at));
        $this->get($url)->assertOk()->assertSee('Déclaration d’engagement');
    }

    public function test_sauvegarde_progressive_et_blocage_a_exactement_30_minutes(): void
    {
        $c = $this->candidate();
        $url = $c->saopUrl();
        $this->postJson($url, ['action' => 'start'])->assertOk();
        $this->postJson($url, ['action' => 'save', 'answers' => [1 => 'Mon ordinateur personnel']])->assertOk();
        $this->postJson($url, ['action' => 'save', 'answers' => [2 => 'Connexion mobile']])->assertOk();
        $this->assertSame('Mon ordinateur personnel', $c->fresh()->saop_answers[1]);
        $this->travel(30)->minutes();
        $this->postJson($url, ['action' => 'save', 'answers' => [1 => 'Modification tardive']])->assertOk()->assertJsonPath('closed', true);
        $this->assertSame('Mon ordinateur personnel', $c->fresh()->saop_answers[1]);
        $this->postJson($url, ['action' => 'start'])->assertJsonPath('closed', true);
        $this->get($url)->assertOk()->assertSee('Les 30 minutes sont écoulées');
        $this->assertTrue($c->fresh()->saopClosed());
    }

    public function test_soumission_exige_les_11_reponses_puis_verrouille(): void
    {
        $c = $this->candidate();
        $url = $c->saopUrl();
        $this->postJson($url, ['action' => 'start'])->assertOk();
        $this->postJson($url, ['action' => 'submit', 'answers' => [1 => 'Réponse']])->assertUnprocessable()->assertJsonValidationErrors('answers.11');
        $answers = array_fill(1, 11, 'Ma réponse personnelle');
        $this->postJson($url, ['action' => 'submit', 'answers' => $answers])->assertOk()->assertJsonPath('closed', true);
        $this->assertNotNull($c->fresh()->saop_submitted_at);
        $this->get($url)->assertOk()->assertSee('Questionnaire clôturé')->assertSee('Vous pouvez maintenant fermer cette page.')
            ->assertDontSee('id="questionnaire"', false)->assertDontSee('<textarea', false);
        $this->postJson($url, ['action' => 'save', 'answers' => [1 => 'Modification']])->assertOk()->assertJsonPath('closed', true);
        $this->assertSame('Ma réponse personnelle', $c->fresh()->saop_answers[1]);
        $this->assertSame('eligible', $c->fresh()->stage);
    }

    public function test_validation_des_reponses_et_echappement_html(): void
    {
        $c = $this->candidate(['saop_started_at' => now()]);
        $url = $c->saopUrl();
        $this->postJson($url, ['action' => 'save', 'answers' => [99 => 'Invalide']])->assertUnprocessable();
        $this->postJson($url, ['action' => 'save', 'answers' => [1 => ['Invalide']]])->assertUnprocessable();
        $this->postJson($url, ['action' => 'save', 'answers' => [1 => str_repeat('a', 10001)]])->assertUnprocessable();
        $this->postJson($url, ['action' => 'save', 'answers' => [1 => '</textarea><script>alert(1)</script>']])->assertOk();
        $this->get($url)->assertSee('&lt;/textarea&gt;&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_mail_eligible_contient_le_lien_du_questionnaire(): void
    {
        $c = $this->candidate();
        $mail = (new CandidatureMiseAJour($c, 'eligible'))->toMail(new AnonymousNotifiable);
        $this->assertStringContainsString('Accéder à mon questionnaire SAOP', (string) $mail->render());
        $this->get($mail->viewData['questionnaireUrl'])->assertOk();
        $this->assertStringContainsString($mail->viewData['questionnaireUrl'], view($mail->view['text'], $mail->viewData)->render());
    }

    public function test_administration_consulte_et_valide_apres_cloture_uniquement(): void
    {
        Notification::fake();
        $admin = $this->makeStaff('Super Administrateur');
        $c = $this->candidate();
        $page = Livewire::actingAs($admin)->test(CandidatureFiche::class, ['candidature' => $c]);
        $page->call('etape', 'test');
        $this->assertSame('eligible', $c->fresh()->stage);
        Notification::assertNothingSent();
        $c->update(['saop_started_at' => now()->subMinutes(30), 'saop_answers' => [1 => 'Ordinateur partagé, besoin d’accompagnement']]);
        $page = Livewire::actingAs($admin)->test(CandidatureFiche::class, ['candidature' => $c]);
        $page->assertSee('Ordinateur partagé, besoin d’accompagnement')->assertSee('Temps écoulé');
        $page->call('etape', 'test');
        $this->assertSame('test', $c->fresh()->stage);
        Notification::assertSentOnDemand(CandidatureMiseAJour::class);
    }

    public function test_relance_du_test_par_mail_et_whatsapp(): void
    {
        Notification::fake();
        $admin = $this->makeStaff('Super Administrateur');
        $c = $this->candidate(['phone' => '07 47 25 95 07', 'country' => 'Côte d’Ivoire']);
        $page = Livewire::actingAs($admin)->test(CandidatureFiche::class, ['candidature' => $c])
            ->assertSee('Relancer par WhatsApp')->assertSee('Relancer par e-mail')->assertSee('https://wa.me/2250747259507?text=', false);

        $page->call('relancerMail')->assertSee('1 relance')->assertSee('e-mail envoyé');
        Notification::assertSentOnDemandTimes(RelanceQuestionnaire::class, 1);
        $page->call('relancerMail');   // double clic : un seul e-mail
        Notification::assertSentOnDemandTimes(RelanceQuestionnaire::class, 1);
        $this->travel(11)->minutes();
        $page->call('relancerMail');
        Notification::assertSentOnDemandTimes(RelanceQuestionnaire::class, 2);
        $page->call('noterWhatsapp')->assertSee('3 relances')->assertSee('WhatsApp ouvert');

        $mail = (new RelanceQuestionnaire($c))->toMail(new AnonymousNotifiable);
        $this->assertStringContainsString('Votre test d’éligibilité vous attend', (string) $mail->render());
        $this->get($mail->viewData['questionnaireUrl'])->assertOk();
        preg_match('#https?://\S+questionnaire\S+#', $c->messageRelance(), $lien);
        $this->get($lien[0])->assertOk();
        $c->update(['saop_started_at' => now()->subMinutes(10)]);
        $this->assertStringContainsString('Il vous reste 20 min', $c->messageRelance());
    }

    public function test_relance_impossible_hors_du_test(): void
    {
        Notification::fake();
        $admin = $this->makeStaff('Super Administrateur');
        foreach ([['stage' => 'recue'], ['saop_started_at' => now()->subHour()], ['stage' => 'test', 'saop_submitted_at' => now()]] as $etat) {
            $c = $this->candidate($etat);
            Livewire::actingAs($admin)->test(CandidatureFiche::class, ['candidature' => $c])->assertDontSee('Relancer par e-mail')
                ->call('relancerMail')->call('noterWhatsapp');
        }
        Notification::assertNothingSent();
        $this->assertSame(0, \App\Models\AuditLog::where('action', 'like', 'Relance%')->count());
    }

    public function test_numero_whatsapp_du_candidat(): void
    {
        foreach ([['+225 07 47 25 95 07', null, '2250747259507'], ['0033 6 05 66 88 23', null, '33605668823'], ['0605668823', 'France', '33605668823'],
            ['+226 70 00 00 00', 'Burkina Faso', '22670000000'], ['0700', null, null]] as [$tel, $pays, $attendu]) {
            $this->assertSame($attendu ? 'https://wa.me/'.$attendu : null, (new Candidature(['phone' => $tel, 'country' => $pays]))->whatsapp());
        }
    }

    public function test_photo_du_candidat_en_grand(): void
    {
        $html = Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(CandidatureFiche::class, ['candidature' => $this->candidate()])
            ->assertSee('Aucune photo d’identité jointe.')->html();
        $this->assertMatchesRegularExpression('/<span class="ini" style="[^"]*280px[^"]*aspect-ratio:4\/5/', $html);
    }

    public function test_l_equipe_est_prevenue_quand_le_test_est_envoye(): void
    {
        Notification::fake();
        $admin = $this->makeStaff('Super Administrateur');
        $c = $this->candidate();
        $url = $c->saopUrl();
        $this->postJson($url, ['action' => 'start'])->assertOk();
        $this->postJson($url, ['action' => 'save', 'answers' => [1 => 'Ordinateur']])->assertOk();
        Notification::assertNothingSent();
        Livewire::actingAs($admin)->test(CandidatureFiche::class, ['candidature' => $c->fresh()])->assertSee('Test en cours')->assertDontSee('test-recu', false);
        $this->postJson($url, ['action' => 'submit', 'answers' => array_fill(1, 11, 'Ma réponse')])->assertOk();
        $this->postJson($url, ['action' => 'submit', 'answers' => array_fill(1, 11, 'Encore')])->assertOk();
        $this->get($url)->assertOk();
        Notification::assertSentToTimes($admin, Avis::class, 1);
        Notification::assertSentTo($admin, Avis::class, fn ($n, $canaux) => $n->title === 'Test d’éligibilité reçu' && $n->url === route('admin.candidature', $c) && $canaux === ['database', 'mail']
            && str_contains((string) $n->toMail($admin)->render(), 'Évaluer le test'));

        Livewire::actingAs($admin)->test(CandidatureFiche::class, ['candidature' => $c->fresh()])->assertSee('Test répondu, à évaluer')->assertSee('Awa a répondu au test')->assertSee('test-recu', false)
            ->call('etape', 'test')->assertDontSee('Test répondu, à évaluer')->assertSee('Test déjà évalué.');
    }

    public function test_temps_ecoule_signale_une_fois_et_liste_des_tests_a_evaluer(): void
    {
        Notification::fake();
        $admin = $this->makeStaff('Super Administrateur');
        $c = $this->candidate(['saop_started_at' => now()->subMinutes(31), 'saop_answers' => [1 => 'Ordinateur']]);
        $this->candidate(['first_name' => 'Zoé', 'email' => 'zoe@example.test']);
        $this->postJson($c->saopUrl(), ['action' => 'save', 'answers' => []])->assertJsonPath('closed', true);
        $this->get($c->saopUrl())->assertOk();
        Notification::assertSentToTimes($admin, Avis::class, 1);
        Notification::assertSentTo($admin, Avis::class, fn ($n) => str_contains($n->body, '1 réponse sur 11'));
        Livewire::actingAs($admin)->test(\App\Livewire\Admin\Candidatures::class)->assertSee('Tests à évaluer')->assertSee('Temps écoulé')
            ->set('etape', 'evaluer')->assertSee('awa@example.test')->assertDontSee('zoe@example.test');
    }

    public function test_le_tableau_de_bord_ne_liste_que_les_candidats_sans_compte(): void
    {
        $admin = $this->makeStaff('Super Administrateur');
        $etudiant = $this->makeStudent();
        $this->candidate(['last_name' => 'Attente', 'email' => 'attente@example.test']);
        $this->candidate(['last_name' => 'Nouveau', 'email' => 'nouveau@example.test', 'stage' => 'recue']);
        $this->candidate(['last_name' => 'Active', 'email' => 'active@example.test', 'stage' => 'activee']);
        $this->candidate(['last_name' => 'Refuse', 'email' => 'refuse@example.test', 'stage' => 'refusee']);
        $this->candidate(['last_name' => 'Rattache', 'email' => 'rattache@example.test', 'student_id' => $etudiant->id]);
        $this->candidate(['last_name' => 'Memail', 'email' => $etudiant->user->email]);
        Livewire::actingAs($admin)->test(\App\Livewire\Admin\Dashboard::class)->assertSee('2 candidats sans compte étudiant')
            ->assertSee('Awa Attente')->assertSee('Awa Nouveau')
            ->assertDontSee('Awa Active')->assertDontSee('Awa Refuse')->assertDontSee('Awa Rattache')->assertDontSee('Awa Memail');
    }

    public function test_les_dossiers_recus_passent_avant_les_dossiers_traites(): void
    {
        $this->candidate(['last_name' => 'Recu', 'stage' => 'recue'])->forceFill(['created_at' => now()->subDays(20)])->save();
        $this->candidate(['last_name' => 'Repondu', 'saop_started_at' => now()->subDay(), 'saop_submitted_at' => now()->subDay()])->forceFill(['created_at' => now()->subWeek()])->save();
        $this->candidate(['last_name' => 'Eligible']);
        $page = Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(\App\Livewire\Admin\Candidatures::class);
        $page->assertSeeInOrder(['Dossiers reçus, à étudier', 'Awa Recu', 'Dossiers déjà traités', 'Awa Repondu', 'Awa Eligible']);
        $page->set('etape', 'eligible')->assertDontSee('Dossiers déjà traités');
    }

    public function test_la_liste_montre_le_lieu_et_l_avancement(): void
    {
        $this->candidate(['city' => 'Abidjan', 'country' => 'Côte d’Ivoire', 'answers' => ['Commune' => ['Angré']]]);
        Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(\App\Livewire\Admin\Candidatures::class)
            ->assertSee('Angré, Abidjan, Côte d’Ivoire')->assertSee('Étape 2 sur 5')->assertSee('ini-liste', false);
    }

    public function test_relance_automatique_apres_48_heures(): void
    {
        Notification::fake();
        $admin = $this->makeStaff('Super Administrateur');
        $c = $this->candidate(['stage' => 'recue', 'phone' => '0747259507']);
        $commence = $this->candidate(['stage' => 'recue', 'email' => 'commence@example.test']);
        $ancien = $this->candidate(['stage' => 'recue', 'email' => 'ancien@example.test']);
        foreach ([$c, $commence, $ancien] as $x) {
            Livewire::actingAs($admin)->test(CandidatureFiche::class, ['candidature' => $x])->call('etape', 'eligible');
        }
        \App\Models\AuditLog::where('subject', $ancien->reference)->update(['created_at' => now()->subDays(45)]);
        $commence->update(['saop_started_at' => now()->subHour()]);
        auth()->logout();
        $this->travel(47)->hours();
        $this->artisan('evc:relances-test')->assertSuccessful();
        Notification::assertNotSentTo(new AnonymousNotifiable, RelanceQuestionnaire::class);
        $this->travel(2)->hours();
        $this->artisan('evc:relances-test')->assertSuccessful();
        $this->artisan('evc:relances-test')->assertSuccessful();   // une seule fois
        Notification::assertSentOnDemandTimes(RelanceQuestionnaire::class, 1);
        Notification::assertSentTo($admin, Avis::class, fn ($n) => $n->title === 'Relance automatique : Awa Kouassi' && $n->url === route('admin.candidature', $c));
        Livewire::actingAs($admin)->test(CandidatureFiche::class, ['candidature' => $c->fresh()])->assertSee('Relance automatique faite par e-mail')->assertSee('relance automatique envoyée par e-mail')
            ->call('noterWhatsapp')->assertDontSee('Relance automatique faite par e-mail')->assertSee('2 relances');
    }

    public function test_une_relance_manuelle_repousse_la_relance_automatique(): void
    {
        Notification::fake();
        $admin = $this->makeStaff('Super Administrateur');
        $c = $this->candidate(['stage' => 'recue']);
        $page = Livewire::actingAs($admin)->test(CandidatureFiche::class, ['candidature' => $c])->call('etape', 'eligible')->assertSee('Sans réponse, relance automatique par e-mail');
        $this->travel(40)->hours();
        $page->call('relancerMail');
        $this->travel(10)->hours();
        $this->artisan('evc:relances-test');
        Notification::assertSentOnDemandTimes(RelanceQuestionnaire::class, 1);
        $this->travel(40)->hours();
        $this->artisan('evc:relances-test');
        Notification::assertSentOnDemandTimes(RelanceQuestionnaire::class, 2);
    }
}
