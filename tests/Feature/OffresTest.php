<?php

namespace Tests\Feature;

use App\Livewire\Admin\Offres as AdminOffres;
use App\Livewire\Etudiant\Offres as EtudiantOffres;
use App\Models\JobApplication;
use App\Models\JobOffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class OffresTest extends TestCase
{
    use RefreshDatabase;

    private function offrePubliee(array $ciblage = [], array $attrs = []): JobOffer
    {
        $o = JobOffer::create(array_merge(['title' => 'Infographiste junior', 'company' => 'Studio Nova', 'contract_type' => 'CDI',
            'status' => 'publiee', 'published_at' => now()], $attrs));
        foreach ($ciblage['formations'] ?? [] as $fid) {
            $o->targets()->create(['target_type' => 'formation', 'target_id' => $fid]);
        }
        foreach ($ciblage['etudiants'] ?? [] as $sid) {
            $o->targets()->create(['target_type' => 'student', 'target_id' => $sid]);
        }

        return $o;
    }

    public function test_offre_sans_cible_visible_par_tous(): void
    {
        $this->seedBase();
        $s = $this->makeStudent(['DG']);
        $o = $this->offrePubliee();
        $this->assertTrue(JobOffer::visibleFor($s)->whereKey($o->id)->exists());
    }

    public function test_ciblage_par_formation_limite_la_visibilite(): void
    {
        $this->seedBase();
        $dg = \App\Models\Formation::where('code', 'DG')->value('id');
        $sDG = $this->makeStudent(['DG']);
        $sCM = $this->makeStudent(['CM']);
        $o = $this->offrePubliee(['formations' => [$dg]]);
        $this->assertTrue(JobOffer::visibleFor($sDG)->whereKey($o->id)->exists());
        $this->assertFalse(JobOffer::visibleFor($sCM)->whereKey($o->id)->exists());
    }

    public function test_ciblage_par_etudiant(): void
    {
        $this->seedBase();
        $cible = $this->makeStudent(['DG']);
        $autre = $this->makeStudent(['DG']);
        $o = $this->offrePubliee(['etudiants' => [$cible->id]]);
        $this->assertTrue(JobOffer::visibleFor($cible)->whereKey($o->id)->exists());
        $this->assertFalse(JobOffer::visibleFor($autre)->whereKey($o->id)->exists());
    }

    public function test_offre_brouillon_ou_expiree_invisible(): void
    {
        $this->seedBase();
        $s = $this->makeStudent(['DG']);
        $brouillon = $this->offrePubliee([], ['status' => 'brouillon']);
        $expiree = $this->offrePubliee([], ['expires_on' => now()->subDay()]);
        $this->assertFalse(JobOffer::visibleFor($s)->whereKey($brouillon->id)->exists());
        $this->assertFalse(JobOffer::visibleFor($s)->whereKey($expiree->id)->exists());
    }

    public function test_ladmin_cree_et_publie_une_offre_ciblee(): void
    {
        Notification::fake();
        $this->seedBase();
        $admin = $this->makeStaff('Super Administrateur');
        $cm = \App\Models\Formation::where('code', 'CM')->first();
        $sCM = $this->makeStudent(['CM']);
        $sDG = $this->makeStudent(['DG']);

        Livewire::actingAs($admin)->test(AdminOffres::class)
            ->call('nouvelle')
            ->set('title', 'Community manager')
            ->set('company', 'Agence K')
            ->set('contract_type', 'Stage')
            ->set('ciblage', 'formations')
            ->set('formationIds', [(string) $cm->id])
            ->call('enregistrer', true);

        $o = JobOffer::where('title', 'Community manager')->firstOrFail();
        $this->assertSame('publiee', $o->status);
        $this->assertSame([$cm->id], $o->targets->pluck('target_id')->all());
        Notification::assertSentTo($sCM->user, \App\Notifications\Avis::class);
        Notification::assertNotSentTo($sDG->user, \App\Notifications\Avis::class);
    }

    public function test_letudiant_postule_et_ladmin_est_notifie(): void
    {
        Notification::fake();
        Storage::fake('local');
        $this->seedBase();
        $admin = $this->makeStaff('Super Administrateur');
        $s = $this->makeStudent(['DG']);
        $s->update(['cv_path' => 'dossier/cv.pdf', 'cv_name' => 'cv.pdf']);
        $o = $this->offrePubliee();

        Livewire::actingAs($s->user)->test(EtudiantOffres::class)
            ->call('ouvrirPostuler', $o->id)
            ->set('message', 'Bonjour, je suis très intéressé par cette mission.')
            ->call('postuler', $o->id);

        $app = JobApplication::firstOrFail();
        $this->assertTrue($app->join_dossier_cv);
        $this->assertSame('envoyee', $app->status);
        Notification::assertSentTo($admin, \App\Notifications\Avis::class);
    }

    public function test_pas_de_double_candidature(): void
    {
        $this->seedBase();
        $s = $this->makeStudent(['DG']);
        $o = $this->offrePubliee();
        JobApplication::create(['job_offer_id' => $o->id, 'student_id' => $s->id, 'message' => 'déjà postulé']);
        Livewire::actingAs($s->user)->test(EtudiantOffres::class)->call('ouvrirPostuler', $o->id)->assertForbidden();
    }

    public function test_evolution_de_candidature_notifiee(): void
    {
        Notification::fake();
        $this->seedBase();
        $admin = $this->makeStaff('Super Administrateur');
        $s = $this->makeStudent(['DG']);
        $o = $this->offrePubliee();
        $app = JobApplication::create(['job_offer_id' => $o->id, 'student_id' => $s->id, 'message' => 'motivé']);

        Livewire::actingAs($admin)->test(AdminOffres::class)->call('statutCandidature', $app->id, 'retenue');
        $this->assertSame('retenue', $app->fresh()->status);
        Notification::assertSentTo($s->user, \App\Notifications\Avis::class);
    }

    public function test_cv_joint_telechargeable_par_admin_pas_par_un_autre_etudiant(): void
    {
        Storage::fake('local');
        $this->seedBase();
        $admin = $this->makeStaff('Super Administrateur');
        $s = $this->makeStudent(['DG']);
        $autre = $this->makeStudent(['DG']);
        $o = $this->offrePubliee();
        Storage::disk('local')->put('offres/cv-test.pdf', 'contenu');
        $app = JobApplication::create(['job_offer_id' => $o->id, 'student_id' => $s->id, 'message' => 'cv joint', 'cv_path' => 'offres/cv-test.pdf', 'cv_name' => 'cv.pdf']);

        $this->actingAs($admin)->get(route('fichier.candidature.offre', $app))->assertOk();
        $this->actingAs($s->user)->get(route('fichier.candidature.offre', $app))->assertOk();
        $this->actingAs($autre->user)->get(route('fichier.candidature.offre', $app))->assertForbidden();
    }
}
