<?php

namespace Tests\Feature;

use App\Livewire\Admin\EtudiantNouveau;
use App\Models\Discount;
use App\Models\Formation;
use App\Models\Payment;
use App\Models\Promotion;
use App\Models\Student;
use App\Models\User;
use App\Notifications\CompteActive;
use App\Services\InvitationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class InvitationEtudiantTest extends TestCase
{
    use RefreshDatabase;

    private function inviteData(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Awa', 'last_name' => 'Koné', 'email' => 'awa.ancien@exemple.ci', 'phone' => '0700000000',
            'promotion_id' => Promotion::where('status', 'en_cours')->firstOrFail()->id, 'mode' => 'En ligne',
            'formations' => [['id' => Formation::where('code', 'DG')->firstOrFail()->id, 'prix' => Formation::where('code', 'DG')->firstOrFail()->price]],
            'ajustement' => null, 'envoyer' => true,
        ], $overrides);
    }

    public function test_invitation_cree_compte_inscriptions_et_envoie_l_activation(): void
    {
        $this->seedBase();
        Notification::fake();
        $s = app(InvitationService::class)->invite($this->inviteData(), null);

        $u = User::where('email', 'awa.ancien@exemple.ci')->firstOrFail();
        $this->assertTrue($u->hasRole('etudiant'));
        $this->assertSame('Awa Koné', $u->name);
        $this->assertSame($u->id, $s->user_id);
        $this->assertSame(1, $s->enrollments()->count());
        $this->assertSame(2, $s->schedules()->count());
        $this->assertSame(Formation::where('code', 'DG')->first()->price, $s->totalDue());
        $this->assertDatabaseHas('audit_logs', ['action' => 'Étudiant invité']);
        Notification::assertSentTo($u, CompteActive::class);
    }

    public function test_tarif_convenu_est_enregistre_comme_remise(): void
    {
        $this->seedBase();
        Notification::fake();
        $dg = Formation::where('code', 'DG')->firstOrFail();
        $s = app(InvitationService::class)->invite($this->inviteData([
            'formations' => [['id' => $dg->id, 'prix' => $dg->price - 50_000]],
        ]), null);

        $s->load('schedules');
        $this->assertSame($dg->price - 50_000, $s->totalDue());
        $d = Discount::firstOrFail();
        $this->assertSame(50_000, $d->amount);
        $this->assertSame('Tarif convenu à l’invitation', $d->label);
    }

    public function test_deja_regle_en_versement_cree_le_recu(): void
    {
        $this->seedBase();
        Notification::fake();
        $dg = Formation::where('code', 'DG')->firstOrFail();
        $s = app(InvitationService::class)->invite($this->inviteData([
            'ajustement' => ['type' => 'versement', 'montant' => $dg->deposit, 'methode' => 'Virement bancaire', 'date' => now()->subDays(10)->toDateString()],
        ]), null);

        $s->load('schedules', 'payments');
        $this->assertSame(1, $s->payments->count());
        $this->assertSame($dg->deposit, $s->payments->first()->amount);
        $this->assertSame($dg->price - $dg->deposit, $s->balance());
        $this->assertSame(0, Discount::count()); // un vrai versement, pas une remise
    }

    public function test_deja_regle_en_reduction_diminue_le_reste_due_sans_paiement(): void
    {
        $this->seedBase();
        Notification::fake();
        $dg = Formation::where('code', 'DG')->firstOrFail();
        $s = app(InvitationService::class)->invite($this->inviteData([
            'ajustement' => ['type' => 'reduction', 'montant' => 100_000, 'note' => 'Payé sur l’ancien site'],
        ]), null);

        $s->load('schedules', 'payments');
        $this->assertSame(0, $s->payments->count());
        $this->assertSame($dg->price - 100_000, $s->totalDue());
        $this->assertSame('Payé sur l’ancien site', Discount::firstOrFail()->label);
    }

    public function test_sans_envoi_aucun_mail_d_activation(): void
    {
        $this->seedBase();
        Notification::fake();
        app(InvitationService::class)->invite($this->inviteData(['envoyer' => false]), null);
        Notification::assertNotSentTo(User::where('email', 'awa.ancien@exemple.ci')->firstOrFail(), CompteActive::class);
    }

    public function test_la_page_invite_un_etudiant_en_une_passe(): void
    {
        $this->seedBase();
        Notification::fake();
        $admin = $this->makeStaff('Super Administrateur');
        $dg = Formation::where('code', 'DG')->firstOrFail();
        $promo = Promotion::where('status', 'en_cours')->firstOrFail();

        Livewire::actingAs($admin)->test(EtudiantNouveau::class)
            ->set('prenoms', 'Mariam')->set('nom', 'Touré')->set('email', 'mariam@exemple.ci')
            ->set('sessionId', $promo->id)->set('choisies', [$dg->id => true])
            ->set('ajustement', 'versement')->set('ajustMontant', 50_000)->set('ajustMethode', 'Espèces')->set('ajustDate', now()->toDateString())
            ->call('inviter')->assertHasNoErrors();

        $s = Student::whereHas('user', fn ($q) => $q->where('email', 'mariam@exemple.ci'))->firstOrFail();
        $this->assertSame($dg->price - 50_000, $s->fresh(['schedules', 'payments'])->balance());
        Notification::assertSentTo($s->user, CompteActive::class);
    }

    public function test_une_formation_decochee_dans_la_liste_ne_bloque_pas_l_invitation(): void
    {
        $this->seedBase();
        Notification::fake();
        $admin = $this->makeStaff('Super Administrateur');
        $dg = Formation::where('code', 'DG')->firstOrFail();
        $cm = Formation::where('code', 'CM')->firstOrFail();
        $promo = Promotion::where('status', 'en_cours')->firstOrFail();

        // Simule une case cochée puis décochée : choisies contient un false
        Livewire::actingAs($admin)->test(EtudiantNouveau::class)
            ->set('prenoms', 'Aya')->set('nom', 'Kra')->set('email', 'aya@exemple.ci')
            ->set('sessionId', $promo->id)->set('choisies', [$dg->id => true, $cm->id => false])
            ->call('inviter')->assertHasNoErrors();

        $s = Student::whereHas('user', fn ($q) => $q->where('email', 'aya@exemple.ci'))->firstOrFail();
        $this->assertSame(1, $s->enrollments()->count());
    }

    public function test_la_page_est_reservee_aux_etudiants_admin(): void
    {
        $this->seedBase();
        $formateur = $this->makeStaff('formateur', 'DG');
        $this->actingAs($formateur)->get(route('admin.etudiant.nouveau'))->assertForbidden();
    }

    public function test_desactiver_puis_reactiver_un_compte_depuis_la_liste(): void
    {
        $this->seedBase();
        $s = $this->makeStudent(['DG']);
        $admin = $this->makeStaff('Super Administrateur');

        Livewire::actingAs($admin)->test(\App\Livewire\Admin\Etudiants::class)->call('basculerSuspension', $s->id);
        $this->assertSame('suspendu', $s->fresh()->status);
        $this->assertSame('suspendu', $s->user->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Compte étudiant désactivé']);

        Livewire::actingAs($admin)->test(\App\Livewire\Admin\Etudiants::class)->call('basculerSuspension', $s->id);
        $this->assertSame('actif', $s->fresh()->status);
        $this->assertSame('actif', $s->user->fresh()->status);
    }

    public function test_suppression_definitive_efface_le_compte_et_ses_donnees(): void
    {
        $this->seedBase();
        $s = $this->makeStudent(['DG']);
        $admin = $this->makeStaff('Super Administrateur');
        $userId = $s->user_id;

        Livewire::actingAs($admin)->test(\App\Livewire\Admin\Etudiants::class)->call('supprimer', $s->id);
        $this->assertNull(Student::find($s->id));
        $this->assertNull(User::find($userId));
        $this->assertSame(0, \App\Models\PaymentSchedule::where('student_id', $s->id)->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'Compte étudiant supprimé définitivement']);
    }

    public function test_les_archives_regroupent_desactives_et_formations_terminees(): void
    {
        $this->seedBase();
        $actif = $this->makeStudent(['DG']);
        $suspendu = $this->makeStudent(['DG']);
        $suspendu->update(['status' => 'suspendu']);
        $certifie = $this->makeStudent(['DG']);
        $certifie->update(['status' => 'certifie']);
        $abandon = $this->makeStudent(['DG']);
        $abandon->update(['status' => 'abandon']);
        $admin = $this->makeStaff('Super Administrateur');

        // Onglet « désactivés » : seul le suspendu
        Livewire::actingAs($admin)->test(\App\Livewire\Admin\EtudiantsArchives::class)
            ->set('vue', 'suspendus')
            ->assertSee($suspendu->user->name)
            ->assertDontSee($actif->user->name)->assertDontSee($certifie->user->name)
            // Onglet « formations terminées » : certifié + abandon
            ->set('vue', 'terminees')
            ->assertSee($certifie->user->name)->assertSee($abandon->user->name)
            ->assertDontSee($actif->user->name)->assertDontSee($suspendu->user->name);

        // Réactiver depuis les archives
        Livewire::actingAs($admin)->test(\App\Livewire\Admin\EtudiantsArchives::class)
            ->call('basculerSuspension', $suspendu->id);
        $this->assertSame('actif', $suspendu->fresh()->status);
        $this->assertSame('actif', $suspendu->user->fresh()->status);
    }

    public function test_l_etudiant_invite_complete_son_dossier_depuis_son_espace(): void
    {
        $this->seedBase();
        Notification::fake();
        $s = app(InvitationService::class)->invite($this->inviteData(), null);
        $this->assertNull($s->birth_date);

        Livewire::actingAs($s->user)->test(\App\Livewire\Shared\Profil::class)
            ->set('birthDate', '1998-04-12')->set('gender', 'Femme')
            ->set('nationality', 'Ivoirienne')->set('country', "Côte d'Ivoire")
            ->set('city', 'Abidjan')->set('district', 'Cocody')
            ->set('occupation', 'Salarié(e)')->set('educationLevel', 'Licence / BAC+3')
            ->call('enregistrer')->assertHasNoErrors();

        $s->refresh();
        $this->assertSame('1998-04-12', $s->birth_date->toDateString());
        $this->assertSame('Ivoirienne', $s->nationality);
        $this->assertSame('Cocody', $s->district);
        $this->assertSame('Salarié(e)', $s->occupation);
        $this->assertSame('Licence / BAC+3', $s->education_level);
    }

    public function test_l_activation_mappe_le_dossier_de_la_preinscription_vers_l_etudiant(): void
    {
        $this->seedBase();
        Notification::fake();
        $c = \App\Models\Candidature::create(['reference' => \App\Models\Candidature::nextReference(),
            'first_name' => 'Awa', 'last_name' => 'Koné', 'email' => 'awa.pre@exemple.ci', 'phone' => '0700000000',
            'country' => "Côte d'Ivoire", 'city' => 'Abidjan', 'formations' => ['DG'], 'stage' => 'paiement',
            'first_payment' => ['amount' => 95000, 'method' => 'Wave', 'paid_on' => now()->toDateString()],
            'answers' => ['Genre' => ['Femme'], 'Date de naissance' => ['1999-07-01'], 'Nationalité' => ['Ivoirienne'],
                'Commune' => ['Yopougon'], 'Situation' => ['Étudiant(e)'], "Niveau d'études" => ['BTS / BAC+2']]]);

        $s = app(\App\Services\AdmissionService::class)->activate($c, Promotion::current());
        $this->assertSame('1999-07-01', $s->birth_date->toDateString());
        $this->assertSame('Ivoirienne', $s->nationality);
        $this->assertSame('Yopougon', $s->district);
        $this->assertSame('Étudiant(e)', $s->occupation);
        $this->assertSame('BTS / BAC+2', $s->education_level);
    }

    public function test_la_liste_distingue_comptes_actives_et_en_attente(): void
    {
        $this->seedBase();
        Notification::fake();
        $invite = app(InvitationService::class)->invite($this->inviteData(), null);
        $actif = $this->makeStudent(['DG']); // usine : email_verified_at déjà rempli
        $admin = $this->makeStaff('Super Administrateur');

        $page = Livewire::actingAs($admin)->test(\App\Livewire\Admin\Etudiants::class)
            ->assertSee('En attente d\'activation')->assertSee('Compte activé');
        $this->assertNull($invite->user->email_verified_at);
        $this->assertNotNull($actif->user->email_verified_at);

        // Onglets : étudiants en cours de formation d'un côté, comptes en attente de l'autre
        $page->set('vue', 'encours')->assertSee($actif->user->name)->assertDontSee($invite->user->name)
            ->set('vue', 'attente')->assertSee($invite->user->name)->assertDontSee($actif->user->name);

        // Une fois l'activation faite (mot de passe choisi), l'étudiant rejoint « En cours de formation »
        $invite->user->forceFill(['email_verified_at' => now()])->save();
        Livewire::actingAs($admin)->test(\App\Livewire\Admin\Etudiants::class)
            ->assertSee($invite->user->name)
            ->set('vue', 'attente')->assertDontSee($invite->user->name);
    }

    public function test_cloture_puis_reouverture_d_une_formation(): void
    {
        $this->seedBase();
        $s = $this->makeStudent(['DG']);
        $admin = $this->makeStaff('Super Administrateur');
        $id = $s->formations->first()->id;

        $fiche = Livewire::actingAs($admin)->test(\App\Livewire\Admin\EtudiantFiche::class, ['student' => $s])->call('terminerFormation', $id);
        $this->assertSame('terminee', $s->enrollments()->first()->status);
        $this->assertNotNull($s->enrollments()->first()->ended_on);
        Livewire::actingAs($admin)->test(\App\Livewire\Admin\Etudiants::class)->assertDontSee($s->user->name)
            ->set('vue', 'terminees')->assertSee($s->user->name);

        $fiche->call('rouvrirFormation', $id);
        $this->assertSame('en_cours', $s->enrollments()->first()->status);
        $this->assertNull($s->enrollments()->first()->ended_on);
    }

    public function test_relance_du_lien_d_activation_pour_un_compte_en_attente(): void
    {
        $this->seedBase();
        Notification::fake();
        $invite = app(InvitationService::class)->invite($this->inviteData(), null);
        $admin = $this->makeStaff('Super Administrateur');
        Notification::assertSentToTimes($invite->user, CompteActive::class, 1); // 1er lien à l'invitation

        // Relance : nouveau lien CompteActive envoyé + audit
        Livewire::actingAs($admin)->test(\App\Livewire\Admin\Etudiants::class)->call('relancer', $invite->id);
        Notification::assertSentToTimes($invite->user, CompteActive::class, 2);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Lien d\'activation renvoyé']);

        // Compte déjà activé : aucun nouvel envoi
        $invite->user->forceFill(['email_verified_at' => now()])->save();
        Livewire::actingAs($admin)->test(\App\Livewire\Admin\Etudiants::class)->call('relancer', $invite->id);
        Notification::assertSentToTimes($invite->user, CompteActive::class, 2);
    }

    public function test_sans_droit_finances_le_tarif_et_le_deja_regle_sont_interdits(): void
    {
        $this->seedBase();
        Notification::fake();
        // « Responsable administratif » a admin.etudiants mais pas admin.finances
        $staff = $this->makeStaff('Responsable administratif');
        $dg = Formation::where('code', 'DG')->firstOrFail();
        $promo = Promotion::where('status', 'en_cours')->firstOrFail();

        Livewire::actingAs($staff)->test(EtudiantNouveau::class)
            ->set('prenoms', 'Koffi')->set('nom', 'N\'Guessan')->set('email', 'koffi@exemple.ci')
            ->set('sessionId', $promo->id)->set('choisies', [$dg->id => true])
            ->set('prix', [$dg->id => 50_000])
            ->set('ajustement', 'versement')->set('ajustMontant', 50_000)
            ->call('inviter')->assertHasErrors(['prix.'.$dg->id, 'ajustement']);
        $this->assertNull(User::where('email', 'koffi@exemple.ci')->first());
    }

    public function test_formation_personnalisee_creee_a_l_invitation(): void
    {
        $this->seedBase();
        Notification::fake();

        $s = app(InvitationService::class)->invite($this->inviteData([
            'formations' => [['custom' => 'Bureautique avancée', 'prix' => 75_000]],
        ]), null);

        $f = Formation::where('code', 'PERSO')->firstOrFail();
        $this->assertSame('Bureautique avancée', $f->name);
        $this->assertFalse($f->active);
        $this->assertSame(75_000, $f->price);
        $this->assertSame($f->id, $s->enrollments()->firstOrFail()->formation_id);
        // Une seule échéance « Solde » du prix convenu — pas d'acompte à 0 F
        $this->assertSame(1, $s->schedules()->count());
        $this->assertSame('Solde PERSO', $s->schedules()->firstOrFail()->label);
        $this->assertSame(75_000, $s->totalDue());
    }

    public function test_formation_personnalisee_via_le_formulaire(): void
    {
        $this->seedBase();
        Notification::fake();
        $admin = $this->makeStaff('Direction Générale');
        $promo = Promotion::where('status', 'en_cours')->firstOrFail();

        Livewire::actingAs($admin)->test(EtudiantNouveau::class)
            ->set('prenoms', 'Yao')->set('nom', 'Kra')->set('email', 'yao@exemple.ci')
            ->set('sessionId', $promo->id)
            ->set('customOn', true)->set('customNom', 'Anglais des affaires')->set('customPrix', 60_000)
            ->call('inviter')->assertHasNoErrors();

        $this->assertDatabaseHas('formations', ['code' => 'PERSO', 'name' => 'Anglais des affaires', 'price' => 60_000]);
        $this->assertNotNull(User::where('email', 'yao@exemple.ci')->first());
    }

    public function test_sans_droit_finances_la_formation_personnalisee_est_interdite(): void
    {
        $this->seedBase();
        Notification::fake();
        $staff = $this->makeStaff('Responsable administratif');
        $promo = Promotion::where('status', 'en_cours')->firstOrFail();

        Livewire::actingAs($staff)->test(EtudiantNouveau::class)
            ->set('prenoms', 'Yao')->set('nom', 'Kra')->set('email', 'yao2@exemple.ci')
            ->set('sessionId', $promo->id)
            ->set('customOn', true)->set('customNom', 'X')->set('customPrix', 60_000)
            ->call('inviter')->assertHasErrors(['customOn']);
        $this->assertNull(User::where('email', 'yao2@exemple.ci')->first());
    }
}
