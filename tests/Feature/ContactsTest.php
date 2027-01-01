<?php

namespace Tests\Feature;

use App\Livewire\Admin\ActualiteEditeur;
use App\Livewire\Admin\Contacts;
use App\Livewire\Admin\EtudiantFiche;
use App\Models\{Campagne, CampagneEnvoi, Candidature, Contact, Conversation, NewsletterSubscriber, Payment, Student, User};
use App\Notifications\MessageCampagne;
use App\Services\{ImportContacts, PaymentService};
use App\Support\{Pays, Publics, StatsGlobales};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Notification, Storage};
use Livewire\Livewire;
use Tests\TestCase;

class ContactsTest extends TestCase
{
    use RefreshDatabase;

    private function paquet(): string
    {
        return json_encode(['contacts' => [
            ['email' => 'Awa@Example.test', 'nom' => 'Awa Koné', 'telephone' => '0701020304', 'pays' => 'COTE D IVOIRE', 'formations' => ['DG'], 'origines' => ['programme'], 'date' => '2026-03-01', 'newsletter' => true],
            ['email' => 'moussa@example.test', 'nom' => 'Moussa Traoré', 'pays' => 'Malienne', 'formations' => ['DG', 'CM'], 'origines' => ['ancien_etudiant'], 'date' => '2026-01-01'],
            ['email' => 'pas-un-mail', 'nom' => 'X']],
            'abonnes' => [['email' => 'parti@example.test'], ['email' => 'lecteur@example.test', 'nom' => 'Lecteur']],
            'preinscriptions' => [['id' => 76, 'prenom' => 'Carole', 'nom' => 'Oubliée', 'email' => 'carole@example.test', 'formations' => ['CM'], 'date' => '2026-02-02 05:56:12']]]);
    }

    public function test_import_relance_progressive_et_desinscription(): void
    {
        Notification::fake();
        $this->seedBase();
        $admin = $this->makeStaff('Super Administrateur');
        NewsletterSubscriber::create(['email' => 'parti@example.test', 'unsubscribed_at' => now()]);
        $page = Livewire::actingAs($admin)->test(Contacts::class)->set('import', true)->assertDontSee('disabled>Importer', false)->set('fichier', UploadedFile::fake()->createWithContent('export.json', $this->paquet()))->call('importer')->assertHasNoErrors()->assertSee('Awa Koné')->assertSee('Reçoit les actualités');
        $this->assertSame(['Côte d’Ivoire', 'Mali'], Contact::orderBy('id')->pluck('country')->all());
        $this->assertNotNull(NewsletterSubscriber::firstWhere('email', 'parti@example.test')->unsubscribed_at, 'Un désabonné ne revient jamais.');
        $this->assertSame(2, NewsletterSubscriber::actifs()->count());
        $this->assertSame('2026-02-02', Candidature::firstWhere('email', 'carole@example.test')->created_at->toDateString());
        $this->assertSame(1, Candidature::anciens()->count());
        $n = app(ImportContacts::class)->depuis($this->paquet(), 'json');
        $this->assertSame([0, 0, 0], [$n['contacts'], $n['abonnes'], $n['preinscriptions']], 'Rejouable sans doublon.');
        Notification::assertNothingSent();

        $eleve = $this->makeStudent(['DG']);
        Contact::create(['email' => $eleve->user->email, 'origines' => ['programme']]);
        $this->assertSame(['awa@example.test'], Publics::personnes(['programme'])->pluck('email')->all(), 'Un étudiant en cours n’est pas relancé.');
        foreach (range(1, 6) as $i) {
            Contact::create(['email' => "p$i@example.test", 'origines' => ['programme']]);
        }
        $page->call('rediger')->assertSee('7 personnes')->set('c.publics', [])->call('envoyer')->assertHasErrors('c.publics')
            ->set('c.publics', ['programme', 'newsletter', 'candidats', 'anciens'])->call('envoyer')->assertHasNoErrors()->assertSee('En cours');
        Notification::assertNothingSent();
        $this->assertSame(10, CampagneEnvoi::count());
        NewsletterSubscriber::updateOrCreate(['email' => 'p1@example.test'], ['unsubscribed_at' => now()]);   // se retire entre-temps
        $this->artisan('evc:campagnes');
        $this->assertLessThanOrEqual(5, CampagneEnvoi::where('etat', 'envoye')->count());
        $this->artisan('evc:campagnes');
        $this->artisan('evc:campagnes');
        $this->artisan('evc:campagnes');
        Notification::assertSentOnDemandTimes(MessageCampagne::class, 9);
        $this->assertSame(['total' => 10, 'envoye' => 9, 'attente' => 0, 'echec' => 0, 'exclu' => 1], Campagne::first()->bilan());

        $mail = (new MessageCampagne(Campagne::first(), new NewsletterSubscriber(['email' => 'awa@example.test', 'name' => 'Awa'])))->toMail(new \stdClass);
        $this->assertStringContainsString('Bonjour Awa,', (string) $mail->render());
        $this->get($mail->viewData['desinscriptionUrl'])->assertOk()->assertSee('désabonné');
        $this->assertNotContains('awa@example.test', Publics::personnes(['programme'])->pluck('email')->all());

        $csv = app(ImportContacts::class)->depuis("Nom;Prénom;E-mail;Téléphone;Pays;Formation\nKoffi;Ama;ama@example.test;0102;Togolaise;Design graphique", 'csv');
        $this->assertSame(1, $csv['contacts']);
        $this->assertSame(['Ama Koffi', 'Togo', ['DG'], ['import']], array_values(Contact::firstWhere('email', 'ama@example.test')->only(['name', 'country', 'formations', 'origines'])));
        Livewire::actingAs($this->makeStaff('formateur', 'DG'))->test(Contacts::class)->assertForbidden();
    }

