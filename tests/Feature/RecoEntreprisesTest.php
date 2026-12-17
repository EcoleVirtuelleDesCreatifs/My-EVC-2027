<?php

namespace Tests\Feature;

use App\Livewire\Entreprise\Responsable;
use App\Livewire\Etudiant\Reco as RecoEtudiant;
use App\Livewire\Gestion\Reco as RecoSuivi;
use App\Livewire\Gestion\RecoEntreprises;
use App\Livewire\Gestion\RecoFiche;
use App\Models\Formation;
use App\Models\RecoCompany;
use App\Models\RecoProject;
use App\Models\Student;
use App\Models\User;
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

    /** Espace du responsable, ouvert sans compte. */
    private function responsable(RecoCompany $co)
    {
        auth()->logout();

        return Livewire::test(Responsable::class, ['token' => $co->fresh()->access_token]);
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
        Livewire::actingAs($a->user)->test(RecoEtudiant::class)->assertSee('Saveurs d\'Abidjan')->assertSee('Mme Koffi')->assertSee('Pointer ma journée')->assertDontSee($co->fresh()->access_token);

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

        // Le responsable donne une tâche, sans compte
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
        $this->responsable($co)->call('confirmerTache', $t->id)->call('confirmerJour', $a->id, 'retard');
        $p = $p->fresh();
        $this->assertSame([1, 1, 'retard'], [$p->tasksDone(), $p->daysPresent(), $a->fresh()->status]);

        // Une tâche terminée ne valide pas le RECO : il faut le rapport, l'avis, puis l'évaluation
        $cm = Formation::where('code', 'CM')->first();
        $this->assertFalse($s->fresh()->certificationChecks($cm)['RECO 60 évalué']);
        $this->responsable($co)->call('donnerAvis')->assertStatus(422);
        Livewire::actingAs($s->user)->test(RecoEtudiant::class)->set('rapport', UploadedFile::fake()->create('rapport.pdf', 40, 'application/pdf'))->call('rendreRapport')->assertHasNoErrors();

        Livewire::actingAs($this->admin)->test(RecoFiche::class, ['project' => $p->fresh()])->set('evaluation', 'Très bon travail suivi.')->call('evaluer')->assertHasErrors('evaluation');
        $this->assertSame('rendu', $p->fresh()->status);
        $this->responsable($co)->set('appreciation', 'Excellent')->set('avis', 'Étudiant sérieux et ponctuel.')->call('donnerAvis')->assertHasNoErrors();
        $this->responsable($co)->set('appreciation', 'Acquis')->set('avis', 'Je change mon avis final.')->call('donnerAvis')->assertStatus(422);
        Livewire::actingAs($this->admin)->test(RecoFiche::class, ['project' => $p->fresh()])->assertSet('appreciation', 'Excellent')->assertSee('Étudiant sérieux')
            ->set('evaluation', 'Très bon travail suivi.')->call('evaluer')->assertHasNoErrors();
        $this->assertTrue($s->fresh()->certificationChecks($cm)['RECO 60 évalué']);
        $this->assertNull($co->fresh()->current);           // l'entreprise redevient disponible
        $this->responsable($co)->assertSee('Aucun étudiant ne travaille');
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
        auth()->logout();
        $this->get(route('reco.responsable.fichier', [RecoCompany::where('name', 'A')->first()->access_token, 'tache', $tb->id]))->assertNotFound();
        $this->get(route('reco.responsable.fichier', [RecoCompany::where('name', 'B')->first()->access_token, 'tache', $tb->id]))->assertOk();
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        Livewire::actingAs($a->user)->test(RecoEtudiant::class)->call('commencer', $tb->id);
    }

    public function test_lien_du_responsable_secret_et_revocable(): void
    {
        $co = $this->entreprise();
        $this->attribuer($co, $this->makeStudent(['CM']));
        $url = $co->fresh()->lien();
        $token = $co->fresh()->access_token;
        $this->assertNotSame($token, $co->fresh()->getRawOriginal('access_token'));   // chiffré en base
        auth()->logout();
        $this->get($url)->assertOk()->assertSee('noindex', false)->assertSee('no-referrer', false);
        $this->assertDatabaseCount('site_visits', 0);
        $this->get(route('reco.responsable', str_repeat('a', 48)))->assertNotFound();

        $ouvert = Livewire::test(Responsable::class, ['token' => $token]);
        $co->fresh()->couperLien();
        $ouvert->call('nouvelleTache')->assertStatus(404);   // page déjà ouverte : l'accès cesse aussitôt
        $this->get($url)->assertNotFound();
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
        $this->actingAs($s->user);
        $ouverte->call('pointer')->assertStatus(422);   // page restée ouverte : plus aucune action possible
        $this->assertSame(0, $p->attendances()->count());
        $this->assertRecoFerme($s);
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
}
