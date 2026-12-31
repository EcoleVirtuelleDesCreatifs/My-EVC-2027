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
            ->call('ouvrirEcart', $cle)->assertSee('Écarter du suivi du certificat')->set('motif', 'A changé de formation')->call('confirmerEcart')
            ->assertHasNoErrors()->assertDontSee($s->user->name.'</a>', false)->assertSee('Voir les étudiants écartés (1)');
        $this->actingAs($s->user)->get(route('myevc.profil'))->assertOk()->assertDontSee('mon-elig', false)->assertDontSee('Écarté');
        $page->set('etat', 'ecarte')->assertSee($s->user->name)->assertSee('A changé de formation')
            ->set('delivrer', $cle)->set('confirmerManquants', true)->call('confirmer')->assertStatus(422);
        $page = Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(\App\Livewire\Admin\Certificats::class)->call('reintegrer', $cle)->assertSee($s->user->name)->assertDontSee('étudiants écartés');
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
}
