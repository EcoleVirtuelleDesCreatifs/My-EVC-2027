<?php

namespace Tests\Feature;

use App\Livewire\Etudiant\Excellence as EspaceEtudiant;
use App\Livewire\Gestion\Excellence as Gestion;
use App\Livewire\Jury\Evaluation;
use App\Models\JuryMembre;
use App\Models\StudioEvaluation;
use App\Models\StudioGroupe;
use App\Notifications\JuryStudio;
use App\Support\Excellence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class JuryStudioTest extends TestCase
{
    use RefreshDatabase;

    public function test_du_depot_au_resultat_avec_un_jury_externe(): void
    {
        $this->seedBase();
        Storage::fake('local');
        Notification::fake();
        $s = $this->makeStudent(['DG']);
        $f = $s->formations->first();
        $g = StudioGroupe::create(['formation_id' => $f->id, 'promotion_id' => $s->promotion_id, 'nom' => 'Groupe 1', 'projet' => 'Affiche', 'status' => 'depose', 'depose_at' => now(), 'path' => 'studio/x.pdf', 'original_name' => 'x.pdf']);
        Storage::disk('local')->put('studio/x.pdf', 'contenu');
        $m = $g->membres()->create(['student_id' => $s->id]);
        $etudiant = fn () => Livewire::actingAs($s->user)->test(EspaceEtudiant::class);
        $etapes = fn () => array_column($g->fresh()->parcours(), 2);
        $etudiant()->assertSee('En cours d’analyse');
        $this->assertSame(['done', 'now', 'todo', 'todo', 'todo', 'todo', 'todo'], $etapes());

        // Enregistrement des jurés
        $page = Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(Gestion::class)->set('formation', (string) $f->id)->set('promotion', (string) $s->promotion_id)->call('voir', 'jury');
        foreach (['Awa Koné' => 'awa@jury.test', 'Yao Kouadio' => 'YAO@jury.test'] as $nom => $mail) {
            $page->call('ouvrirJure')->set('f.nom', $nom)->set('f.email', $mail)->call('enregistrerJure')->assertHasNoErrors();
        }
        $page->call('ouvrirJure')->set('f.nom', 'X')->set('f.email', 'yao@jury.test')->call('enregistrerJure')->assertHasErrors('f.email')->assertSee('Awa Koné');
        JuryMembre::create(['nom' => 'Autre', 'email' => 'cm@jury.test', 'formation_id' => \App\Models\Formation::firstWhere('code', 'CM')->id]);

        // Envoi automatique aux jurés de la formation
        $page->call('voir', 'studio')->call('ouvrirControle', $g->id)->assertSee('awa@jury.test')->assertDontSee('cm@jury.test')->call('controler', true)->assertHasNoErrors();
        Notification::assertSentOnDemandTimes(JuryStudio::class, 2);
        $this->assertSame(2, StudioEvaluation::whereNotNull('envoye_at')->count());
        $this->assertSame('now', $etapes()[3]);
        $etudiant()->assertSee('Reçu par le jury')->assertSee('0 sur 2')->assertDontSee('Awa Koné');
        [$a, $b] = StudioEvaluation::orderBy('id')->get()->all();

        // Lien privé, sans compte
        auth()->logout();
        $this->get(route('jury.evaluation', $a))->assertForbidden();
        $this->get($a->lien())->assertOk()->assertSee('Confirmer la réception');
        $this->assertNull($a->fresh()->recu_at);   // ouvrir ne suffit pas
        $this->get(str_replace('/jury/'.$a->id, '/jury/'.$b->id, $a->lien()))->assertForbidden();
        $this->get($a->lien('jury.fichier'))->assertOk();
        $jure = Livewire::test(Evaluation::class, ['evaluation' => $a])->call('envoyer')->assertStatus(422);
        $jure = Livewire::test(Evaluation::class, ['evaluation' => $a])->call('confirmer')->assertSee('Votre évaluation');
        $this->assertSame('now', $etapes()[4]);
        $note = fn (int $concept) => ['concept' => $concept, 'technique' => 20, 'brief' => 20, 'argumentation' => 20, 'conformite' => 10];
        $jure->set('notes', $note(26))->call('envoyer')->assertHasErrors(['notes.concept', 'perso.'.$m->id]);
        $jure->set('notes', $note(20))->set('perso.'.$m->id, 80)->set('avis', 'Très bon concept.')->call('envoyer')->assertHasNoErrors()->assertSee('votre évaluation est enregistrée');
        Livewire::test(Evaluation::class, ['evaluation' => $b])->call('confirmer')->set('notes', $note(10))->set('perso.'.$m->id, 70)->call('envoyer')->assertHasNoErrors();
        $this->get($a->lien('jury.fichier'))->assertForbidden();
        $this->assertSame('now', $etapes()[5]);
        $etudiant()->assertDontSee('Très bon concept');

        // Délibération : moyenne préremplie, publiée par l'équipe
        $page->call('ouvrirJury', $g->id)->assertSee('2 note(s) rendue(s) sur 2')->assertSet('notes.concept', 15)->assertSet('perso.'.$m->id, 75)->call('evaluer')->assertHasNoErrors();
        $this->assertSame([85, 81.0], [$g->fresh()->noteProjet(), $m->fresh()->note()]);
        $this->assertSame(array_fill(0, 7, 'done'), $etapes());
        $etudiant()->assertSee('81/100')->assertSee('Très bon concept')->assertDontSee('Awa Koné');
    }

    public function test_desistement_rappel_unique_et_droits(): void
    {
        $this->seedBase();
        Notification::fake();
        $s = $this->makeStudent(['DG']);
        $f = $s->formations->first();
        $g = StudioGroupe::create(['formation_id' => $f->id, 'promotion_id' => $s->promotion_id, 'nom' => 'Groupe 1', 'status' => 'jury', 'jury_at' => now(), 'jury_due_at' => now()->addHours(72)]);
        $g->membres()->create(['student_id' => $s->id]);
        [$j1, $j2] = [JuryMembre::create(['nom' => 'A', 'email' => 'a@jury.test']), JuryMembre::create(['nom' => 'B', 'email' => 'b@jury.test'])];
        $page = Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(Gestion::class)->set('formation', (string) $f->id)->set('promotion', (string) $s->promotion_id);
        $page->call('ajouterJure', $g->id, $j1->id)->call('ajouterJure', $g->id, $j2->id);
        Livewire::test(Evaluation::class, ['evaluation' => StudioEvaluation::first()])->set('motif', 'Je connais un étudiant')->call('decliner')->assertSee('désistement est enregistré');
        $this->artisan('evc:excellence')->expectsOutputToContain('0 rappel(s) aux jurés');
        $this->travel(60)->hours();
        $this->artisan('evc:excellence')->expectsOutputToContain('1 rappel(s) aux jurés');   // pas celui qui s'est désisté
        $this->artisan('evc:excellence')->expectsOutputToContain('0 rappel(s) aux jurés');
        $page->call('supprimerJure', $j1->id);
        $this->assertFalse($j1->fresh()->actif);
        Livewire::actingAs($this->makeStaff('formateur', 'DG'))->test(Gestion::class)->call('voir', 'jury')->assertSet('vue', 'studio')->call('ouvrirJure')->assertForbidden();
    }
}