    public function test_statistiques_globales_sur_le_tableau_de_bord(): void
    {
        $this->travelTo('2026-12-31 10:00:00');
        $this->seedBase();
        $s = $this->makeStudent(['DG']);
        $s->update(['country' => 'Côte d\'Ivoire']);
        Contact::create(['email' => mb_strtolower($s->user->email), 'country' => 'Guinée', 'formations' => ['CM'], 'origines' => ['ancien_etudiant']]);   // même personne
        Contact::create(['email' => 'b@example.test', 'country' => 'Mali', 'formations' => ['DG'], 'origines' => ['ancien_etudiant', 'programme']]);
        $x = StatsGlobales::tout();
        $this->assertSame([2, 1, 1130, 851, 1], [$x['etudiants'], $x['actifs'], $x['projets'], $x['valides'], $x['programmes']]);
        $this->assertSame(['DG' => 2, 'CM' => 1], $x['formations']->pluck('etudiants', 'code')->only(['DG', 'CM'])->all());
        $this->assertSame(3, $x['pays']->count());
        $r = $this->actingAs($this->makeStaff('Super Administrateur'))->get(route('admin.dashboard'))->assertOk()->assertSee('EVC en chiffres')->assertSee('1 130')->assertSee('2 042')->assertSee('3 mois');
        $page = $this->get(route('admin.chiffres'))->assertOk()->assertSee('2 042')->assertSee('18 pays représentés sur 4 continents')->assertSee('Année par année')->assertSee('988')->assertSee('À compléter')->assertSee('La vie sur MY EVC');
        Livewire::test(\App\Livewire\Admin\Chiffres::class)->call('exporter')->assertFileDownloaded('evc-en-chiffres-'.now()->format('Y-m-d').'.csv');
        $this->assertSame(1130, $x['mois']->sum(fn ($m) => array_sum($m)));
        foreach (['IVOIRIEN' => 'Côte d’Ivoire', 'Guineen' => 'Guinée', 'Nigerienne' => 'Niger', 'Nigeria' => 'Nigéria', 'USA' => 'États-Unis', 'Homme' => null, 'IVOIRIENNE SENEGALAISE BURKINABE' => 'Côte d’Ivoire'] as $a => $b) {
            $this->assertSame($b, Pays::nom($a), $a);
        }
    }

