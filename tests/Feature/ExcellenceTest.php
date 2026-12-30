<?php

namespace Tests\Feature;

use App\Livewire\Etudiant\Excellence as EspaceEtudiant;
use App\Livewire\Gestion\Excellence as Gestion;
use App\Models\Convention;
use App\Models\ExcellenceDossier;
use App\Models\Formation;
use App\Models\Promotion;
use App\Models\Student;
use App\Models\StudioGroupe;
use App\Models\StudioIntensif;
use App\Notifications\Avis;
use App\Services\ExcellenceService;
use App\Support\Excellence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ExcellenceTest extends TestCase
{
    use RefreshDatabase;

    private Formation $dg;

    private Promotion $promo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->travelTo('2027-03-01 09:00');
        $this->dg = Formation::firstWhere('code', 'DG');
        $this->promo = Promotion::where('status', 'en_cours')->first();
        $this->promo->update(['starts_on' => '2027-02-01', 'ends_on' => '2027-07-01']);
    }

    private function gestion($u = null)
    {
        return Livewire::actingAs($u ?? $this->makeStaff('Super Administrateur'))->test(Gestion::class)->set('formation', (string) $this->dg->id)->set('promotion', (string) $this->promo->id);
    }

    private function max(array $bareme, int $moins = 0): array
    {
        $n = array_map(fn ($c) => $c[1], $bareme);
        $n[array_key_first($n)] -= $moins;

        return $n;
    }

    public function test_repartition_automatique_et_placement_a_la_main(): void
    {
        $e = collect(range(1, 7))->map(fn () => $this->makeStudent(['DG']));
        $this->makeStudent(['CM']);
        $e[6]->update(['status' => 'suspendu']);
        $g = $this->gestion()->call('ouvrirRepartition')->set('f.taille', 3)->set('f.projet', 'Campagne')->call('repartir')->assertHasNoErrors();
        $this->assertSame([3, 3], StudioGroupe::withCount('membres')->pluck('membres_count')->all());
        $this->assertSame(1, $e[0]->user->notifications()->count());
        $g->call('ouvrirRepartition')->call('repartir')->assertHasErrors('repartition');

        $m = StudioGroupe::first()->membres()->with('student')->first();
        $autre = StudioGroupe::latest('id')->first();
        $g->call('placer', $m->student_id, $autre->id)->assertHasNoErrors();   // déplacement
        $this->assertSame([2, 4], StudioGroupe::withCount('membres')->pluck('membres_count')->all());
        $g->call('retirer', $autre->membres()->first()->id)->assertSee('1 étudiant(s) sans groupe');
        $autre->update(['status' => 'jury', 'jury_due_at' => now()->addDay()]);
        $g->call('retirer', $autre->membres()->first()->id)->assertHasErrors('groupe');
    }

    public function test_depot_controle_jury_et_note_calculee(): void
    {
        Storage::fake('local');
        [$a, $b] = [$this->makeStudent(['DG']), $this->makeStudent(['DG'])];
        app(ExcellenceService::class)->repartir($this->dg, $this->promo, 2, 'Affiche', null, null);
        $g = StudioGroupe::first();
        Livewire::actingAs($a->user)->test(EspaceEtudiant::class)->call('ouvrirDepot', $g->id)->call('deposer')->assertHasErrors(['fichier', 'part'])
            ->set('fichier', UploadedFile::fake()->create('projet.pdf', 50, 'application/pdf'))->set('part', 'J’ai dessiné le logo et la mise en page.')->call('deposer')->assertHasNoErrors();
        $this->actingAs($b->user)->get(route('fichier.studio', $g))->assertOk();
        $this->actingAs($this->makeStudent(['DG'])->user)->get(route('fichier.studio', $g))->assertForbidden();

        $page = $this->gestion()->call('ouvrirControle', $g->id)->call('controler', false)->assertHasErrors('f.retour')->call('controler', true)->assertHasNoErrors();
        $this->assertTrue($g->fresh()->jury_due_at->equalTo(now()->addHours(72)));
        [$ma, $mb] = [$g->membres()->firstWhere('student_id', $a->id), $g->membres()->firstWhere('student_id', $b->id)];
        $page->call('ouvrirJury', $g->id)->set('notes', $this->max(Excellence::STUDIO, 15))->set('perso.'.$ma->id, 60)->call('evaluer')->assertHasErrors('perso.'.$mb->id);
        $page->set('notes.concept', 26)->set('perso.'.$mb->id, 59)->call('evaluer')->assertHasErrors('notes.concept');
        $page->set('notes.concept', 10)->set('controles', array_fill_keys(array_keys(Excellence::CONTROLES), true))->call('evaluer')->assertHasNoErrors();
        $g->refresh();
        $this->assertSame([85, 75.0, true], [$g->noteProjet(), $ma->fresh()->note(), $ma->fresh()->valide()]);
        $this->assertSame([74.6, false], [$mb->fresh()->note(), $mb->fresh()->valide()]);   // part personnelle sous 60
        $this->assertTrue($g->presentable());
        $this->assertSame([$b->id], app(ExcellenceService::class)->aPlacer($this->dg->id, $this->promo->id)->pluck('id')->intersect([$a->id, $b->id])->values()->all());
        Livewire::actingAs($a->user)->test(EspaceEtudiant::class)->assertSee('75/100');
    }

    public function test_studio_intensif_programmation_report_brief_et_note(): void
    {
        $e = collect(range(1, 3))->map(fn () => $this->makeStudent(['DG']));
        $page = $this->gestion()->call('voir', 'intensif')->call('ouvrirProgrammation')->set('f.premier', '2027-03-05')->call('programmer')->assertHasErrors('premier');
        $page->set('f.premier', '2027-03-12')->set('f.heures', '09:00, 10:00')->call('programmer')->assertHasErrors('heures');
        $page->set('f.heures', '14:00, 09:00')->set('f.briefs', "Brief secret A\n---\nBrief secret B")->call('programmer')->assertHasNoErrors();
        $this->assertSame(['2027-03-12 09:00', '2027-03-12 14:00', '2027-03-13 09:00'], StudioIntensif::orderBy('ordre')->get()->map(fn ($p) => $p->starts_at->format('Y-m-d H:i'))->all());   // le samedi compte

        $p = StudioIntensif::with('student.user')->orderBy('ordre')->first();
        $lui = $p->student->user;
        $vue = fn () => Livewire::actingAs($lui)->test(EspaceEtudiant::class);
        $vue()->assertDontSee('Brief secret')->call('ouvrirReport', $p->id)->set('motif', 'Examen à l’université ce jour-là')->call('demanderReport')->assertHasNoErrors();
        $page->call('ouvrirDate', $p->id)->assertSee('Examen à l’université')->set('f.quand', '2027-03-04T09:00')->call('reporter')->assertHasErrors('f.quand')
            ->set('f.quand', '2027-03-20T09:00')->call('reporter')->assertHasNoErrors();
        $vue()->call('ouvrirReport', $p->id)->assertStatus(422);   // un seul report

        $this->travelTo('2027-03-20 09:10');
        $vue()->assertDontSee('Brief secret');
        $this->travelTo('2027-03-20 09:21');
        $vue()->assertSee('Brief secret');
        $page->call('ouvrirNotation', $p->id)->set('notes', $this->max(Excellence::INTENSIF, 25))->set('f.avis', 'Avis interne')->call('noter')->assertHasNoErrors();
        $this->assertSame(75, $p->fresh()->note());
        $vue()->assertSee('75/100')->assertDontSee('Avis interne');
    }

    public function test_certification_score_mention_et_decision_du_conseil(): void
    {
        $s = $this->makeStudent(['DG']);
        $svc = app(ExcellenceService::class);
        $frais = fn () => Student::with('user')->find($s->id);
        $this->assertArrayNotHasKey('Studio Intensif', $frais()->certificationChecks($this->dg));   // session non activée : rien ne change
        $this->promo->update(['excellence' => true]);
        $this->assertArrayHasKey('Studio Intensif', $frais()->certificationChecks($this->dg));
        $this->assertCount(8, $svc->bilan($frais(), $this->dg)['conditions']);

        app(\App\Services\PaymentService::class)->record($frais(), $s->totalDue(), 'Espèces');
        $projet = \App\Models\Project::create(['formation_id' => $this->dg->id, 'title' => 'TP', 'brief' => 'x', 'published' => true] + (\Illuminate\Support\Facades\Schema::hasColumn('projects', 'code') ? ['code' => 'TP1'] : []));
        $s->assignments()->create(['project_id' => $projet->id, 'status' => 'valide', 'due_on' => now()]);
        $se = \App\Models\Seance::create(['formation_id' => $this->dg->id, 'title' => 'Cours', 'starts_at' => now()->subDays(2), 'ends_at' => now()->subDays(2)->addHour(), 'mode' => 'virtuel']);
        $s->presences()->create(['seance_id' => $se->id, 'status' => 'present']);
        Convention::create(['student_id' => $s->id, 'formation_id' => $this->dg->id, 'number' => 'EVC-STG-2027-0001', 'status' => 'terminee', 'notation' => $this->max(Convention::BAREME, 20)]);
        $g = StudioGroupe::create(['formation_id' => $this->dg->id, 'promotion_id' => $this->promo->id, 'nom' => 'Groupe 1', 'status' => 'evalue', 'notes' => $this->max(Excellence::STUDIO)]);
        $g->membres()->create(['student_id' => $s->id, 'note_perso' => 100]);
        StudioIntensif::create(['student_id' => $s->id, 'formation_id' => $this->dg->id, 'starts_at' => now()->subDay(), 'status' => 'evalue', 'notes' => $this->max(Excellence::INTENSIF, 20)]);

        $page = $this->gestion()->call('voir', 'suivi')->call('ouvrirDossier', $s->id)->set('f.decision', 'certifie')->call('decider')->assertHasErrors('decision');
        $page->set('notes.ethique', 99)->call('enregistrerDossier')->assertHasErrors(['notes.ethique', 'notes.autonomie']);
        $page->set('notes', $this->max(Excellence::PROFESSIONNALISME))->set('perso', $this->max(Excellence::PORTFOLIO))->call('enregistrerDossier')->assertHasNoErrors();
        $b = $svc->bilan($frais(), $this->dg);
        // 80×25 + 100×20 + 100×20 + 80×15 + 100×10 + 100×10
        $this->assertSame([92.0, 'Mention Excellence', 'vert', true], [$b['score'], $b['mention'], $b['couleur'], $b['pret']]);
        $page->set('f.decision', 'differe')->call('decider')->assertHasErrors('motif')->set('f.decision', 'certifie')->call('decider')->assertHasNoErrors();
        $d = ExcellenceDossier::first();
        $this->assertSame(['certifie', 'Mention Excellence', 92.0], [$d->decision, $d->mention, $d->score]);
        $this->assertTrue($svc->bilan($frais(), $this->dg)['conditions'][7][1]);
        Livewire::actingAs($s->user)->test(EspaceEtudiant::class)->assertSee('92/100')->assertSee('Mention Excellence');
    }

    public function test_alertes_automatiques_et_perimetre_du_formateur(): void
    {
        $s = $this->makeStudent(['DG']);
        $this->artisan('evc:excellence')->expectsOutputToContain('0 alerte');   // session non activée
        $this->promo->update(['excellence' => true]);
        $this->artisan('evc:excellence')->expectsOutputToContain('1 alerte');   // acompte en retard : orange
        $this->artisan('evc:excellence')->expectsOutputToContain('0 alerte');
        StudioIntensif::create(['student_id' => $s->id, 'formation_id' => $this->dg->id, 'starts_at' => now()->subDay(), 'status' => 'evalue', 'notes' => $this->max(Excellence::INTENSIF, 25) + []]);
        StudioIntensif::first()->update(['notes' => ['technique' => 0, 'livrable' => 10, 'methode' => 10, 'brief' => 10, 'adaptation' => 10]]);
        $this->artisan('evc:excellence')->expectsOutputToContain('1 alerte');
        $this->assertSame('rouge', ExcellenceDossier::first()->couleur);
        $this->assertSame(['Votre certification est compromise', 'Point de vigilance'], $s->user->notifications()->get()->pluck('data.title')->sortDesc()->values()->all());
        $g = StudioGroupe::create(['formation_id' => $this->dg->id, 'promotion_id' => $this->promo->id, 'nom' => 'G', 'status' => 'jury', 'jury_due_at' => now()->addHours(5)]);
        $this->artisan('evc:excellence')->expectsOutputToContain('1 rappel(s) de jury');
        $this->artisan('evc:excellence')->expectsOutputToContain('0 rappel(s) de jury');

        $cm = $this->makeStaff('formateur', 'CM');
        Livewire::actingAs($cm)->test(Gestion::class)->set('formation', (string) $this->dg->id)->assertForbidden();
        Livewire::actingAs($cm)->test(Gestion::class)->call('ouvrirJury', $g->id)->assertForbidden();
        $dg = $this->makeStaff('formateur', 'DG');
        $this->actingAs($dg)->get(route('formateur.excellence'))->assertOk()->assertSee('Studio Creative');
        $this->gestion($dg)->call('voir', 'suivi')->call('ouvrirDossier', $s->id)->assertDontSee('Décision du conseil</h3>', false)->set('f.decision', 'non_eligible')->set('f.motif', 'x')->call('decider')->assertForbidden();
        $this->actingAs($this->makeStaff('Super Administrateur'))->get(route('admin.excellence'))->assertOk();
        $this->actingAs($this->makeStudent(['CM'])->user)->get(route('etudiant.excellence'))->assertOk();
        $this->promo->update(['excellence' => false]);
        $this->actingAs($this->makeStudent(['CM'])->user)->get(route('etudiant.excellence'))->assertNotFound();
    }
}
