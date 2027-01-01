<?php

namespace Tests\Feature;

use App\Livewire\Admin\EtudiantFiche;
use App\Livewire\Admin\Etudiants;
use App\Livewire\Gestion\WebTv;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Formation;
use App\Models\Project;
use App\Models\RecoProject;
use App\Models\Student;
use App\Models\Video;
use App\Notifications\Avis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** Éligibilité visible par l'étudiant et partout dans l'administration, rappels de projet, aperçu des vidéos. */
class SuiviEtudiantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->withoutVite();
    }

    private function projet(Student $s, string $titre, int $jours, string $statut = 'afaire'): Assignment
    {
        $p = Project::create(['formation_id' => $s->formations->first()->id, 'title' => $titre, 'type' => 'Individuel', 'brief' => 'x', 'published' => true]);

        return Assignment::create(['project_id' => $p->id, 'student_id' => $s->id, 'status' => $statut, 'due_on' => now()->addDays($jours)->toDateString()]);
    }

    public function test_l_etudiant_voit_son_eligibilite_et_ce_qu_il_lui_reste(): void
    {
        $s = $this->makeStudent(['CM']);
        foreach (['etudiant.accueil', 'myevc.profil', 'etudiant.certificat'] as $r) {
            $this->actingAs($s->user)->get(route($r))->assertOk()->assertSee('Éligibilité en cours')->assertSee('elig-bar', false)->assertSee('Il vous reste')
                ->assertSee('Tous les projets validés')->assertSee('rep rep-encours', false);
        }
        $this->actingAs($this->makeStaff('Super Administrateur'))->get(route('myevc.profil'))->assertOk()->assertDontSee('mon-elig', false);
    }

    public function test_rappels_projet_en_retard_par_mail_et_whatsapp(): void
    {
        Notification::fake();
        $s = $this->makeStudent(['CM']);
        $s->user->update(['phone' => '0701020304']);
        $admin = $this->makeStaff('Super Administrateur');
        $a = $this->projet($s, 'Affiche concert', -5);
        $this->projet($s, 'Logo café', 6);
        $this->projet($s, 'Projet rendu', -9, 'soumis');

        $r = $s->fresh()->rappel();
        $this->assertTrue($r['retard']);
        $this->assertSame(['Affiche concert'], array_keys($r['details']));   // ni le projet rendu, ni celui qui n'est pas encore dû
        $this->assertSame(route('etudiant.projet', $a), $r['url']);
        $wa = urldecode($s->fresh()->rappelWhatsapp());
        $this->assertStringStartsWith('https://wa.me/2250701020304?text=Bonjour ', $wa);
        $this->assertStringContainsString('Affiche concert', $wa);
        $this->assertStringContainsString('certificat', $wa);

        foreach ([Livewire::actingAs($admin)->test(Etudiants::class), Livewire::actingAs($admin)->test(EtudiantFiche::class, ['student' => $s])] as $page) {
            $page->assertSee('1 projet en retard')->assertSee('wa.me/2250701020304', false)->assertSee('rappelerMail('.$s->id.')', false);
        }
        $page = Livewire::actingAs($admin)->test(Etudiants::class)->call('rappelerMail', $s->id);
        Notification::assertSentTo($s->user, Avis::class, fn ($n) => $n->mail && $n->title === 'Votre projet est en retard' && isset($n->mailData['details']['Affiche concert']));
        $page->call('rappelerMail', $s->id);
        Notification::assertSentToTimes($s->user, Avis::class, 1);   // pas deux e-mails en dix minutes
        $page->call('noterRappelWhatsapp', $s->id)->assertSee('WhatsApp ouvert');
        $this->assertSame(2, AuditLog::where('subject', $s->matricule)->where('action', 'like', Student::RAPPEL.'%')->count());
        Livewire::actingAs($s->user)->test(Etudiants::class)->call('rappelerMail', $s->id)->assertForbidden();
    }

    public function test_rappel_adapte_quand_aucun_projet_n_est_en_retard(): void
    {
        $s = $this->makeStudent(['CM']);
        $this->assertSame('Voir mon éligibilité', $s->fresh()->rappel()['bouton']);
        $this->projet($s, 'Logo café', 6);
        $r = $s->fresh()->rappel();
        $this->assertFalse($r['retard']);
        $this->assertSame(['Logo café'], array_keys($r['details']));
        $s->update(['status' => 'suspendu']);
        $this->assertNull($s->fresh()->rappel());
    }

    public function test_photo_et_etiquette_dans_l_administration(): void
    {
        $s = $this->makeStudent(['CM']);
        $this->projet($s, 'Affiche', 3, 'soumis');
        RecoProject::create(['student_id' => $s->id, 'formation_id' => $s->formations->first()->id, 'name' => 'Marque test', 'description' => 'x', 'steps' => [], 'started_on' => now()->toDateString(), 'status' => 'en_cours']);
        $admin = $this->makeStaff('Super Administrateur');
        foreach ([route('admin.reco'), route('admin.reco', ['vue' => 'pointage']), route('admin.projets')] as $u) {
            $this->actingAs($admin)->get($u)->assertOk()->assertSee($s->user->name)->assertSee('tag-elig', false);
        }
        $this->actingAs($admin)->get(route('admin.reco'))->assertSee('ini ini-liste', false)->assertSee('rep rep-encours', false);
    }

    public function test_apercu_des_videos(): void
    {
        $f = Formation::where('code', 'CM')->value('id');
        $yt = Video::create(['formation_id' => $f, 'title' => 'Tuto', 'module' => 'Tutoriels', 'source' => 'youtube', 'url' => 'https://www.youtube.com/watch?v=VrPKpng-TrI', 'published' => true]);
        $mp4 = Video::create(['formation_id' => $f, 'title' => 'Cours filmé', 'module' => 'Séances', 'source' => 'fichier', 'path' => 'webtv/a.mp4', 'published' => true]);
        $p = Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(WebTv::class)->assertSee('Aperçu')
            ->assertSee('https://i.ytimg.com/vi/VrPKpng-TrI/mqdefault.jpg', false)->assertSee(route('fichier.video', $mp4).'#t=3', false)
            ->call('visionner', $yt->id)->assertSee('youtube-nocookie.com/embed/VrPKpng-TrI', false);
        $p->call('visionner', $mp4->id)->assertSee('ap-lecteur', false)->call('closeModal')->assertDontSee('ap-lecteur', false);
        $this->assertSame(0, (int) $yt->fresh()->views_count);
        Livewire::actingAs($this->makeStaff('formateur', 'DG'))->test(WebTv::class)->assertDontSee('Cours filmé');
    }

    public function test_ecarter_puis_remettre_dans_le_suivi_du_certificat(): void
    {
        $s = $this->makeStudent(['CM']);
        $fid = $s->formations->first()->id;
        $cle = $s->id.'-'.$fid;
        $page = Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(\App\Livewire\Admin\Certificats::class)->assertSee($s->user->name)
            ->call('ouvrirEcart', $cle)->assertSee('Retirer du suivi du certificat')->set('motif', 'A changé de formation')->call('confirmerEcart')
            ->assertHasNoErrors()->assertDontSee($s->user->name.'</a>', false)->assertSee('Voir les étudiants retirés (1)');
        $this->actingAs($s->user)->get(route('myevc.profil'))->assertOk()->assertDontSee('mon-elig', false)->assertDontSee('Retiré');
        $page->set('etat', 'ecarte')->assertSee($s->user->name)->assertSee('A changé de formation')
            ->set('delivrer', $cle)->set('confirmerManquants', true)->call('confirmer')->assertStatus(422);
        $page = Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(\App\Livewire\Admin\Certificats::class)->call('reintegrer', $cle)->assertSee($s->user->name)->assertDontSee('étudiants retirés');
        $this->assertSame('encours', $s->fresh()->eligibilite(Formation::find($fid))['etat']);
        $page->call('ouvrirEcart', $s->id.'-999')->assertStatus(422);
    }

    public function test_image_d_eligibilite_envoyee_par_mail(): void
    {
        Notification::fake();
        $s = $this->makeStudent(['CM']);
        $s->user->update(['phone' => '0701020304']);
        $cle = $s->id.'-'.$s->formations->first()->id;
        $png = \Illuminate\Http\UploadedFile::fake()->image('a.png', 60, 60);
        $page = Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(\App\Livewire\Admin\Certificats::class)
            ->call('ouvrirBilan', $cle)->assertSee('evcEligImage', false)->assertSee('2250701020304', false)
            ->call('envoyerBilan')->assertHasErrors('imageBilan')
            ->set('imageBilan', $png)->call('envoyerBilan')->assertHasNoErrors();
        Notification::assertSentTo($s->user, \App\Notifications\BilanEligibilite::class, function ($n) use ($s) {
            $m = $n->toMail($s->user);

            return count($m->rawAttachments) === 1 && str_contains($m->viewData['details']['Il vous reste'], 'Tous les projets validés');
        });
        $page->set('imageBilan', \Illuminate\Http\UploadedFile::fake()->image('b.png'))->call('envoyerBilan');
        Notification::assertSentToTimes($s->user, \App\Notifications\BilanEligibilite::class, 1);
    }

    public function test_certificats_delivres_viennent_du_registre(): void
    {
        config(['services.registre.url' => 'https://registre.test', 'services.registre.token' => str_repeat('a', 64)]);
        $a = $this->makeStudent(['CM']);
        $b = $this->makeStudent(['DG']);
        $b->user->update(['name' => 'Awa Marie Koné']);
        $doc = fn ($ref, $nom, $mat, $st = 'publie') => ['id' => 1, 'reference' => $ref, 'type' => 'certificat', 'formation' => 'CM', 'formation_intitule' => 'Community Management', 'titulaire' => $nom, 'matricule' => $mat, 'statut' => $st,
            'delivre_le' => '2026-07-31', 'mention' => 'Bien', 'url_verification' => 'https://registre.test/v/'.$ref];
        \Illuminate\Support\Facades\Http::fake(['registre.test/api/v1/documents?*page=1' => \Illuminate\Support\Facades\Http::response(['documents' => [$doc('EVC-CM-2026-0001', $a->user->name, $a->matricule), $doc('EVC-CM-2026-0002', 'KONÉ Awa Marie', null)], 'page' => 1, 'pages' => 2]),
            'registre.test/api/v1/documents?*page=2' => \Illuminate\Support\Facades\Http::response(['documents' => [$doc('EVC-CM-2025-0003', 'Ancien Élève', null, 'revoque'), $doc('javascript:x', 'Faux', null)], 'page' => 2, 'pages' => 2])]);
        $admin = $this->makeStaff('Super Administrateur');
        $page = Livewire::actingAs($admin)->test(\App\Livewire\Admin\Certificats::class)->set('onglet', 'delivres')
            ->assertSee('3 certificats, d’après le registre officiel')->assertSee('EVC-CM-2026-0001')->assertSee('KONÉ Awa Marie')->assertSee(route('admin.etudiant', $b), false)
            ->assertSee('Certificat révoqué')->assertSee('Pas de compte MY EVC à ce nom')->assertSee('https://registre.test/v/EVC-CM-2026-0001', false)->assertDontSee('Faux');
        $page->set('q', 'ancien')->assertSee('EVC-CM-2025-0003')->assertDontSee('EVC-CM-2026-0001');
        // Registre en panne : dernière copie, et c'est dit
        $this->travel(20)->minutes();
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory);
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response('', 500)]);
        Livewire::actingAs($admin)->test(\App\Livewire\Admin\Certificats::class)->set('onglet', 'delivres')->assertSee('Le registre officiel n’a pas pu être lu')->assertSee('EVC-CM-2026-0001');
    }

    public function test_relance_du_solde_par_whatsapp_mail_et_automatique(): void
    {
        Notification::fake();
        $this->travelTo('2026-12-31 09:00:00');
        $s = $this->makeStudent(['CM']);
        $s->user->update(['phone' => '0701020304']);
        $s->schedules()->delete();
        $x = $s->schedules()->create(['formation_id' => $s->formations->first()->id, 'label' => 'Solde', 'amount' => 45000, 'due_on' => '2026-12-20']);
        $s->schedules()->create(['formation_id' => $s->formations->first()->id, 'label' => 'Deuxième solde', 'amount' => 50000, 'due_on' => '2027-02-20']);
        app(\App\Services\PaymentService::class)->record($s->fresh(), 10000, 'Wave', null, now(), null, null);
        Notification::fake();
        $x->fresh()->update(['due_on' => '2026-12-20']);
        $admin = $this->makeStaff('Super Administrateur');
        $page = fn () => Livewire::actingAs($admin)->test(\App\Livewire\Admin\Finances::class)->set('vue', 'retards');
        $wa = urldecode($s->fresh()->relanceSoldeWhatsapp());
        foreach (['*NOTIFICATION DE RETARD DE PAIEMENT*', 'Solde impayé : *'.fcfa(85000).'*', 'Date d’échéance : *20 décembre 2026*', 'Dont échéance dépassée : *'.fcfa(35000).'*', '• La suspension de ses accès', route('etudiant.paiements'), 'L’Administration de l’EVC'] as $texte) {
            $this->assertStringContainsString($texte, $wa);
        }
        $page()->assertSee('wa.me/2250701020304', false)->assertSee('relancerSolde('.$s->id.')', false)->assertSee('Pas encore envoyée')->assertSee('Prochain e-mail automatique le 1 janv. 2027 à 08h30');

        $this->travelTo('2027-01-01 08:30:00');
        $this->artisan('evc:relances')->assertSuccessful();
        $page()->assertSee('Relance automatique 1 fois')->assertSee('Le 1 janv. à 08h30')->assertSee('Prochain e-mail automatique le 8 janv. 2027 à 08h30')
            ->call('relancerSolde', $s->id);
        Notification::assertSentTo($s->user, Avis::class, fn ($n) => str_contains($n->body, fcfa(85000)) && count($n->mailData['sanctions']) === 3);
        Notification::assertSentToTimes($s->user, Avis::class, 1);   // l'automatique vient de partir : pas de doublon
        $this->travelTo('2027-01-02 10:00:00');
        $page()->call('relancerSolde', $s->id)->assertSee('Relancé par e-mail 1 fois');
        Notification::assertSentTo($s->user, Avis::class, fn ($n) => $n->title === 'Notification de retard de paiement' && str_contains((string) $n->toMail($s->user)->render(), 'pénalités de retard') && $n->mailData['miseEnAvant'] === fcfa(85000));
        $page()->call('noterRelanceWhatsapp', $s->id)->assertSee('Relancé par WhatsApp 1 fois');
        $this->assertSame('2027-01-02', $x->fresh()->reminded_at->toDateString());
        // Envois antérieurs au journal : retrouvés dans la cloche, deux échéances du même passage = une relance.
        foreach (['2026-12-10 08:30:01', '2026-12-10 08:30:04', '2026-12-17 08:30:01'] as $quand) {
            $s->user->notifications()->create(['id' => (string) \Illuminate\Support\Str::uuid(), 'type' => Avis::class, 'data' => ['title' => 'Paiement à venir', 'icon' => 'fa-wallet']])->forceFill(['created_at' => $quand])->save();
        }
        $page()->assertSee('Relance automatique 3 fois')->assertSee('Voir les dates des relances automatiques')->assertSee('10 déc. 2026 à 08h30');
        $s->update(['status' => 'suspendu']);
        $this->assertNull($s->fresh()->relanceSolde());
    }

    public function test_assiduite_validee_pour_tous_par_l_administration(): void
    {
        $a = $this->makeStudent(['CM']);
        $b = $this->makeStudent(['DG']);
        $f = $a->formations->first();
        $this->assertFalse($a->certificationChecks($f)['Assiduité d\'au moins 80 %']);
        $page = Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(\App\Livewire\Admin\Certificats::class)->assertSee('Valider pour tous')->call('validerAssiduite');
        $checks = $a->fresh()->certificationChecks($f);
        $this->assertTrue($checks['Assiduité validée par l’administration']);
        $this->assertArrayNotHasKey('Assiduité d\'au moins 80 %', $checks);
        $this->assertNull($a->fresh()->attendanceRate($f->id));   // aucune présence inventée
        $this->assertTrue($b->fresh()->certificationChecks($b->formations->first())['Assiduité validée par l’administration']);
        $this->actingAs($a->user)->get(route('myevc.profil'))->assertSee('Assiduité validée par l’administration');
        $c = $this->makeStudent(['CM']);   // inscrit après la décision : ses présences comptent
        $this->assertFalse($c->certificationChecks($f)['Assiduité d\'au moins 80 %']);
        $page->call('validerAssiduite', false);
        $this->assertFalse($a->fresh()->certificationChecks($f)['Assiduité d\'au moins 80 %']);
        $this->assertSame(2, AuditLog::where('action', 'like', '%ssiduité%')->count());
    }

    public function test_resultats_des_quiz_par_formation(): void
    {
        $a = $this->makeStudent(['CM']);
        $b = $this->makeStudent(['CM']);
        $b->user->update(['name' => 'Zoé Pasencore']);
        $f = $a->formations->first()->id;
        $quiz = fn ($t) => \App\Models\Quiz::create(['formation_id' => $f, 'title' => $t, 'pass_percent' => 60, 'published' => true]);
        [$x, $y] = [$quiz('Réseaux'), $quiz('Rédaction')];
        foreach ([[$x, 40], [$x, 80], [$y, 50]] as [$q, $p]) {
            $q->attempts()->create(['student_id' => $a->id, 'score' => $p / 10, 'total' => 10, 'percent' => $p, 'started_at' => now(), 'submitted_at' => now()]);
        }
        $page = Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(\App\Livewire\Gestion\Quiz::class)
            ->assertSee('1 étudiant a répondu')->assertSee($a->user->name)->assertSee('8/10 points, réussi, 2 passages')->assertSee('5/10 points, non réussi')->assertSee('65 %')->assertSee('1 étudiant n’a encore répondu à aucun quiz')->assertSee('Zoé Pasencore');
        $this->get(route('admin.quiz.editeur', ['quiz' => $x, 'onglet' => 'resultats']))->assertOk()->assertSee('ini ini-liste', false)->assertSee('rep rep-encours', false)->assertSee('2 tentatives sur 2')->assertSee('Nouvel essai');
        $page->set('resultat', 'reussi')->assertDontSee('8/10 points')->set('resultat', 'arepasser')->assertSee('8/10 points')->assertDontSee('Zoé Pasencore');
        Livewire::actingAs($this->makeStaff('formateur', 'DG'))->test(\App\Livewire\Gestion\Quiz::class)->assertDontSee($a->user->name);
    }

    public function test_messagerie_liste_des_etudiants_et_message_direct(): void
    {
        $a = $this->makeStudent(['CM']);
        $b = $this->makeStudent(['DG']);
        $b->user->update(['name' => 'Zoé Graphiste']);
        $admin = $this->makeStaff('Super Administrateur');
        $M = \App\Livewire\Shared\Messagerie::class;
        $p = Livewire::actingAs($admin)->test($M)->assertDontSee('Zoé Graphiste')->set('volet', 'etudiants')->assertSee('Zoé Graphiste')->assertSee($a->user->name)
            ->set('formation', 'DG')->assertDontSee($a->user->name)->assertSee('Zoé Graphiste')
            ->call('ecrire', $b->user_id)->assertSee('Écrivez votre premier message à Zoé');
        $this->assertDatabaseCount('conversations', 0);   // rien n'est créé avant l'envoi
        $p->call('envoyer')->assertHasErrors('texte')->set('texte', 'Bonjour Zoé, où en est votre affiche ?')->call('envoyer')->assertHasNoErrors()->assertSee('où en est votre affiche');
        $c = \App\Models\Conversation::sole();
        $this->assertEqualsCanonicalizing([$admin->id, $b->user_id], $c->participants->pluck('id')->all());
        $p->call('fermer')->call('ecrire', $b->user_id)->assertSet('conversation', $c->id)->set('texte', 'Suite')->call('envoyer');
        $this->assertDatabaseCount('conversations', 1);   // même conversation la fois suivante
        Livewire::actingAs($b->user)->test($M)->assertSee('Suite')->assertDontSee("'volet','etudiants'", false)->call('ecrire', $a->user_id)->assertForbidden();
        Livewire::actingAs($this->makeStaff('formateur', 'DG'))->test($M)->set('volet', 'etudiants')->assertSee('Zoé Graphiste')->assertDontSee($a->user->name)->call('ecrire', $a->user_id)->assertStatus(404);
    }

    public function test_relance_sur_les_conditions_d_eligibilite(): void
    {
        Notification::fake();
        $s = $this->makeStudent(['CM']);
        $s->user->update(['phone' => '0701020304']);
        $cle = $s->id.'-'.$s->formations->first()->id;
        $p = Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(\App\Livewire\Admin\Certificats::class)->assertSee('Relancer sur ces conditions')->assertSee('wa.me/2250701020304', false)
            ->assertSee(rawurlencode('Tous les projets validés'), false)->assertSee('Retirer de la liste')->call('relancerEligibilite', $cle)->assertSee('Dernière relance');
        Notification::assertSentTo($s->user, Avis::class, fn ($n) => $n->mail && str_contains($n->mailData['details']['Il vous reste'], 'Tous les projets validés'));
        $p->call('relancerEligibilite', $cle);
        Notification::assertSentToTimes($s->user, Avis::class, 1);
        $p->call('noterRelance', $cle)->assertSee('WhatsApp ouvert');
        $p->call('ouvrirEcart', $cle)->call('confirmerEcart')->call('relancerEligibilite', $cle)->assertStatus(422);
    }
}