    public function test_chiffres_par_mois_trois_mois_six_mois_et_annee(): void
    {
        $this->seedBase();
        $this->travelTo('2026-12-31 10:00:00');
        Contact::create(['email' => 'a@example.test', 'country' => 'Mali', 'formations' => ['DG'], 'origines' => ['ancien_etudiant'], 'contacted_at' => '2025-06-10']);
        Contact::create(['email' => 'b@example.test', 'country' => 'Togo', 'formations' => ['PERSO'], 'origines' => ['ancien_etudiant'], 'contacted_at' => '2026-10-10']);
        foreach (['tout' => [1130, 851, 2], '2026-10' => [71, 46, 1], '3m' => [158, 100, 1], '6m' => [489, 312, 1], '2025' => [88, 85, 1], '2026' => [1042, 766, 1], '2023' => [0, 0, 2040], '2022' => [0, 0, 0], '2027-05' => [1130, 851, 2], "x'" => [1130, 851, 2]] as $c => $attendu) {
            $p = StatsGlobales::periode((string) $c);
            $this->assertSame($attendu, [$p['projets'], $p['valides'], $p['etudiants']], (string) $c);
        }
        $this->assertSame([], array_filter(StatsGlobales::periode('6m')['courbe']->keys()->all(), fn ($m) => $m > '2026-12'));
        $this->assertSame(553, StatsGlobales::periode('6m')['avant']['projets']);   // janvier à juin
        $page = Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(\App\Livewire\Admin\Chiffres::class);
        foreach (['3m', '6m', '2026', '2025', '2022', '2026-11'] as $c) {
            $page->call('choisir', $c)->assertOk()->assertSet('periode', $c);
        }
        $page->call('completer')->set('saisie.2022.apprenants', '3000')->call('enregistrer')->assertHasErrors('saisie')
            ->set('saisie.2022.apprenants', '300')->set('saisie.2023.projets', '500')->set('saisie.2025.projets', '')->call('enregistrer')->assertHasNoErrors()->assertSet('saisie', null);
        $a = StatsGlobales::annees();
        $this->assertSame(2042, array_sum(array_column($a, 'apprenants')));
        $this->assertSame([300, 1740, 500, 88, null], [$a[2022]['apprenants'], $a[2023]['apprenants'], $a[2023]['projets'], $a[2025]['projets'], $a[2024]['projets']]);
        $e = StatsGlobales::ecole();
        $this->assertSame([2042, 18, 1630], [$e['apprenants'], $e['pays'], $e['projets']]);
        // Le bilan fourni par l'école, année par année.
        $page->call('completer');
        foreach ([2022 => [450, 95], 2023 => [650, 160], 2024 => [842, 215], 2025 => [98, 12]] as $an => [$ap, $ce]) {
            $page->set("saisie.$an.apprenants", (string) $ap)->set("saisie.$an.projets", '')->set("saisie.$an.certificats", (string) $ce);
        }
        $page->call('enregistrer')->assertHasNoErrors()->call('choisir', 'tout')->assertSee('Non suivi')->assertSee('482')->assertSee('sans fiche dans le registre');
        $this->assertSame([482, 482, 215], [StatsGlobales::ecole()['certificats'], StatsGlobales::periode('tout')['certificats'], StatsGlobales::periode('2024')['certificats']]);
        Livewire::actingAs($this->makeStaff('formateur', 'DG'))->test(\App\Livewire\Admin\Chiffres::class)->assertForbidden();
    }

    public function test_supprimer_un_compte_efface_tout_apres_saisie_du_matricule(): void
    {
        Storage::fake('local');
        Notification::fake();
        $this->seedBase();
        $admin = $this->makeStaff('Super Administrateur');
        $s = $this->makeStudent(['CM']);
        $autre = $this->makeStudent(['CM']);
        $p = app(PaymentService::class)->record($s->fresh(), 40000, 'Wave');
        app(PaymentService::class)->record($autre->fresh(), 10000, 'Wave');
        $c = Candidature::create(['reference' => 'PRE-2026-0900', 'first_name' => 'A', 'last_name' => 'B', 'email' => $s->user->email, 'phone' => '07', 'formations' => ['CM'], 'answers' => [], 'stage' => 'activee', 'student_id' => $s->id]);
        $c->forceFill(['first_payment_id' => $p->id])->save();
        Storage::disk('local')->put('candidatures/x/photo.png', 'x');
        Storage::disk('local')->put('ailleurs/autre.png', 'x');
        $c->files()->create(['label' => 'Photo', 'path' => 'candidatures/x/photo.png', 'original_name' => 'p.png', 'size' => 1]);
        $d = Conversation::create(['subject' => 'Question', 'created_by' => $admin->id]);
        $d->participants()->attach([$admin->id, $s->user_id]);
        $d->messages()->create(['user_id' => $s->user_id, 'body' => 'Bonjour']);
        Contact::create(['email' => mb_strtolower($s->user->email), 'origines' => ['programme']]);

        $page = Livewire::actingAs($admin)->test(EtudiantFiche::class, ['student' => $s])->set('onglet', 'compte')->assertSee('Supprimer le compte')
            ->call('ouvrirSuppression')->assertSee('irréversible')->assertSee(fcfa(40000))->set('confirmation', 'FAUX')->call('supprimerCompte')->assertHasErrors('confirmation');
        $this->assertNotNull($s->fresh());
        $page->set('confirmation', mb_strtolower($s->matricule))->call('supprimerCompte')->assertHasNoErrors()->assertRedirect(route('admin.etudiants'));

        $this->assertNull(Student::find($s->id));
        $this->assertNull(User::find($s->user_id));
        $this->assertNull($c->fresh());
        $this->assertNull($d->fresh());
        $this->assertSame([10000], Payment::pluck('amount')->all(), 'Les versements des autres restent.');
        $this->assertSame(0, Contact::count());
        Storage::disk('local')->assertMissing('candidatures/x/photo.png');
        Storage::disk('local')->assertExists('ailleurs/autre.png');
        $this->assertNotNull($autre->fresh());
        $this->assertDatabaseHas('audit_logs', ['action' => 'Compte étudiant supprimé définitivement']);
    }

