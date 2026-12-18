<?php

namespace Tests\Feature;

use App\Livewire\Entreprise\Accueil;
use App\Livewire\Entreprise\Evaluation;
use App\Livewire\Entreprise\Fiche;
use App\Livewire\Entreprise\Invitation;
use App\Livewire\Etudiant\Reco as RecoEtudiant;
use App\Livewire\Gestion\Reco as RecoSuivi;
use App\Livewire\Gestion\RecoEntreprises;
use App\Livewire\Gestion\RecoFiche;
use App\Models\Formation;
use App\Models\RecoCompany;
use App\Models\RecoProject;
use App\Models\Student;
use App\Models\User;
use App\Notifications\InvitationEntreprise;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class RecoEntreprisesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        Storage::fake('local');
        $this->admin = $this->makeStaff('Super Administrateur');
    }

    private function entreprise(string $name = 'Saveurs d\'Abidjan'): RecoCompany
    {
        $co = RecoCompany::create(['name' => $name, 'manager_name' => 'Mme Koffi', 'manager_phone' => '07 00 00 00 01', 'need' => 'Se faire connaître.']);
        $co->pages()->create(['platform' => 'Instagram', 'name' => '@page', 'followers_start' => 100]);

        return $co;
    }

    private function attribuer(RecoCompany $co, Student $s, string $code = 'CM', ?string $debut = null)
    {
        return Livewire::actingAs($this->admin)->test(RecoEntreprises::class)->call('choisirEtudiant', $co->id)
            ->set('attribution', ['cible' => $s->id.'-'.Formation::where('code', $code)->value('id'), 'debut' => $debut ?? now()->toDateString()])->call('attribuer');
    }

    /** Compte du responsable, créé par l'invitation au premier appel. */
    private function compte(RecoCompany $co): User
    {
        if (! $co->fresh()->user_id) {
            $co->fresh()->renouvelerLien();
            auth()->logout();
            Livewire::test(Invitation::class, ['token' => $co->fresh()->access_token])->set('email', 'resp'.$co->id.'@example.test')
                ->set('password', 'motdepasse1')->set('password_confirmation', 'motdepasse1')->set('accord', true)->call('accepter')->assertHasNoErrors()->assertRedirect(route('entreprise.fiche'));
        }

        return $co->fresh()->user;
    }

    private function responsable(RecoCompany $co, string $page = Accueil::class)
    {
        return Livewire::actingAs($this->compte($co))->test($page);
    }

    private function noter($lw, int $note, string $avis)
    {
        foreach (array_keys(\App\Models\RecoReview::CRITERES) as $k) {
            $lw->set('notes.'.$k, $note);
        }

        return $lw->set('commentaire', $avis)->call('enregistrer');
    }

    /** Ni dans le menu, ni par l'adresse directe. */
    private function assertRecoFerme(Student $s): void
    {
        $this->actingAs($s->user)->get(route('etudiant.reco'))->assertRedirect(route('etudiant.accueil'))->assertSessionHas('toast');
        $this->actingAs($s->user)->get(route('etudiant.accueil'))->assertOk()->assertDontSee(route('etudiant.reco'));
    }

    public function test_admin_enregistre_modifie_et_supprime_une_entreprise(): void
    {
        $lw = Livewire::actingAs($this->admin)->test(RecoEntreprises::class)->call('nouvelle')
            ->set('c.name', 'Café Ivoire')->set('c.manager_name', 'M. Bamba')->set('c.manager_phone', 'abc')->call('enregistrer')->assertHasErrors('c.manager_phone')
            ->set('c.manager_phone', '+225 07 00 00 00 02')
            ->set('pages', [['id' => null, 'platform' => 'LinkedIn', 'name' => 'Café Ivoire', 'url' => 'javascript:alert(1)', 'followers_start' => '']])->call('enregistrer')->assertHasErrors('pages.0.url')
            ->set('pages.0.url', 'https://linkedin.com/company/cafe')->call('ajouterPage')->call('enregistrer')->assertHasNoErrors();
        $co = RecoCompany::with('pages')->firstOrFail();
        $this->assertCount(1, $co->pages);   // la ligne vide est ignorée
        $this->assertNull($co->pages[0]->followers_start);
        $this->assertStringStartsWith('https://wa.me/2250700000002', $co->whatsapp());

        $autre = $this->entreprise('Autre');
        $lw->call('editer', $co->id)->set('pages.0.name', 'Café Ivoire CI')->call('enregistrer')->assertHasNoErrors();
        $this->assertSame('Café Ivoire CI', $co->pages()->value('name'));
        $lw->call('editer', $co->id)->set('pages.0.id', $autre->pages[0]->id);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $lw->call('enregistrer');
    }

    public function test_suppression_reservee_aux_entreprises_sans_historique(): void
    {
        $co = $this->entreprise();
        $libre = $this->entreprise('Libre');
        $this->attribuer($co, $this->makeStudent(['CM']))->assertHasNoErrors()->call('supprimer', $co->id)->call('supprimer', $libre->id);
        $this->assertSame([$co->id], RecoCompany::pluck('id')->all());
    }

    public function test_seule_l_administration_gere_les_entreprises(): void
    {
        $this->get(route('admin.reco.entreprises'))->assertRedirect(route('login'));
        $this->actingAs($this->makeStudent(['CM'])->user)->get(route('admin.reco.entreprises'))->assertStatus(403);
        Livewire::actingAs($this->makeStaff('formateur', 'CM'))->test(RecoEntreprises::class)->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.reco.entreprises'))->assertOk()->assertSee('Ajouter une entreprise');
        $this->actingAs($this->makeStaff('formateur', 'CM'))->get(route('formateur.reco'))->assertOk()->assertDontSee(route('admin.reco.entreprises'));
    }

    public function test_attribution_previent_l_etudiant_et_reste_unique(): void
    {
        $co = $this->entreprise();
        [$a, $b] = [$this->makeStudent(['CM']), $this->makeStudent(['CM'])];
        $this->assertRecoFerme($a);

        $this->attribuer($co, $a)->assertHasNoErrors();
        $this->assertSame(1, $a->user->notifications()->count());
        Livewire::actingAs($a->user)->test(RecoEtudiant::class)->assertSee('Saveurs d\'Abidjan')->assertSee('Mme Koffi')->assertSee('Pointer ma journée');

        $this->attribuer($co, $b)->assertHasErrors('attribution.cible');                              // entreprise occupée
        $this->attribuer($this->entreprise('Deuxième'), $a)->assertHasErrors('attribution.cible');     // étudiant déjà placé
        $this->attribuer($this->entreprise('Troisième'), $this->makeStudent(['DG']), 'DG')->assertHasErrors('attribution.cible');
        $this->assertSame(1, RecoProject::count());
    }

    public function test_un_reco_deja_lance_garde_sa_date_et_son_journal(): void
    {
        $s = $this->makeStudent(['CM']);
        $p = RecoProject::create(['student_id' => $s->id, 'formation_id' => Formation::where('code', 'CM')->value('id'), 'name' => 'Ancien', 'description' => 'x', 'steps' => [], 'started_on' => now()->subDays(6)]);
        $p->entries()->create(['entry_date' => now(), 'action' => 'Audit']);
        $this->assertRecoFerme($s);   // lancé autrefois, mais aucune entreprise attribuée
        $this->attribuer($this->entreprise(), $s)->assertHasNoErrors();
        $this->assertSame(1, RecoProject::count());
        $this->assertSame([7, 1], [$p->fresh()->day(), $p->entries()->count()]);
        $this->assertNotNull($p->fresh()->reco_company_id);
        $this->actingAs($s->user)->get(route('etudiant.reco'))->assertOk();
        $this->actingAs($s->user)->get(route('myevc.profil'))->assertSee(route('etudiant.reco'));
    }

    public function test_parcours_complet_tache_pointage_avis_et_evaluation(): void
    {
        $s = $this->makeStudent(['CM']);
        $co = $this->entreprise();
        $this->attribuer($co, $s)->assertHasNoErrors();
        $p = RecoProject::firstOrFail();

        // Le responsable donne une tâche
        $this->responsable($co)->assertSee('Aucune tâche pour le moment')->call('nouvelleTache')->set('t.title', 'Audit Instagram')->set('t.reco_page_id', (string) $co->pages[0]->id)
            ->set('t.due_on', now()->addDays(2)->toDateString())->call('enregistrerTache')->assertHasNoErrors();
        $t = $p->tasks()->firstOrFail();

        // L'étudiant pointe (une seule fois par jour) et rend son travail
        $lw = Livewire::actingAs($s->user)->test(RecoEtudiant::class)->assertSee('Audit Instagram')->call('pointer')->call('pointer');
        $this->assertSame(1, $p->attendances()->count());
        $this->assertSame(0, $p->fresh()->daysPresent());   // pas compté avant confirmation
        $lw->call('commencer', $t->id)->call('ouvrirTache', $t->id)->set('t.note', 'Bio optimisée')->set('preuve', UploadedFile::fake()->create('audit.pdf', 40, 'application/pdf'))->call('rendreTache')->assertHasNoErrors();
        $this->assertSame('a_confirmer', $t->fresh()->status);
        $lw->set('abonnes.'.$co->pages[0]->id, 160)->call('enregistrerAbonnes', $co->pages[0]->id)->assertHasNoErrors();
        $this->assertSame(60, $co->pages()->first()->gain());

        // Renvoi avec remarque, nouvelle remise, confirmation
        $this->responsable($co)->assertSee('Bio optimisée')->call('demanderReprise', $t->id)->set('remarque', 'Ajoutez le lien.')->call('renvoyer')->assertHasNoErrors();
        Livewire::actingAs($s->user)->test(RecoEtudiant::class)->assertSee('Ajoutez le lien.')->call('ouvrirTache', $t->id)->set('t.note', 'Lien ajouté')->call('rendreTache')->assertHasNoErrors();
        $this->assertNotNull($t->fresh()->file_path);       // la première preuve est conservée
        $a = $p->attendances()->first();
        $this->noter($this->responsable($co, Evaluation::class), 3, 'Bon début, à confirmer.')->assertHasNoErrors();
        $this->responsable($co)->call('ouvrirConfirmation', $t->id)->set('note', 9)->call('confirmerTache')->assertHasErrors('note')->set('note', 4)->call('confirmerTache')->assertHasNoErrors()->call('confirmerJour', $a->id, 'retard');
        $this->assertSame(4, $t->fresh()->rating);
        $this->assertNull($p->fresh()->manager_confirmed_at);   // un bilan de mi-parcours ne vaut pas avis final
        Livewire::actingAs($s->user)->test(RecoEtudiant::class)->assertSee('Bilan de mi-parcours')->assertSee('12 / 20');
        $p = $p->fresh();
        $this->assertSame([1, 1, 'retard'], [$p->tasksDone(), $p->daysPresent(), $a->fresh()->status]);

        // Une tâche terminée ne valide pas le RECO : il faut le rapport, l'avis, puis l'évaluation
        $cm = Formation::where('code', 'CM')->first();
        $this->assertFalse($s->fresh()->certificationChecks($cm)['RECO 60 évalué']);
        Livewire::actingAs($s->user)->test(RecoEtudiant::class)->set('rapport', UploadedFile::fake()->create('rapport.pdf', 40, 'application/pdf'))->call('rendreRapport')->assertHasNoErrors();

        Livewire::actingAs($this->admin)->test(RecoFiche::class, ['project' => $p->fresh()])->set('evaluation', 'Très bon travail suivi.')->call('evaluer')->assertHasErrors('evaluation');
        $this->assertSame('rendu', $p->fresh()->status);
        $this->responsable($co, Evaluation::class)->set('commentaire', 'Sans les notes, refusé.')->call('enregistrer')->assertHasErrors('notes.qualite');
        $this->noter($this->responsable($co, Evaluation::class), 5, 'Étudiant sérieux et ponctuel.')->assertHasNoErrors();
        $this->noter($this->responsable($co, Evaluation::class), 1, 'Je change mon avis final.')->assertStatus(422);
        $this->assertSame('Excellent', $p->fresh()->manager_appreciation);
        Livewire::actingAs($this->admin)->test(RecoFiche::class, ['project' => $p->fresh()])->assertSet('appreciation', 'Excellent')->assertSee('Étudiant sérieux')
            ->set('evaluation', 'Très bon travail suivi.')->call('evaluer')->assertHasNoErrors();
        $this->assertTrue($s->fresh()->certificationChecks($cm)['RECO 60 évalué']);
        $this->assertNull($co->fresh()->current);           // l'entreprise redevient disponible
        $this->responsable($co)->assertSee('Votre étudiant arrive bientôt');
    }

    public function test_evaluation_possible_si_le_responsable_ne_repond_pas(): void
    {
        $this->attribuer($this->entreprise(), $this->makeStudent(['CM']));
        $p = RecoProject::firstOrFail();
        $p->update(['status' => 'rendu', 'submitted_at' => now()]);
        Livewire::actingAs($this->admin)->test(RecoFiche::class, ['project' => $p])->set('sansAvis', true)->set('evaluation', 'Évalué par l\'équipe.')->call('evaluer')->assertHasNoErrors();
        $this->assertSame('evalue', $p->fresh()->status);
    }

    public function test_l_etudiant_ne_peut_ni_se_valider_ni_agir_sur_les_taches_d_un_autre(): void
    {
        [$a, $b] = [$this->makeStudent(['CM']), $this->makeStudent(['CM'])];
        $this->attribuer($this->entreprise('A'), $a);
        $this->attribuer($this->entreprise('B'), $b);
        $tb = $b->recoProjects()->first()->tasks()->create(['title' => 'Tâche B', 'file_path' => 'reco/b.pdf', 'file_name' => 'b.pdf']);
        Storage::disk('local')->put('reco/b.pdf', 'x');
        $this->actingAs($b->user)->get(route('fichier.reco.tache', $tb))->assertOk();
        $this->actingAs($a->user)->get(route('fichier.reco.tache', $tb))->assertForbidden();
        // Le responsable de A ne peut pas ouvrir les fichiers de B
        $doc = RecoCompany::where('name', 'B')->first()->documents()->create(['title' => 'Charte', 'file_path' => 'reco/b.pdf', 'file_name' => 'b.pdf']);
        [$ra, $rb] = [$this->compte(RecoCompany::where('name', 'A')->first()), $this->compte(RecoCompany::where('name', 'B')->first())];
        foreach ([route('fichier.reco.tache', $tb), route('fichier.reco.document', $doc)] as $url) {
            $this->actingAs($ra)->get($url)->assertForbidden();
            $this->actingAs($a->user)->get($url)->assertForbidden();
            $this->actingAs($rb)->get($url)->assertOk();
            $this->actingAs($b->user)->get($url)->assertOk();
        }
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        Livewire::actingAs($a->user)->test(RecoEtudiant::class)->call('commencer', $tb->id);
    }

    public function test_invitation_envoyee_acceptee_une_seule_fois(): void
    {
        Notification::fake();
        $co = $this->entreprise();
        $lw = Livewire::actingAs($this->admin)->test(RecoEntreprises::class)->assertSee('Pas encore invité')->call('inviter', $co->id)->assertSee('Envoyer l\'invitation', false);
        Notification::assertNothingSent();   // pas d'e-mail connu : WhatsApp seulement
        $co->update(['manager_email' => 'mme@example.test']);
        $lw->call('inviter', $co->id);
        Notification::assertSentOnDemand(InvitationEntreprise::class, fn ($n) => str_contains((string) $n->toMail($n)->render(), $co->fresh()->lien()));

        $co->refresh();
        $token = $co->access_token;
        $this->assertNotSame($token, $co->getRawOriginal('access_token'));   // chiffré en base
        auth()->logout();
        $this->get($co->lien())->assertOk()->assertSee('est sélectionnée pour le RECO 60')->assertSee('noindex', false)->assertSee('no-referrer', false);
        $this->assertDatabaseCount('site_visits', 0);

        $remplir = fn ($email) => Livewire::test(Invitation::class, ['token' => $token])->set('email', $email)->set('password', 'motdepasse1')->set('password_confirmation', 'motdepasse1');
        $remplir('mme@example.test')->call('accepter')->assertHasErrors('accord');
        $remplir($this->admin->email)->set('accord', true)->call('accepter')->assertHasErrors('email');
        $remplir('mme@example.test')->set('accord', true)->call('accepter')->assertHasNoErrors();
        $this->assertSame('entreprise', $co->fresh()->user->space());
        $this->post(route('logout'));
        $this->post(route('login.attempt'), ['login' => 'mme@example.test', 'password' => 'motdepasse1'])->assertRedirect(route('entreprise.accueil'));
        $this->get(route('reco.invitation', $token))->assertNotFound();   // ne sert qu'une fois
        $this->get(route('reco.invitation', str_repeat('a', 48)))->assertNotFound();
    }

    public function test_invitation_refusee_ou_expiree(): void
    {
        $co = $this->entreprise();
        $co->renouvelerLien();
        Livewire::test(Invitation::class, ['token' => $co->access_token])->set('motif', 'Pas le temps')->call('refuser')->assertSee('Merci pour votre réponse')->call('accepter')->assertStatus(422);
        $this->assertSame('Pas le temps', $co->fresh()->declined_reason);
        $co->refresh()->renouvelerLien();
        $this->travel(31)->days();
        $this->get($co->fresh()->lien())->assertOk()->assertSee('Cette invitation a expiré');
    }

    public function test_le_compte_entreprise_est_cloisonne(): void
    {
        $co = $this->entreprise();
        $s = $this->makeStudent(['CM']);
        $this->attribuer($co, $s);
        $u = $this->compte($co);
        $noms = collect(app('router')->getRoutes()->getRoutesByName())->filter(fn ($r) => in_array('GET', $r->methods()) && in_array('active', $r->gatherMiddleware()) && ! $r->parameterNames())->keys();
        $ouvertes = ['myevc', 'myevc.notifications', 'myevc.profil', 'entreprise.accueil', 'entreprise.evaluation', 'entreprise.fiche'];
        $this->assertGreaterThan(40, $noms->count());
        foreach ($noms as $nom) {
            $r = $this->actingAs($u)->get(route($nom));
            in_array($nom, $ouvertes, true) ? $this->assertLessThan(400, $r->status(), $nom) : $this->assertSame(403, $r->status(), $nom);
        }
        $this->actingAs($u)->get(route('admin.etudiant', $s))->assertForbidden();
        $this->actingAs($u)->get(route('pdf.attestation', $s))->assertForbidden();
        // Absent de l'équipe, dans la messagerie comme dans les utilisateurs
        $msg = app(\App\Services\MessagingService::class);
        $this->assertFalse($msg->recipients($s->user)->contains('id', $u->id));
        $this->assertFalse($msg->recipients($this->admin)->contains('id', $u->id));
        Livewire::actingAs($this->admin)->test(\App\Livewire\Admin\Utilisateurs::class)->assertDontSee($u->email);
        // Et les autres espaces ne peuvent pas entrer chez lui
        foreach ([$s->user, $this->admin] as $autre) {
            $this->actingAs($autre)->get(route('entreprise.accueil'))->assertForbidden();
        }
        // Accès coupé : même une page déjà ouverte ne répond plus
        $ouvert = Livewire::actingAs($u)->test(Accueil::class);
        Livewire::actingAs($this->admin)->test(RecoEntreprises::class)->call('basculerAcces', $co->id)->assertSee('Accès coupé');
        $this->actingAs($u->fresh());
        $ouvert->call('nouvelleTache')->assertForbidden();
    }

    public function test_le_responsable_remplit_sa_fiche_et_l_etudiant_la_voit(): void
    {
        Storage::fake('public');
        $co = $this->entreprise();
        $autre = $this->entreprise('Autre');
        $s = $this->makeStudent(['CM']);
        $this->attribuer($co, $s);
        $avant = $co->completude();
        $this->responsable($co, Fiche::class)->set('c.description', 'Traiteur depuis 2015')->set('c.tone', 'Chaleureux')->set('c.website', 'javascript:1')->call('enregistrer')->assertHasErrors('c.website')
            ->set('c.website', 'https://example.test')->set('logo', UploadedFile::fake()->image('logo.png', 200, 200))->set('c.notes', 'piratage')->set('c.user_id', '1')->call('enregistrer')->assertHasNoErrors()
            ->set('docTitre', 'Charte')->set('doc', UploadedFile::fake()->create('charte.pdf', 30, 'application/pdf'))->call('ajouterDocument')->assertHasNoErrors();
        $co->refresh();
        $this->assertGreaterThan($avant, $co->completude());
        $this->assertNull($co->notes);                         // champ interne non modifiable
        $this->assertSame($this->compte($co)->id, $co->user_id);
        Storage::disk('public')->assertExists($co->logo_path);
        Livewire::actingAs($s->user)->test(RecoEtudiant::class)->assertSee('Traiteur depuis 2015')->assertSee('Charte')->assertSee('Chaleureux');
        $this->responsable($co, Fiche::class)->call('retirerDocument', $co->documents()->first()->id);
        $this->assertSame(0, $co->documents()->count());
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->responsable($co, Fiche::class)->set('pages.0.id', $autre->pages()->value('id'))->call('enregistrer');
    }

    public function test_fin_d_attribution_garde_l_historique_et_permet_une_nouvelle_entreprise(): void
    {
        $s = $this->makeStudent(['CM']);
        $co = $this->entreprise();
        $this->attribuer($co, $s);
        $p = RecoProject::firstOrFail();
        $ouverte = Livewire::actingAs($s->user)->test(RecoEtudiant::class);
        Livewire::actingAs($this->admin)->test(RecoEntreprises::class)->call('demanderFin', $p->id)->call('mettreFin')->assertHasErrors('motif')->set('motif', 'Entreprise fermée')->call('mettreFin')->assertHasNoErrors();
        $this->assertSame('interrompu', $p->fresh()->status);
        $this->assertRecoFerme($s);
        $this->actingAs($s->user);
        $ouverte->call('pointer')->assertStatus(422);   // page restée ouverte : plus aucune action possible
        $this->assertSame(0, $p->attendances()->count());
        $this->attribuer($this->entreprise('Nouvelle'), $s)->assertHasNoErrors();
        $this->attribuer($co, $this->makeStudent(['CM']))->assertHasNoErrors();
        $this->assertSame(3, RecoProject::count());
    }

    public function test_suivi_alertes_filtres_et_relance(): void
    {
        $s = $this->makeStudent(['CM']);
        $this->attribuer($this->entreprise(), $s, 'CM', now()->subDays(12)->toDateString());
        $p = RecoProject::firstOrFail();
        $p->tasks()->create(['title' => 'Tâche tardive', 'due_on' => now()->subDay()]);
        $p->tasks()->create(['title' => 'Tâche du jour', 'due_on' => now()]);
        $p->attendances()->create(['day' => now()->toDateString(), 'status' => 'absent', 'confirmed_at' => now()]);
        $lw = Livewire::actingAs($this->admin)->test(RecoSuivi::class)->assertSee('1 tâche en retard')->assertSee('Aucune activité depuis 7 jours');
        $lw->call('voir', 'taches')->set('tache', 'retard')->assertSee('Tâche tardive')->assertDontSee('Tâche du jour');
        $lw->call('voir', 'pointage')->assertSee('Jours de présence confirmés')->assertSee('absent')->call('semaine', 1)->assertSet('jusquau', now()->toDateString());
        Notification::fake();
        $lw->call('relancer', $p->id);
        Notification::assertSentTo($s->user, \App\Notifications\Avis::class);
        $this->actingAs($this->admin)->get(route('admin.reco.fiche', $p))->assertOk()->assertSee('Tâche tardive')->assertSee('Mme Koffi');
        Livewire::actingAs($this->makeStaff('formateur', 'DG'))->test(RecoSuivi::class)->assertDontSee($s->user->name)->call('relancer', $p->id)->assertForbidden();
    }

    public function test_seuls_les_etudiants_en_formation_avec_un_compte_active_sont_proposes(): void
    {
        $ok = $this->makeStudent(['CM']);
        $inactif = $this->makeStudent(['CM']);
        $inactif->user->forceFill(['email_verified_at' => null])->save();
        $cloture = $this->makeStudent(['CM']);
        $cloture->enrollments()->update(['status' => 'termine']);
        $fini = $this->makeStudent(['CM'], ['access_until' => now()->subDay()]);
        $this->assertSame([$ok->id], app(\App\Services\RecoAttribution::class)->enAttente()->pluck('student.id')->all());
        foreach ([$cloture, $fini] as $s) {
            $this->attribuer($this->entreprise(), $s)->assertHasErrors('attribution.cible');
        }
    }

    public function test_l_admin_voit_toute_la_fiche_remplie_par_le_responsable(): void
    {
        $co = $this->entreprise();
        $this->attribuer($co, $s = $this->makeStudent(['CM']));
        $champs = ['sector' => 'Traiteur', 'city' => 'Cocody', 'address' => 'Rue des Jardins', 'website' => 'https://saveurs.test', 'hours' => '8 h à 18 h', 'team_size' => '2 à 5', 'description' => 'Depuis 2015',
            'products' => 'Garba royal', 'audience' => 'Jeunes actifs', 'tone' => 'Tutoiement', 'brand_colors' => 'Orange vif', 'to_avoid' => 'Politique<script>alert(1)</script>', 'need' => 'Plus de commandes', 'objectives' => 'Vingt par jour', 'manager_role' => 'Gérante'];
        $lw = $this->responsable($co, Fiche::class);
        foreach ($champs as $k => $v) {
            $lw->set('c.'.$k, $v);
        }
        $lw->call('enregistrer')->assertHasNoErrors()->set('docTitre', 'Menu 2027')->set('doc', UploadedFile::fake()->create('menu.pdf', 30, 'application/pdf'))->call('ajouterDocument')->assertHasNoErrors();

        $vue = Livewire::actingAs($this->admin)->test(RecoEntreprises::class)->assertDontSee('Garba royal')->call('voir', $co->id);
        foreach ([...array_values(array_diff_key($champs, ['to_avoid' => 1])), 'Politique', 'Menu 2027', '@page', $co->fresh()->user->email, $s->user->name] as $texte) {
            $vue->assertSee($texte);
        }
        $vue->assertDontSee('alert(1)', false)->assertSee('manque : logo')->call('editer', $co->id)->assertSet('fiche', null);
        $this->actingAs($this->admin)->get(route('fichier.reco.document', $co->documents()->first()))->assertOk();
        // Fiche vide : les rubriques manquantes restent visibles
        Livewire::actingAs($this->admin)->test(RecoEntreprises::class)->call('voir', $this->entreprise('Vide')->id)->assertSee('Non renseigné')->assertSee('Aucun document ajouté')->assertSee('Jamais');
    }

    public function test_l_admin_modifie_toute_la_fiche_logo_et_documents_compris(): void
    {
        Storage::fake('public');
        $co = $this->entreprise();
        $u = $this->compte($co);
        $lw = Livewire::actingAs($this->admin)->test(RecoEntreprises::class)->call('editer', $co->id)->assertSee($u->email);
        foreach (['address' => 'Rue A', 'hours' => '8 h', 'team_size' => '2 à 5', 'description' => 'Présentée par l\'admin', 'products' => 'Jus', 'audience' => 'Familles', 'tone' => 'Amical', 'brand_colors' => 'Vert', 'to_avoid' => 'Rien', 'notes' => 'Interne'] as $k => $v) {
            $lw->set('c.'.$k, $v);
        }
        $lw->set('c.user_id', 1)->set('c.website', 'ftp://x')->call('enregistrer')->assertHasErrors('c.website')->set('c.website', 'https://a.test')
            ->set('logo', UploadedFile::fake()->image('a.png', 50, 50))
            ->set('docTitre', 'Charte')->set('doc', UploadedFile::fake()->create('c.pdf', 20, 'application/pdf'))->call('ajouterDocument')->assertHasNoErrors()
            ->set('docTitre', 'Virus')->set('doc', UploadedFile::fake()->create('x.php', 1, 'text/x-php'))->call('ajouterDocument')->assertHasErrors('doc')->set('doc', null)
            ->call('enregistrer')->assertHasNoErrors()->assertSet('edition', null)->assertSet('fiche', $co->id)->assertSee('Présentée par l\'admin');
        $co->refresh();
        $this->assertSame([$u->id, '<p>Amical</p>', '<p>Interne</p>', 1], [$co->user_id, $co->tone, $co->notes, $co->documents()->count()]);
        $logo = $co->logo_path;
        Storage::disk('public')->assertExists($logo);
        // Le responsable retrouve ces modifications, mais pas les notes internes
        $this->responsable($co, Fiche::class)->assertSet('c.tone', '<p>Amical</p>')->assertDontSee('Interne');

        $autre = $this->entreprise('Autre')->documents()->create(['title' => 'X', 'file_path' => 'x', 'file_name' => 'x']);
        $lw = Livewire::actingAs($this->admin)->test(RecoEntreprises::class)->call('editer', $co->id)->call('retirerLogo')->call('retirerDocument', $co->documents()->first()->id);
        Storage::disk('public')->assertMissing($logo);
        $this->assertSame([null, 0], [$co->fresh()->logo_path, $co->documents()->count()]);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $lw->call('retirerDocument', $autre->id);
    }

    public function test_l_entreprise_se_presente_avec_l_editeur_et_seule_la_reco_l_affiche(): void
    {
        Storage::fake('public');
        $co = $this->entreprise();
        $co->update(['description' => "Ancien texte <3\n\nSuite"]);
        $this->attribuer($co, $s = $this->makeStudent(['CM']));
        $lw = $this->responsable($co, Fiche::class)->assertSee('Présentez votre entreprise')->assertSet('c.description', '<p>Ancien texte &lt;3</p><p>Suite</p>')
            ->set('nouvellesImages', [UploadedFile::fake()->image('atelier.jpg')]);
        $html = '<h2>Notre histoire</h2><p><strong>Depuis 2015</strong></p><p><img src="/image-temporaire/'.rawurlencode($lw->get('images')[0]->getFilename()).'" alt="Atelier"></p><script>alert(1)</script><img src="https://ailleurs.test/a.jpg"><a href="javascript:alert(1)">x</a>';
        // Deux enregistrements de suite : l'image n'est rangée qu'une fois.
        $lw->set('c.description', $html)->call('enregistrer')->assertHasNoErrors()->set('c.description', $html)->call('enregistrer')->assertHasNoErrors()->assertDispatched('texte-enregistre');
        $co->refresh();
        $this->assertCount(1, Storage::disk('public')->files('reco-presentations'));
        $this->assertSame(Storage::disk('public')->files('reco-presentations'), $co->imagesTextes());
        foreach (['<script', 'ailleurs', 'javascript:', 'image-temporaire'] as $bad) {
            $this->assertStringNotContainsString($bad, $co->description);
        }
        $this->actingAs($s->user)->get(route('etudiant.reco'))->assertOk()->assertSee('<h2>Notre histoire</h2>', false)->assertSee('/storage/reco-presentations/', false);
        $admin = Livewire::actingAs($this->admin)->test(RecoEntreprises::class)->call('voir', $co->id)->assertSee('<h2>Notre histoire</h2>', false)
            ->call('editer', $co->id)->assertSet('c.description', $co->textes()['description'])->set('c.description', '<p><br></p>')->call('enregistrer')->assertHasNoErrors();
        $this->assertNull($co->fresh()->description);
        $admin->call('editer', $co->id)->set('c.description', '<p>'.str_repeat('a', 10001).'</p>')->call('enregistrer')->assertHasErrors('c.description');
        $this->assertSame(0, \App\Models\News::where('title', 'like', '%Saveurs%')->count());
    }

    public function test_tous_les_textes_de_la_reco_utilisent_l_editeur(): void
    {
        // Aucune zone de texte simple ne doit subsister dans les écrans RECO 60.
        foreach (['entreprise/fiche', 'entreprise/accueil', 'entreprise/evaluation', 'etudiant/reco', 'gestion/reco-entreprises', 'gestion/reco-fiche'] as $vue) {
            $this->assertStringNotContainsString('<textarea', file_get_contents(resource_path('views/livewire/'.$vue.'.blade.php')), $vue);
        }
        Storage::fake('public');
        $co = $this->entreprise();
        $s = $this->makeStudent(['CM']);
        $this->attribuer($co, $s);
        $u = $this->compte($co);
        $accueil = \App\Livewire\Entreprise\Accueil::class;
        $piege = '<script>alert(1)</script><img src="/storage/reco-presentations/a.jpg">';

        // Fiche : image admise dans chaque rubrique
        $this->responsable($co, Fiche::class)->set('c.products', '<ul><li>Garba</li></ul><p><img src="/storage/reco-presentations/plat.jpg" alt="Plat"></p>')->set('c.tone', "Ligne 1\nLigne 2")->call('enregistrer')->assertHasNoErrors();
        $this->assertStringContainsString('plat.jpg', $co->fresh()->products);
        $this->assertSame('<p>Ligne 1<br />'.PHP_EOL.'Ligne 2</p>', str_replace('<br />L', '<br />'.PHP_EOL.'L', $co->fresh()->tone));

        // Tâche : consignes mises en forme, sans code ni image
        Livewire::actingAs($u)->test($accueil)->call('nouvelleTache')->set('t.title', 'Publier')->set('t.details', '<ol><li>Photo</li><li>Texte</li></ol>'.$piege)->call('enregistrerTache')->assertHasNoErrors();
        $t = $co->fresh()->current->tasks()->sole();
        $this->assertSame('<ol><li>Photo</li><li>Texte</li></ol>', $t->details);

        // Un texte vide malgré ses balises est refusé
        $etu = Livewire::actingAs($s->user)->test(\App\Livewire\Etudiant\Reco::class)->assertSee('<ol><li>Photo</li>', false)->call('ouvrirTache', $t->id)
            ->set('t.note', '<p><br></p>')->call('rendreTache')->assertHasErrors('t.note')->set('t.note', '<p><strong>Fait</strong></p>')->call('rendreTache')->assertHasNoErrors();
        $etu->call('ouvrirJournal')->set('e.action', 'Campagne')->set('e.result', '<p><em>260 clics</em></p>')->call('ajouterEntree')->assertHasNoErrors()->assertSee('<em>260 clics</em>', false);

        // La notification envoyée à l'étudiant ne contient aucune balise
        Livewire::actingAs($u)->test($accueil)->assertSee('<strong>Fait</strong>', false)->call('demanderReprise', $t->id)->set('remarque', '<p>ab</p>')->call('renvoyer')->assertHasErrors('remarque')
            ->set('remarque', '<p>Ajoutez le <strong>prix</strong></p>')->call('renvoyer')->assertHasNoErrors();
        $avis = json_encode($s->user->fresh()->notifications()->pluck('data'), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Ajoutez le prix', $avis);
        $this->assertStringNotContainsString('strong', $avis);
        $this->actingAs($this->admin)->get(route('admin.reco.fiche', $co->fresh()->current))->assertOk()->assertSee('Ajoutez le <strong>prix</strong>', false);
        $this->get(route('admin.reco'))->assertOk()->assertDontSee('&lt;strong', false);
    }

    public function test_la_page_etudiant_met_en_avant_la_bonne_action(): void
    {
        $co = $this->entreprise();
        $s = $this->makeStudent(['CM']);
        $this->attribuer($co, $s);
        $p = $co->fresh()->current;
        $page = fn () => Livewire::actingAs($s->user)->test(\App\Livewire\Etudiant\Reco::class);
        $action = fn () => $page()->viewData('action')['k'].' | '.$page()->viewData('action')['t'];

        $p->update(['started_on' => now()->addDays(3)]);
        $this->assertStringStartsWith('Bientôt | Votre RECO 60 commence le', $action());
        $p->update(['started_on' => now()->subDays(9)]);
        $this->assertSame('À faire maintenant | Pointez votre journée', $action());
        $page()->call('pointer');
        $this->assertSame('Tout est à jour | Aucune tâche pour le moment', $action());

        $suite = $p->tasks()->create(['title' => 'Calendrier', 'due_on' => now()->addDays(2)]);
        $this->assertSame('Prochaine tâche | Calendrier', $action());
        $p->tasks()->create(['title' => 'Affiche', 'due_on' => now()->subDay()]);
        $this->assertSame('En retard | Affiche', $action());
        $suite->update(['manager_comment' => '<p>Ajoutez les prix</p>', 'status' => 'en_cours']);
        $this->assertSame('À reprendre | Calendrier', $action());

        // Frise : 60 jours, avec le jour pointé en attente et les jours passés sans pointage
        $p->attendances()->create(['day' => now()->subDays(2)->toDateString(), 'status' => 'absent', 'confirmed_at' => now()]);
        $frise = $p->fresh()->frise();
        $this->assertCount(60, $frise);
        $this->assertSame(['vide', 'absent', 'vide', 'attente', 'futur'], $frise->slice(6, 5)->pluck('etat')->all());

        // Les quatre rubriques sont dans la page
        $page()->assertSeeInOrder(['vue-taches', 'vue-journal', 'vue-entreprise', 'vue-rapport'], false);

        $p->tasks()->update(['status' => 'termine']);
        $p->update(['started_on' => now()->subDays(58)]);
        $this->assertSame('Dernière étape | Rendez votre rapport final', $action());
        $p->update(['status' => 'rendu', 'submitted_at' => now()]);
        $this->assertStringStartsWith('Rapport rendu | En attente de l\'avis de', $action());
        $page()->assertDontSee('Rendre mon travail')->assertDontSee('Ajouter une activité');
        $p->update(['manager_confirmed_at' => now()]);
        $this->assertSame('Rapport rendu | En attente de la validation de l\'EVC', $action());
        $p->update(['status' => 'evalue', 'appreciation' => 'Très bien', 'evaluated_at' => now(), 'evaluated_by' => $this->admin->id]);
        $this->assertSame('RECO 60 terminée | Appréciation : Très bien', $action());

        // Ancien RECO sans entreprise : consultation possible
        $p->update(['reco_company_id' => null]);
        $page()->assertOk()->assertSee('Évaluation finale')->assertSee('Projet');
    }
}
