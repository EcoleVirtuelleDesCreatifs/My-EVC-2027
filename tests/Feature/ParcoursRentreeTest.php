<?php

namespace Tests\Feature;

use App\Livewire\Admin\CandidatureFiche;
use App\Livewire\Etudiant\ProjetDetail;
use App\Models\Assignment;
use App\Models\Candidature;
use App\Models\Formation;
use App\Models\Payment;
use App\Models\Project;
use App\Models\Promotion;
use App\Notifications\CompteActive;
use App\Services\SaopQuestionnaire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Parcours entier d'un étudiant : préinscription, test, versement, compte, connexion, projets. */
class ParcoursRentreeTest extends TestCase
{
    use RefreshDatabase;

    public function test_de_la_preinscription_au_deuxieme_projet(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Notification::fake();
        $this->seedBase();
        $f = Formation::where('code', 'DG')->firstOrFail();
        Project::where('formation_id', $f->id)->delete();
        foreach ([1, 2] as $n) {
            Project::create(['formation_id' => $f->id, 'title' => "PS-0$n — Projet $n", 'brief' => 'Brief', 'published' => true]);
        }
        $admin = $this->makeStaff('Super Administrateur');
        $formateur = $this->makeStaff('formateur', 'DG');

        // 1. Préinscription sur le site public
        $envoi = fn () => $this->post('/preinscription', ['answers' => ['Nom' => ['Koné'], 'Prénoms' => ['Awa'], 'E-mail' => ['Awa.Kone@example.test'], 'Téléphone' => ['+2250700000000'],
            'Pays' => ["Côte d'Ivoire"], 'Ville' => ['Abidjan'], 'Commune' => ['Cocody'], 'Genre' => ['Femme'], 'Formations' => ['design'],
            'Date souhaitée d’inscription et de paiement' => [now()->toDateString()]], 'fichiers' => ['Photo' => [UploadedFile::fake()->image('p.jpg', 400, 400)]]], ['Accept' => 'application/json']);
        $r = $envoi()->assertOk();
        $c = Candidature::where('reference', $r->json('reference'))->sole();
        $this->get($r->json('suivi'))->assertOk()->assertSee($c->reference);

        // 2. Éligibilité, puis test en ligne
        Livewire::actingAs($admin)->test(CandidatureFiche::class, ['candidature' => $c])->call('etape', 'eligible');
        auth()->logout();
        $url = $c->fresh()->saopUrl();
        $this->postJson($url, ['action' => 'start'])->assertOk();
        $this->postJson($url, ['action' => 'submit', 'answers' => array_map(fn () => 'Ma réponse', SaopQuestionnaire::QUESTIONS)])->assertOk()->assertJsonPath('closed', true);
        Livewire::actingAs($admin)->test(CandidatureFiche::class, ['candidature' => $c->fresh()])->call('etape', 'test');
        $this->assertSame('test', $c->fresh()->stage);

        // 3. Premier versement et activation du compte
        Livewire::actingAs($admin)->test(CandidatureFiche::class, ['candidature' => $c->fresh()])->call('etape', 'paiement')
            ->set('premier', ['amount' => 95000, 'method' => 'Wave', 'paid_on' => now()->toDateString(), 'transaction_ref' => 'W1'])->call('confirmerPremierVersement')->assertHasNoErrors()
            ->set('promotion', Promotion::current()->id)->call('confirmerActivation')->assertRedirect();
        $s = $c->fresh()->student;
        $this->assertSame(95000, (int) Payment::where('student_id', $s->id)->sum('amount'));
        $this->assertTrue($s->formations->contains('code', 'DG'));
        $this->assertNotNull($s->user->avatar_path);

        // 4. L'étudiant crée son mot de passe avec le lien reçu, se connecte et ouvre ses pages
        $lien = null;
        Notification::assertSentTo($s->user, CompteActive::class, function ($n) use ($s, &$lien) {
            preg_match('#href="([^"]*reinitialiser[^"]*|[^"]*activ[^"]*)"#', (string) $n->toMail($s->user)->render(), $m);
            $lien = html_entity_decode($m[1] ?? '');

            return true;
        });
        auth()->logout();
        $this->get($lien)->assertOk();
        parse_str((string) parse_url($lien, PHP_URL_QUERY), $q);
        $jeton = basename((string) parse_url($lien, PHP_URL_PATH));
        $passe = 'Rentree'.random_int(10000, 99999);
        $this->post(route('password.update'), ['token' => $jeton, 'email' => $q['email'], 'activation' => 1, 'password' => $passe, 'password_confirmation' => $passe])->assertSessionHasNoErrors();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check($passe, $s->user->fresh()->password));
        $this->actingAs($s->user->fresh());
        foreach (['accueil', 'projets', 'paiements', 'offres'] as $page) {
            $this->get(route('etudiant.'.$page))->assertOk();
        }

        // 5. Premier projet reçu, rendu, corrigé ; le deuxième arrive seul une heure plus tard
        $a = Assignment::where('student_id', $s->id)->sole();
        $this->get(route('etudiant.projet', $a))->assertOk();
        Livewire::actingAs($s->user)->test(ProjetDetail::class, ['assignment' => $a])->call('demarrer')
            ->set('fichiers', [UploadedFile::fake()->create('logo.pdf', 200, 'application/pdf')])->call('deposer')->assertHasNoErrors();
        $this->assertSame('soumis', $a->fresh()->status);
        Livewire::actingAs($formateur)->test(\App\Livewire\Formateur\Corrections::class)->call('ouvrirCorrection', $a->id)->set('appreciation', 'Excellent')->call('valider')->assertHasNoErrors();
        $this->assertSame('valide', $a->fresh()->status);
        $this->travel(61)->minutes();
        $this->artisan('evc:projets-auto')->assertSuccessful();
        $this->assertSame(2, Assignment::where('student_id', $s->id)->count());

        // 6. Son adresse e-mail ne peut plus servir à une autre candidature
        auth()->logout();
        $envoi()->assertUnprocessable()->assertJsonValidationErrors('answers.E-mail.0');
        $this->assertSame(1, Candidature::count());
    }
}