    public function test_diffusion_whatsapp_assistee(): void
    {
        Notification::fake();
        $this->seedBase();
        $admin = $this->makeStaff('Super Administrateur');
        foreach ([['a', 'AWA KONÉ', '0701020304'], ['b', 'Moussa Traoré', '+223 70 11 22 33'], ['c', 'Sans Numéro', '12'], ['d', 'Même Numéro', '+2250701020304'], ['e', 'Zoé Yao', '0505050505']] as [$m, $n, $t]) {
            Contact::create(['email' => "$m@example.test", 'name' => $n, 'phone' => $t, 'origines' => ['ancien_etudiant']]);
        }
        $page = Livewire::actingAs($admin)->test(Contacts::class)->set('groupe', 'anciens')->call('redigerWhatsapp')->assertSee('Diffusion WhatsApp')->assertSee('3 personnes')->assertSee('1 sans numéro complet')->assertSee('Préparer 3 messages')
            ->set('c.message', 'Bonjour {nom}, rentrée ouverte')->call('envoyer')->assertHasNoErrors()->assertSee('Bonjour Awa Koné, rentrée ouverte')->assertSee('wa.me/2250701020304', false)->assertSee('Personne 1 sur 3');
        $x = Campagne::first();
        $this->artisan('evc:campagnes');   // l'envoi automatique d'e-mails ignore les diffusions WhatsApp
        $this->assertSame(3, $x->bilan()['attente']);
        Notification::assertNothingSent();
        [$a, $b, $z] = $x->envois()->orderBy('id')->get()->all();
        $page->call('waEnvoye', $a->id)->assertSee('wa.me/22370112233', false)->call('waAnnuler', $a->id)->call('waEnvoye', $a->id);
        $this->assertSame([$admin->id, 'envoye'], [$a->fresh()->sent_by, $a->fresh()->etat]);
        $this->travel(2)->seconds();
        $page->call('waPlusTard', $b->id)->assertSee('Zoé Yao')->call('waStop', $z->id);
        $this->assertTrue(Publics::refuse('e@example.test'));
        $page->call('carnet')->assertFileDownloaded('contacts-whatsapp-evc.vcf');
        $page->call('waSansWhatsapp', $b->id)->assertSee('Diffusion terminée');
        $this->assertSame(['total' => 3, 'envoye' => 1, 'attente' => 0, 'echec' => 1, 'exclu' => 1], $x->bilan());
        $page->set('diffusion', null)->assertSee('Voir')->assertDontSee('Diffusion terminée');
        $page->call('redigerWhatsapp')->call('envoyer');
        $this->assertSame(['Awa Koné', 'Moussa Traoré'], Campagne::latest('id')->first()->envois()->orderBy('id')->get()->map(fn ($e) => Campagne::first()->texte($e->name))->map(fn ($t) => str_replace(['Bonjour ', ', rentrée ouverte'], '', $t))->all());
        Storage::fake('local');
        Storage::disk('local')->put('candidatures/z/photo.png', 'x');
        Candidature::create(['reference' => 'PRE-2026-0901', 'first_name' => 'Awa', 'last_name' => 'Koné', 'email' => 'a@example.test', 'phone' => '07', 'formations' => ['CM'], 'answers' => [], 'stage' => 'recue'])->files()->create(['label' => 'Photo', 'path' => 'candidatures/z/photo.png', 'original_name' => 'p.png', 'size' => 1]);
        $this->assertSame(['a@example.test'], array_keys(Publics::photos(['a@example.test', 'b@example.test'])));
        $page->call('$refresh')->assertSee(Publics::photos(['a@example.test'])['a@example.test'], false);
    }
}
