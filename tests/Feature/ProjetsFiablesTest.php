<?php

namespace Tests\Feature;

use App\Livewire\Etudiant\ProjetDetail;
use App\Livewire\Etudiant\Projets;
use App\Livewire\Shared\Profil;
use App\Models\Assignment;
use App\Models\Candidature;
use App\Models\Formation;
use App\Models\Project;
use App\Models\Promotion;
use App\Models\Student;
use App\Notifications\Avis;
use App\Services\ProjectService;
use App\Support\Liens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Projets et profil étudiant : envois, délais, liens, rappels et informations personnelles. */
class ProjetsFiablesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    private function projet(string $code = 'DG'): Project
    {
        return Project::create(['formation_id' => Formation::where('code', $code)->value('id'), 'title' => 'AA-01 — Affiche', 'type' => 'Pratique', 'brief' => 'x', 'published' => true]);
    }

    private function attribue(Student $s, string $status = 'encours', int $jours = 5, array $plus = []): Assignment
    {
        return Assignment::create(['project_id' => $this->projet()->id, 'student_id' => $s->id, 'due_on' => now()->addDays($jours)->startOfDay(), 'status' => $status] + $plus);
    }

    /** Toute tentative d'e-mail échoue, comme lorsque le serveur de messagerie ne répond pas. */
    private function couperLesEmails(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        Mail::purge('smtp');
    }

    public function test_un_email_en_echec_n_empeche_ni_l_attribution_ni_la_correction(): void
    {
        $this->couperLesEmails();
        $svc = app(ProjectService::class);
        $students = collect(range(1, 3))->map(fn () => $this->makeStudent());
        $this->assertSame([3, 0], $svc->assign($p = $this->projet(), $students, now()->addDays(5)));
        $a = Assignment::where('project_id', $p->id)->firstOrFail();
        $a->update(['status' => 'soumis']);
        $svc->validate($a, 'Acquis', null);
        $this->assertSame('valide', $a->fresh()->status);
        $this->assertSame(2, $a->student->user->notifications()->count(), 'La cloche reçoit quand même les deux messages.');
    }

    public function test_le_delai_du_premier_projet_part_de_la_rentree_puis_de_la_premiere_connexion(): void
    {
        Notification::fake();
        Project::query()->delete();
        $this->projet();
        $s = $this->makeStudent();
        $rentree = now()->addDays(10)->startOfDay();
        $promo = Promotion::create(['name' => 'Future', 'starts_on' => $rentree, 'ends_on' => now()->addMonths(6), 'status' => 'ouverte']);
        $s->update(['promotion_id' => $promo->id]);
        $s->enrollments()->update(['promotion_id' => $promo->id]);
        $s->user->forceFill(['email_verified_at' => null])->save();
        $a = app(ProjectService::class)->assignNextAuto($s->fresh(), Formation::where('code', 'DG')->value('id'));
        $this->assertSame($rentree->copy()->addDays(5)->toDateString(), $a->due_on->toDateString());

        $this->travel(20)->days();
        $token = \Illuminate\Support\Facades\Password::broker('activations')->createToken($s->user);
        $this->post(route('password.update'), ['token' => $token, 'activation' => 1, 'email' => $s->user->email, 'password' => 'Nouveau2027', 'password_confirmation' => 'Nouveau2027'])->assertSessionHasNoErrors();
        $this->assertNotNull($s->user->fresh()->email_verified_at);
        $this->assertSame(now()->addDays(5)->toDateString(), $a->fresh()->due_on->toDateString());
    }

    public function test_les_liens_sans_https_sont_completes_et_les_mauvais_signales(): void
    {
        Notification::fake();
        $s = $this->makeStudent();
        $a = $this->attribue($s);
        $page = Livewire::actingAs($s->user)->test(ProjetDetail::class, ['assignment' => $a])
            ->set('liens', "behance.net/awa\nmon affiche")->call('deposer')->assertHasErrors('liens')->assertSee('Ceci n’est pas un lien');
        $this->assertSame('encours', $a->fresh()->status);
        $page->set('liens', "behance.net/awa\nhttps://drive.google.com/x?a=1")->call('deposer')->assertHasNoErrors();
        $this->assertSame(['https://behance.net/awa', 'https://drive.google.com/x?a=1'], $a->submissions()->first()->links);
        foreach (['javascript:alert(1)', 'data:text/html,x', 'http://localhost', 'https://moi@site.com', 'bonjour', 'https://'] as $mauvais) {
            $this->assertNull(Liens::normaliser($mauvais), $mauvais);
        }
    }

    public function test_un_envoi_de_fichier_rate_est_affiche(): void
    {
        $s = $this->makeStudent();
        Livewire::actingAs($s->user)->test(ProjetDetail::class, ['assignment' => $this->attribue($s)])
            ->call('_uploadErrored', 'fichiers', null, true)->assertSee('L’envoi n’a pas abouti')
            ->call('demarrer')->assertOk();
    }

    public function test_le_formateur_est_prevenu_par_email_sinon_l_administration(): void
    {
        Notification::fake();
        $admin = $this->makeStaff('Super Administrateur');
        $s = $this->makeStudent();
        $svc = app(ProjectService::class);
        $a = $this->attribue($s);
        $svc->submit($a, [], ['https://example.test/1'], null);
        Notification::assertSentTo($admin, Avis::class, fn (Avis $n, array $voies) => $n->title === 'Projet rendu' && in_array('mail', $voies, true) && $n->url === route('admin.projets'));

        $formateur = $this->makeStaff('formateur', 'DG');
        $b = $this->attribue($s);
        $svc->submit($b, [], ['https://example.test/2'], null);
        Notification::assertSentTo($formateur, Avis::class, fn (Avis $n, array $voies) => in_array('mail', $voies, true) && str_contains($n->toMail($formateur)->render(), 'Corriger ce projet'));
        Notification::assertSentToTimes($admin, Avis::class, 1);
    }

    public function test_un_double_clic_ne_cree_qu_un_depot_et_un_projet_valide_reste_valide(): void
    {
        Notification::fake();
        $s = $this->makeStudent();
        $svc = app(ProjectService::class);
        $a = $this->attribue($s);
        [$clic1, $clic2] = [Assignment::find($a->id), Assignment::find($a->id)];
        $svc->submit($clic1, [], ['https://example.test/1'], null);
        $this->refuse(fn () => $svc->submit($clic2, [], ['https://example.test/1'], null));
        $this->assertSame(1, $a->submissions()->count());

        $ecran = Assignment::find($a->id);
        $svc->validate(Assignment::find($a->id), 'Acquis', null);
        $this->refuse(fn () => $svc->rework($ecran, 'À refaire'));
        $this->refuse(fn () => $svc->validate($ecran, 'Excellent', null));
        $this->assertSame(['valide', 'Acquis'], [$a->fresh()->status, $a->fresh()->appreciation]);
    }

    private function refuse(callable $action): void
    {
        try {
            $action();
            $this->fail('Cette action devait être refusée.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
    }

    public function test_rappels_deux_jours_avant_puis_en_retard_une_seule_fois(): void
    {
        Notification::fake();
        $s = $this->makeStudent();
        $a = $this->attribue($s, 'afaire', 3);
        $this->artisan('evc:rappels-projets')->expectsOutputToContain('0 rappel');
        $this->travel(1)->days();
        $this->artisan('evc:rappels-projets --dry-run')->expectsOutputToContain('1 rappel');
        Notification::assertNothingSent();
        $this->artisan('evc:rappels-projets')->expectsOutputToContain('1 rappel');
        $this->artisan('evc:rappels-projets')->expectsOutputToContain('0 rappel');
        Notification::assertSentTo($s->user, Avis::class, fn (Avis $n, array $v) => $n->title === 'Projet à rendre bientôt' && in_array('mail', $v, true) && $n->toMail($s->user)->render() !== '');
        $this->travel(3)->days();
        $this->artisan('evc:rappels-projets')->expectsOutputToContain('1 rappel');
        $this->artisan('evc:rappels-projets')->expectsOutputToContain('0 rappel');
        Notification::assertSentTo($s->user, Avis::class, fn (Avis $n) => $n->title === 'Projet en retard');
        $a->update(['due_on' => now()->subDays(30)]);
        $this->artisan('evc:rappels-projets')->expectsOutputToContain('0 rappel');
        $a->update(['due_on' => now()->addDay(), 'status' => 'soumis']);
        $this->artisan('evc:rappels-projets')->expectsOutputToContain('0 rappel');
    }

    public function test_plusieurs_projets_en_retard_donnent_un_seul_email(): void
    {
        Notification::fake();
        $s = $this->makeStudent();
        $autre = $this->makeStudent();
        $lot = collect([2, 3, 5])->map(fn ($j) => $this->attribue($s, 'afaire', -$j));
        $this->attribue($autre, 'afaire', -3);
        $this->artisan('evc:rappels-projets')->expectsOutputToContain('2 rappel');
        $this->artisan('evc:rappels-projets')->expectsOutputToContain('0 rappel');
        Notification::assertSentToTimes($s->user, Avis::class, 1);
        Notification::assertSentTo($s->user, Avis::class, fn (Avis $n) => $n->title === '3 projets en retard' && str_contains($n->toMail($s->user)->render(), 'Ouvrir mes projets'));
        Notification::assertSentTo($autre->user, Avis::class, fn (Avis $n) => $n->title === 'Projet en retard');
        $lot->each(fn ($a) => $this->assertNotNull($a->fresh()->rappel_retard));
    }

    public function test_un_projet_reste_visible_apres_un_changement_de_formation(): void
    {
        $s = $this->makeStudent();
        $this->attribue($s);
        $s->enrollments()->update(['formation_id' => Formation::where('code', 'CM')->value('id')]);
        Livewire::actingAs($s->user->fresh())->test(Projets::class)->assertSee('AA-01 — Affiche');
    }

    public function test_ouvrir_un_projet_marque_sa_notification_lue(): void
    {
        $s = $this->makeStudent();
        $a = $this->attribue($s);
        $s->user->notify(new Avis('Nouveau projet', 'x', route('etudiant.projet', $a)));
        $s->user->notify(new Avis('Paiement reçu', 'x', route('etudiant.paiements')));
        Livewire::actingAs($s->user)->test(ProjetDetail::class, ['assignment' => $a]);
        $this->assertSame(1, $s->user->unreadNotifications()->count());
    }

    public function test_le_profil_enregistre_les_reseaux_et_le_contact_d_urgence(): void
    {
        $s = $this->makeStudent();
        $page = Livewire::actingAs($s->user)->test(Profil::class)
            ->set('reseaux.facebook', 'facebook.com/awa.kone')->set('reseaux.instagram', '@awa_design')->set('reseaux.linkedin', 'https://exemple.com/awa')
            ->call('enregistrer')->assertHasErrors('reseaux.linkedin')->assertSet('onglet', 'reseaux')->assertSee('Ce n’est pas un lien LinkedIn');
        $this->assertNull($s->fresh()->reseaux);
        $page->set('reseaux.linkedin', 'www.linkedin.com/in/awa')->set('reseaux.site', 'awa-design.com')->set('logiciels', 'Photoshop, Canva')->set('disponibilite', 'Le soir')
            ->set('urgence.nom', 'Moussa Koné')->set('urgence.tel', 'abc')->call('enregistrer')->assertHasErrors('urgence.tel')->assertSet('onglet', 'urgence')
            ->set('urgence.tel', '+225 01 01 01 01 01')->set('name', '')->call('enregistrer')->assertHasErrors('name')->assertSet('onglet', 'identite')
            ->set('name', 'Awa Koné')->call('enregistrer')->assertHasNoErrors();
        $s = $s->fresh();
        $this->assertEquals(['facebook' => 'https://facebook.com/awa.kone', 'instagram' => 'https://www.instagram.com/awa_design', 'linkedin' => 'https://www.linkedin.com/in/awa', 'site' => 'https://awa-design.com'], $s->reseaux);
        $this->assertSame('Moussa Koné', $s->urgence['nom']);
        $this->actingAs($this->makeStaff('Super Administrateur'))->get(route('admin.etudiant', [$s, 'onglet' => 'compte']))->assertOk()
            ->assertSee('https://www.linkedin.com/in/awa', false)->assertSee('Moussa Koné')->assertSee('Photoshop, Canva')->assertSee('Le soir');
    }

    public function test_le_profil_reprend_les_reponses_de_la_preinscription(): void
    {
        $s = $this->makeStudent();
        Candidature::create(['reference' => 'PRE-X', 'first_name' => 'A', 'last_name' => 'K', 'email' => 'a@example.test', 'phone' => '07', 'formations' => ['DG'], 'stage' => 'active', 'student_id' => $s->id,
            'answers' => ['Contact - Nom' => ['Koné'], 'Contact - Prénoms' => ['Moussa'], 'Contact - Lien' => ['Frère'], 'Contact - WhatsApp' => ['+2250101010101'], 'Contact - Ville' => ['Bouaké'],
                'Liens pages et profils' => ["facebook.com/awa\nhttps://instagram.com/awa"]]]);
        Livewire::actingAs($s->user)->test(Profil::class)->assertSet('urgence.nom', 'Moussa Koné')->assertSet('urgence.tel', '+2250101010101')
            ->assertSet('reseaux.facebook', 'https://facebook.com/awa')->assertSet('reseaux.instagram', 'https://instagram.com/awa')
            ->set('reseaux.facebook', '')->set('reseaux.instagram', '')->call('enregistrer')->assertHasNoErrors();
        $this->assertSame([], $s->fresh()->liensReseaux(), 'Un lien effacé par l’étudiant ne revient pas.');
    }
}
