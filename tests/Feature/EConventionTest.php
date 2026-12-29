<?php

namespace Tests\Feature;

use App\Livewire\Admin\ConventionFiche;
use App\Livewire\Admin\Conventions;
use App\Livewire\Etudiant\Accueil;
use App\Livewire\Etudiant\Convention as Ecran;
use App\Models\Convention;
use App\Models\Promotion;
use App\Notifications\Avis;
use App\Notifications\ConventionASigner;
use App\Support\FormulairePdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class EConventionTest extends TestCase
{
    use RefreshDatabase;

    private const CONDITION = 'Stage validé (convention et rapport)';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-05-03 10:00:00');
        Storage::fake('local');
        Notification::fake();
        $this->seedBase();
    }

    private function infos(array $plus = []): array
    {
        return $plus + ['st_naissance' => '12/03/2002 à Bouaké', 'st_tel' => '0102030405', 'st_mail' => 'aicha@example.com', 'ent_nom' => 'Société Éléphant (SARL)', 'ent_secteur' => 'Communication',
            'ent_adresse' => 'Cocody, Abidjan', 'ent_tel' => '2722000000', 'ent_mail' => 'rh@example.com', 'ent_rep' => 'M. Koffi', 'ent_fonction' => 'Gérant', 'mode' => 'presentiel', 'lieu' => 'Cocody',
            'transport' => '25000', 'du' => '2027-05-10', 'au' => '2027-06-09', 'tuteur' => 'Mme Yao', 'missions' => 'Créer des visuels pour les réseaux sociaux'];
    }

    private function pdf(string $nom = 'signee.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($nom, 200, 'application/pdf');
    }

    /** Ce que la plateforme ajoute au modèle officiel. */
    private function ajouts(Convention $c): string
    {
        return substr(app(\App\Services\ConventionService::class)->pdf($c->fresh()), filesize(\App\Services\ConventionService::modele()) - 1);
    }

    private function remplie($s): Convention
    {
        Livewire::actingAs($s->user)->test(Ecran::class)->call('demander')->set('infos', $this->infos())->call('telecharger')->assertHasNoErrors();

        return Convention::sole();
    }

    private function deposee($s): Convention
    {
        $c = $this->remplie($s);
        Livewire::actingAs($s->user)->test(Ecran::class)->set('fichier', $this->pdf())->set('approuve', true)->call('deposer')->assertHasNoErrors();

        return $c->fresh();
    }

    public function test_l_etudiant_remplit_sa_convention_dans_son_espace_et_le_pdf_reprend_ses_reponses(): void
    {
        $s = $this->makeStudent(['DG']);
        $this->actingAs($s->user)->get(route('etudiant.convention'))->assertOk()->assertSee('Demander ma convention')->assertDontSee('cv-form')->assertSee('Déposer la convention signée')->assertDontSee('cvFile');
        $this->assertSame(0, Convention::count());

        // Chaque champ quitté est enregistré ; le dernier jour est proposé un mois après
        $page = Livewire::actingAs($s->user)->test(Ecran::class)->call('demander')->assertDontSee('cv-form')->set('panneau', 'remplir')->assertSee('cv-form')->assertSeeHtml('value="'.e($s->promotion->name).'" readonly')->assertSeeHtml('value="'.e($s->formations->first()->name).'" readonly')->set('infos.ent_nom', 'Société Éléphant')->assertHasNoErrors()->assertSee('Enregistré à')
            ->set('infos.du', '2027-05-10')->assertSet('infos.au', '2027-06-09');
        $c = Convention::sole();
        $this->assertSame(['brouillon', 'Société Éléphant', '2027-06-09'], [$c->status, $c->company_name, $c->ends_on->toDateString()]);

        // Incomplet : pas de téléchargement
        $page->call('telecharger')->assertHasErrors(['infos.ent_mail', 'infos.missions', 'infos.mode'])->assertNoRedirect();
        $page->set('infos', $this->infos(['au' => '2027-05-20']))->call('telecharger')->assertHasErrors('infos.au');
        $page->set('infos', $this->infos(['transport' => '']))->call('telecharger')->assertHasErrors('infos.transport');
        $page->set('infos', $this->infos())->call('telecharger')->assertHasNoErrors()->assertRedirect(route('pdf.convention.remplie', $c));
        $this->assertSame('a_signer', $c->fresh()->status);

        $r = $this->actingAs($s->user)->get(route('pdf.convention.remplie', $c))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $utf16 = fn ($t) => strtoupper(bin2hex(mb_convert_encoding($t, 'UTF-16BE')));
        foreach (['Société Éléphant (SARL)', $s->user->name, $s->formations->first()->name, $s->promotion->name, '10/05/2027', '25 000', 'Créer des visuels pour les réseaux sociaux'] as $t) {
            $this->assertStringContainsString('<FEFF'.$utf16($t).'>', $r->getContent());
        }
        // Partie C de l'EVC : remplie automatiquement et verrouillée
        foreach (['numero' => 'EVC-STG-2027-0001', 'date_reception' => '03/05/2027', 'dossier' => 'Amandine Kra'] as $k => $t) {
            $this->assertMatchesRegularExpression('/\/Ff 1 .*\/T \('.$k.'\).*<FEFF'.$utf16($t).'>/', $r->getContent());
        }
        $this->actingAs($s->user)->get(route('pdf.convention.remplie', $c))->assertOk();
        $this->assertSame('EVC-STG-2027-0001', $c->fresh()->number);
        $this->assertStringContainsString('/AS /Yes', $r->getContent());
        $this->actingAs($this->makeStudent(['DG'])->user)->get(route('pdf.convention.remplie', $c))->assertForbidden();
    }

    public function test_l_administration_est_prevenue_a_la_demande_puis_au_premier_remplissage(): void
    {
        $s = $this->makeStudent(['DG']);
        $admin = $this->makeStaff('Super Administrateur');
        $finance = $this->makeStaff('Responsable financier');
        $recues = fn (string $titre) => Notification::sent($admin, Avis::class, fn ($n, $canaux) => $n->title === $titre && str_contains($n->body, $s->user->name) && in_array('mail', $canaux, true))->count();

        $page = Livewire::actingAs($s->user)->test(Ecran::class)->call('demander')->assertSee('Remplir ma convention')->assertDontSee('cv-form');
        Livewire::actingAs($s->user)->test(Ecran::class)->call('demander');
        $this->assertSame([1, 1], [Convention::count(), $recues('Demande de convention de stage')]);
        Livewire::actingAs($admin)->test(Conventions::class)->set('vue', 'cours')->assertSee($s->user->name)->assertSee('Demandée, à remplir');

        // Incomplet : le brouillon est gardé, personne n'est prévenu
        $this->actingAs($s->user);
        $page->set('panneau', 'remplir')->set('infos.ent_nom', 'Agence')->call('enregistrer')->assertHasErrors('infos.ent_mail')->assertSee('cv-form');
        $this->assertSame(['Agence', 0], [Convention::sole()->company_name, $recues('Convention de stage remplie')]);
        // Complet : une seule notification, même après une modification
        $page->set('infos', $this->infos())->call('enregistrer')->assertHasNoErrors()->assertDontSee('cv-form')->assertSee('Télécharger le PDF')->assertSee('Voir l’aperçu');
        $page->set('panneau', 'remplir')->set('infos.jours', 'Lundi')->call('enregistrer')->assertHasNoErrors();
        Livewire::actingAs($s->user)->test(Ecran::class)->call('telecharger')->assertHasNoErrors();
        $this->assertSame(1, $recues('Convention de stage remplie'));
        Notification::assertNothingSentTo($finance);
    }

    public function test_l_etudiant_envoie_le_pdf_a_l_entreprise(): void
    {
        $s = $this->makeStudent(['DG']);
        $admin = $this->makeStaff('Super Administrateur');
        $page = Livewire::actingAs($s->user)->test(Ecran::class)->call('demander')->call('envoyer')->assertHasErrors('envoi');
        Notification::assertSentOnDemandTimes(ConventionASigner::class, 0);
        $page->set('infos', $this->infos())->call('enregistrer')->call('envoyer')->assertHasNoErrors()->assertSee('Envoyée le');
        Notification::assertSentOnDemand(ConventionASigner::class, function ($n, $canaux, $dest) use ($s) {
            $m = $n->toMail($dest);
            $this->assertStringContainsString($s->user->name, view('mail-avis', $m->viewData)->render());
            $this->assertSame('aicha@example.com', $m->replyTo[0][0]);
            $this->assertSame(['convention-de-stage-'.$s->matricule.'.pdf', 'fiche-de-notation-'.$s->matricule.'.pdf'], array_column($m->rawAttachments, 'name'));
            $this->assertStringStartsWith('%PDF', $m->rawAttachments[1]['data']);

            return $dest->routes['mail'] === 'rh@example.com';
        });
        Notification::assertSentTo($admin, Avis::class, fn ($n) => $n->title === 'Convention envoyée à l’entreprise');
        $page->call('envoyer')->call('envoyer')->assertHasNoErrors();
        $page->call('envoyer')->assertHasErrors('envoi');
        Notification::assertSentOnDemandTimes(ConventionASigner::class, 3);
        $page->call('ouvrir', 'deposer')->assertSee('cvFile');

        // Convention validée : la fiche de notation part seule
        $c = Convention::sole();
        $c->update(['status' => 'validee', 'validated_at' => now()]);
        Livewire::actingAs($s->user)->test(Ecran::class)->assertSee('Envoyer la fiche de notation')->call('envoyer')->assertHasNoErrors();
        Notification::assertSentOnDemand(ConventionASigner::class, fn ($n, $canaux, $dest) => array_column($n->toMail($dest)->rawAttachments, 'name') === ['fiche-de-notation-'.$s->matricule.'.pdf']);
        $r = $this->actingAs($s->user)->get(route('pdf.convention.fiche', $c))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        foreach (['Société Éléphant (SARL)', 'Mme Yao', '10/05/2027', $c->number] as $t) {
            $this->assertStringContainsString(strtoupper(bin2hex(mb_convert_encoding($t, 'UTF-16BE'))), $r->getContent());
        }
        $this->actingAs($this->makeStudent(['DG'])->user)->get(route('pdf.convention.fiche', $c))->assertForbidden();
    }

    public function test_parcours_complet_avec_ajustements_rapport_et_certification(): void
    {
        $s = $this->makeStudent(['DG']);
        $f = $s->formations->first();
        $admin = $this->makeStaff('Super Administrateur');
        $this->assertFalse($s->certificationChecks($f)[self::CONDITION]);

        $this->remplie($s);
        Livewire::actingAs($s->user)->test(Ecran::class)->set('fichier', $this->pdf())->call('deposer')->assertHasErrors('approuve');
        Livewire::actingAs($s->user)->test(Ecran::class)->set('fichier', UploadedFile::fake()->create('x.exe', 5))->set('approuve', true)->call('deposer')->assertHasErrors('fichier');
        $c = $this->deposee($s);
        $this->assertSame('deposee', $c->status);
        Notification::assertSentTo($admin, Avis::class, fn ($n) => $n->title === 'Convention de stage déposée');

        $this->actingAs($admin)->get(route('admin.conventions'))->assertOk()->assertSee($s->user->name)->assertSee('Société Éléphant');
        $fiche = Livewire::actingAs($admin)->test(ConventionFiche::class, ['convention' => $c])->assertSee('signee.pdf')->call('decider', 'verifier')->assertHasNoErrors();
        $this->assertSame('verification', $c->fresh()->status);
        Livewire::actingAs($s->user)->test(Ecran::class)->set('fichier', $this->pdf())->set('approuve', true)->call('deposer')->assertHasErrors();
        Livewire::actingAs($s->user)->test(Ecran::class)->set('infos.ent_nom', 'Autre')->assertHasErrors('infos');
        $this->assertSame('Société Éléphant (SARL)', $c->fresh()->company_name);

        // Plusieurs retours, message obligatoire
        $this->actingAs($admin);
        $fiche->call('decider', 'corriger')->assertHasErrors('message');
        $fiche->set('message', 'Le cachet manque en page 3.')->call('decider', 'corriger')->assertHasNoErrors();
        Notification::assertSentTo($s->user, Avis::class, fn ($n) => $n->title === 'Convention à ajuster' && str_contains($n->body, 'cachet'));
        Livewire::actingAs($s->user)->test(Accueil::class)->assertSee('Votre convention de stage est à ajuster')->assertSee('Le cachet manque');
        Livewire::actingAs($s->user)->test(Ecran::class)->assertSee('Le cachet manque')->set('fichier', $this->pdf('v2.pdf'))->set('approuve', true)->call('deposer')->assertHasNoErrors();
        $this->assertSame([2, 1], $c->files()->pluck('version')->all());

        $this->actingAs($admin)->get(route('pdf.convention', $c))->assertNotFound();
        $this->assertStringNotContainsString('/SMask', $this->ajouts($c));   // ni signature ni cachet avant la validation
        Livewire::actingAs($admin)->test(ConventionFiche::class, ['convention' => $c->fresh()])->call('decider', 'valider')->assertHasNoErrors();
        $c->refresh();
        $this->assertSame(['validee', 'EVC-STG-2027-0001', $admin->id], [$c->status, $c->number, $c->validated_by]);
        $this->actingAs($s->user)->get(route('pdf.convention', $c))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $pdf = $this->ajouts($c);
        $this->assertSame(Convention::signatureConvention() ? 2 : 1, substr_count($pdf, '/SMask'));   // cachet, et signature si son fichier est présent
        foreach (['Amandine Kra', 'Amandine Kra, Directrice pédagogique'] as $t) {
            $this->assertStringContainsString('<FEFF'.strtoupper(bin2hex(mb_convert_encoding($t, 'UTF-16BE'))).'>', $pdf);
        }
        $fiche = fn () => substr($this->actingAs($s->user)->get(route('pdf.convention.fiche', $c))->assertOk()->getContent(), filesize(resource_path('documents/fiche-de-notation-stage-evc.pdf')) - 1);
        $dg = '<FEFF'.strtoupper(bin2hex(mb_convert_encoding('Bilé Bossombra, Directeur général', 'UTF-16BE'))).'>';
        $this->assertStringContainsString($dg, $fiche());
        $this->assertStringNotContainsString('/SMask', $fiche());   // pas de visa avant la validation des notes
        $this->assertStringContainsString(strtoupper(bin2hex(mb_convert_encoding('03/05/2027', 'UTF-16BE'))), $pdf);
        $this->assertFalse($s->fresh()->certificationChecks($f)[self::CONDITION]);

        // Rapport : fermé avant la fin du stage
        Livewire::actingAs($s->user)->test(Ecran::class)->assertDontSee('cvRap')->set('rapport', $this->pdf('r.pdf'))->call('deposerRapport')->assertHasErrors('rapport');
        $this->travelTo('2027-06-09 09:00:00');
        $this->artisan('evc:stages')->expectsOutputToContain('1 rappel')->assertSuccessful();
        Notification::assertSentTo($s->user, Avis::class, fn ($n) => $n->title === 'Rapport de stage à déposer');
        Livewire::actingAs($s->user)->test(Ecran::class)->call('ouvrir', 'rapport')->assertSee('cvRap')->set('rapport', $this->pdf('rapport.pdf'))->call('deposerRapport')->assertHasErrors('notation')->set('notation', $this->pdf('fiche.pdf'))->set('attestation', $this->pdf('attestation.pdf'))->call('deposerRapport')->assertHasNoErrors();
        $this->assertSame('rapport_depose', $c->fresh()->status);
        $this->assertSame(5, $c->files()->count());

        Livewire::actingAs($admin)->test(ConventionFiche::class, ['convention' => $c->fresh()])->set('message', 'Ajoutez le bilan.')->call('decider', 'reprendre_rapport')->assertHasNoErrors();
        Livewire::actingAs($s->user)->test(Ecran::class)->assertSee('Ajoutez le bilan.')->set('rapport', $this->pdf('rapport2.pdf'))->call('deposerRapport')->assertHasNoErrors();
        Livewire::actingAs($admin)->test(ConventionFiche::class, ['convention' => $c->fresh()])->call('decider', 'valider_rapport')->assertHasErrors('notes.application')
            ->set('notes', ['application' => 31, 'delais' => 16, 'autonomie' => 17, 'collaboration' => 12, 'rapport' => 13])->call('decider', 'valider_rapport')->assertHasErrors('notes.application')
            ->set('notes.application', 25)->call('decider', 'valider_rapport')->assertHasNoErrors()->assertSee('83 / 100');
        $this->assertSame(['terminee', 83], [$c->fresh()->status, $c->fresh()->note()]);
        $this->assertSame(2, substr_count($fiche(), '/SMask'));   // signature du Directeur général et cachet
        $this->assertStringContainsString('<FEFF'.strtoupper(bin2hex(mb_convert_encoding('83', 'UTF-16BE'))).'>', $fiche());
        $this->assertTrue($s->fresh()->certificationChecks($f)[self::CONDITION]);
        $this->actingAs($s->user)->get(route('etudiant.certificat'))->assertOk()->assertSee(self::CONDITION);
        $this->actingAs($s->user)->get(route('etudiant.convention'))->assertOk()->assertSee('Stage validé : 83 / 100')->assertSee('Le cachet manque');
    }

    public function test_un_rejet_permet_une_nouvelle_convention(): void
    {
        $s = $this->makeStudent(['CM']);
        $c = $this->deposee($s);
        $admin = $this->makeStaff('Super Administrateur');
        Livewire::actingAs($admin)->test(ConventionFiche::class, ['convention' => $c])->set('message', 'Entreprise sans lien avec la filière.')->call('decider', 'rejeter')->assertHasNoErrors();
        Livewire::actingAs($s->user)->test(Ecran::class)->call('ouvrir', 'deposer')->assertSee('cvFile')->set('infos.ent_nom', 'Studio Baobab')->set('fichier', $this->pdf())->set('approuve', true)->call('deposer')->assertHasNoErrors();
        $this->assertSame(['deposee', 'Studio Baobab'], [$c->fresh()->status, $c->fresh()->company_name]);
        // Une décision déjà prise ne peut pas être rejouée
        $c->update(['status' => 'validee']);
        Livewire::actingAs($admin)->test(ConventionFiche::class, ['convention' => $c->fresh()])->call('decider', 'valider')->assertHasErrors('message');
    }

    public function test_seuls_l_etudiant_et_l_administration_habilitee_accedent_au_dossier(): void
    {
        $s = $this->makeStudent(['DG']);
        $c = $this->deposee($s);
        $file = $c->files()->first();
        $this->actingAs($s->user)->get(route('fichier.convention', $file))->assertOk()->assertDownload('signee.pdf');
        $this->actingAs($s->user)->get(route('admin.convention', $c))->assertForbidden();
        $this->actingAs($this->makeStudent(['DG'])->user)->get(route('fichier.convention', $file))->assertForbidden();
        $finance = $this->makeStaff('Responsable financier');
        $this->actingAs($finance)->get(route('admin.conventions'))->assertForbidden();
        $this->actingAs($finance)->get(route('fichier.convention', $file))->assertForbidden();
        $pedago = $this->makeStaff('Responsable pédagogique');
        $this->actingAs($pedago)->get(route('admin.convention', $c))->assertOk()->assertSee('Valider la convention');
        $this->actingAs($pedago)->get(route('fichier.convention', ['file' => $file, 'voir' => 1]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_dispense_et_sessions_exemptees(): void
    {
        $s = $this->makeStudent(['DG']);
        $f = $s->formations->first();
        $admin = $this->makeStaff('Super Administrateur');
        $page = Livewire::actingAs($admin)->test(Conventions::class)->set('vue', 'sans')->assertSee($s->user->name)->call('ouvrirDispense', $s->id, $f->id);
        $page->call('confirmerDispense')->assertHasErrors('motif');
        $page->set('motif', 'Déjà salarié du secteur')->call('confirmerDispense')->assertHasNoErrors()->assertDontSee($s->matricule);
        $this->assertTrue($s->fresh()->certificationChecks($f)[self::CONDITION]);
        Livewire::actingAs($admin)->test(ConventionFiche::class, ['convention' => Convention::sole()])->call('annulerDispense');
        $this->assertFalse($s->fresh()->certificationChecks($f)[self::CONDITION]);

        $ancien = $this->makeStudent(['DG']);
        $p = Promotion::create(['name' => 'Ancienne', 'starts_on' => '2026-06-01', 'ends_on' => '2026-10-01', 'status' => 'terminee']);
        $ancien->update(['promotion_id' => $p->id]);
        $ancien->enrollments()->update(['promotion_id' => $p->id]);
        $ancien = $ancien->fresh();
        $this->assertArrayHasKey(self::CONDITION, $ancien->certificationChecks($f));
        \App\Models\Setting::put('stage_depuis', '2027-01-01');
        $ancien = $ancien->fresh();
        $this->assertArrayNotHasKey(self::CONDITION, $ancien->certificationChecks($f));
        $this->actingAs($ancien->user)->get(route('etudiant.convention'))->assertOk()->assertSee('Aucun stage à effectuer');
    }

    public function test_le_rapport_reste_possible_quand_la_formation_est_terminee(): void
    {
        $s = $this->makeStudent(['DG']);
        $c = $this->deposee($s);
        $c->update(['status' => 'validee', 'validated_at' => now(), 'number' => 'EVC-STG-2027-0009']);
        Promotion::query()->update(['ends_on' => '2027-06-01']);
        $this->travelTo('2027-06-20 09:00:00');
        $this->assertTrue($s->fresh()->isReadOnly());
        Livewire::actingAs($s->user->fresh())->test(Accueil::class)->assertSee('Votre rapport de stage est à déposer');
        Livewire::actingAs($s->user->fresh())->test(Ecran::class)->set('rapport', $this->pdf('r.pdf'))->set('notation', $this->pdf('n.pdf'))->call('deposerRapport')->assertHasNoErrors();
        $this->assertSame('rapport_depose', $c->fresh()->status);
    }

    public function test_l_e_convention_est_dans_tous_les_espaces_etudiants(): void
    {
        foreach (['DG', 'CM', 'GIA'] as $code) {
            $s = $this->makeStudent([$code]);
            $this->actingAs($s->user)->get(route('etudiant.accueil'))->assertOk()->assertSee('href="'.route('etudiant.convention').'"', false);
            $this->actingAs($s->user)->get(route('etudiant.convention'))->assertOk()->assertSee('Demander ma convention');
        }
        // Formation terminée (compte en lecture seule) : visible et utilisable aussi
        Promotion::query()->update(['ends_on' => '2027-04-01']);
        $u = $s->user->fresh();
        $this->assertTrue($u->student->isReadOnly());
        $this->actingAs($u)->get(route('etudiant.accueil'))->assertOk()->assertSee('href="'.route('etudiant.convention').'"', false);
        Livewire::actingAs($u)->test(Ecran::class)->call('demander')->set('infos', $this->infos())->call('telecharger')->assertHasNoErrors();
        $this->assertSame('a_signer', Convention::sole()->status);
    }

    public function test_le_depot_s_ouvre_trois_jours_avant_ou_sur_decision_de_l_administration(): void
    {
        $s = $this->makeStudent(['DG']);
        $c = $this->deposee($s);
        $admin = $this->makeStaff('Super Administrateur');
        Livewire::actingAs($admin)->test(ConventionFiche::class, ['convention' => $c])->call('decider', 'valider');
        $ecran = fn () => Livewire::actingAs($s->user->fresh())->test(Ecran::class)->call('ouvrir', 'rapport');

        $this->travelTo('2027-06-05 23:00:00');
        $ecran()->assertDontSee('cvRap')->assertSee('À partir du 6 juin 2027');
        $this->travelTo('2027-06-06 08:00:00');
        $this->artisan('evc:stages')->expectsOutputToContain('1 rappel')->assertSuccessful();
        Notification::assertSentTo($s->user, Avis::class, fn ($n) => $n->title === 'Votre stage se termine bientôt');
        $ecran()->assertSee('cvRap')->assertSee('Votre stage est en cours');

        // Stage terminé plus tôt : l'administration ouvre le dépôt
        $this->travelTo('2027-05-20 10:00:00');
        $ecran()->assertDontSee('cvRap');
        $page = Livewire::actingAs($admin)->test(ConventionFiche::class, ['convention' => $c->fresh()])->assertSee('Ouvrir le dépôt maintenant')->call('ouvrirDepot')->assertHasNoErrors()->assertDontSee('Ouvrir le dépôt maintenant');
        $page->call('ouvrirDepot');
        $this->assertCount(1, Notification::sent($s->user, Avis::class, fn ($n) => $n->title === 'Déposez votre rapport de stage'));
        $this->assertSame('Rapport à déposer', Convention::label($c->fresh())[0]);
        $ecran()->assertSee('cvRap')->set('rapport', $this->pdf('r.pdf'))->set('notation', $this->pdf('n.pdf'))->call('deposerRapport')->assertHasNoErrors();
        $this->assertSame('rapport_depose', $c->fresh()->status);
        Livewire::actingAs($admin)->test(ConventionFiche::class, ['convention' => $c->fresh()])->call('ouvrirDepot')->assertHasErrors('message');
    }

    public function test_le_modele_pdf_contient_tous_les_champs_du_formulaire(): void
    {
        $modele = file_get_contents(\App\Services\ConventionService::modele());
        foreach (array_merge(array_diff(array_keys(Convention::CHAMPS), ['mode']), ['st_nom', 'st_filiere', 'st_promo', 'presentiel', 'en_ligne', 'sign_stagiaire', 'sign_entreprise', 'lu_stagiaire', 'date_depot', ...Convention::CHAMPS_AUTO]) as $k) {
            $this->assertStringContainsString('/T ('.$k.')', $modele, $k);
        }
        $this->assertStringStartsWith(rtrim($modele), FormulairePdf::remplir(\App\Services\ConventionService::modele(), ['st_nom' => 'Test']));
    }
}
