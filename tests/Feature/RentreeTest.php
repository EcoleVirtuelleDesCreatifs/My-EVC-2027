<?php

namespace Tests\Feature;

use App\Models\Candidature;
use App\Models\Formation;
use App\Models\News;
use App\Models\Payment;
use App\Models\Promotion;
use App\Models\Seance;
use App\Models\Setting;
use App\Models\User;
use App\Services\AdmissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

/** Diagnostic d'avant rentrée (janvier 2027) : incidents d'e-mail, doubles envois, droits et référencement. */
class RentreeTest extends TestCase
{
    use RefreshDatabase;

    private function panneMail(?string $seul = null): void
    {
        Event::listen(MessageSending::class, function ($e) use ($seul) {
            if (! $seul || collect($e->message->getTo())->contains(fn ($a) => $a->getAddress() === $seul)) {
                throw new TransportException('Serveur d’e-mail indisponible');
            }
        });
    }

    private function candidat(string $ref, string $email): Candidature
    {
        return Candidature::create(['reference' => $ref, 'first_name' => 'Awa', 'last_name' => 'Koné', 'email' => $email, 'phone' => '0102030405', 'formations' => ['DG'], 'stage' => 'eligible', 'answers' => []]);
    }

    public function test_un_versement_reste_un_succes_quand_l_email_echoue(): void
    {
        $this->seedBase();
        $s = $this->makeStudent(['DG']);
        $this->panneMail();
        Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(\App\Livewire\Admin\Finances::class)->call('nouveau', $s->id)
            ->set('montant', 20000)->set('methode', 'Wave')->set('reference', 'X1')->call('enregistrer')->assertHasNoErrors()->assertSet('form', false);
        $this->assertSame(1, Payment::count());
    }

    public function test_activation_sans_email_et_adresse_de_l_equipe(): void
    {
        $this->seedBase();
        $promo = Promotion::where('status', 'en_cours')->first();
        $finance = $this->makeStaff('Responsable financier');
        try {
            app(AdmissionService::class)->activate($this->candidat('PRE-2027-0900', $finance->email), $promo);
            $this->fail('Activation acceptée');
        } catch (ValidationException) {
        }
        $this->assertTrue(User::find($finance->id)->hasRole('Responsable financier'));
        $this->assertNull($finance->fresh()->student);
        $eleve = $this->makeStudent(['DG']);   // ancien dossier d'une autre personne avec l'adresse d'un étudiant
        $avant = $eleve->enrollments()->count();
        try {
            app(AdmissionService::class)->activate($this->candidat('PRE-2027-0902', $eleve->user->email), $promo);
            $this->fail('Deux personnes dans le même compte');
        } catch (ValidationException) {
        }
        $this->assertSame($avant, $eleve->enrollments()->count());

        $this->panneMail();
        $svc = app(AdmissionService::class);
        $this->assertNotNull($svc->activate($this->candidat('PRE-2027-0901', 'c@example.test'), $promo)->matricule);
        $this->assertFalse($svc->mailEnvoye);
    }

    public function test_preinscription_equipe_prevenue_et_double_envoi_ignore(): void
    {
        Storage::fake('local');
        $this->seedBase();
        $admin = $this->makeStaff('Super Administrateur');
        $this->panneMail('mauvais@example.test');
        $poster = fn (string $nom = 'Koné', string $mail = 'mauvais@example.test') => $this->post('/preinscription', ['answers' => ['Nom' => [$nom], 'Prénoms' => ['Awa'], 'E-mail' => [$mail], 'Téléphone' => ['0102'],
            'Formations' => ['design'], 'Date souhaitée d’inscription et de paiement' => [now()->toDateString()]], 'fichiers' => ['Photo' => [UploadedFile::fake()->image('p.jpg')]]], ['Accept' => 'application/json']);
        $envoi = fn () => $poster()->assertOk()->json('reference');
        $ref = $envoi();
        $this->assertSame(1, $admin->notifications()->count());
        $this->assertSame($ref, $envoi());
        $this->assertSame(1, Candidature::count());
        // Une adresse e-mail = une personne : dossier en cours ou compte existant, même en majuscules.
        $poster('Autre')->assertUnprocessable()->assertJsonValidationErrors('answers.E-mail.0');
        $eleve = $this->makeStudent(['DG']);
        $poster('Autre', strtoupper($eleve->user->email))->assertUnprocessable();
        $this->assertSame(1, Candidature::count());
        $poster('Autre', 'libre@example.test')->assertOk();
        Candidature::where('reference', $ref)->update(['stage' => 'refusee']);   // un candidat refusé peut se représenter
        $poster('Koné bis')->assertOk();
        foreach (range(1, 9) as $i) {   // les compteurs des formulaires sont séparés
            $this->postJson('/newsletter', ['email' => "u$i@example.test"])->assertOk();
        }
    }

    public function test_l_administration_fait_l_appel(): void
    {
        $this->seedBase();
        $x = Seance::create(['formation_id' => Formation::first()->id, 'title' => 'Cours', 'starts_at' => now()->subMinutes(5), 'ends_at' => now()->addHour(), 'mode' => 'virtuel']);
        $this->actingAs($this->makeStaff('Responsable pédagogique'))->get(route('admin.seances'))->assertOk()->assertSee(route('admin.appel', $x), false);
        $this->get(route('admin.appel', $x))->assertOk()->assertSee('Administration');
        $this->actingAs($this->makeStaff('Responsable financier'))->get(route('admin.appel', $x))->assertForbidden();
        $this->actingAs($this->makeStudent()->user)->get(route('admin.appel', $x))->assertForbidden();
    }

    public function test_articles_flux_robots_et_moteurs(): void
    {
        $this->seedBase();
        $n = News::published()->first();
        $xml = $this->get('/actualites/flux.xml')->assertOk()->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8')->getContent();
        $this->assertSame(min(30, News::published()->count()), simplexml_load_string($xml)->channel->item->count());
        $this->get('/actualites/'.$n->slug)->assertOk()->assertSee('max-image-preview:large', false)->assertSee('/actualites/flux.xml', false);
        $this->get('/candidature/suivi')->assertOk()->assertSee('content="noindex"', false);

        Http::fake(['api.indexnow.org/*' => Http::sequence()->push('', 500)->push('', 200)]);
        $this->artisan('evc:articles-moteurs')->assertOk();
        $this->assertNull(Setting::get('articles_signales_le'));
        $this->artisan('evc:articles-moteurs')->assertOk();
        $this->travel(1)->minutes();
        $this->artisan('evc:articles-moteurs')->assertOk();   // rien de nouveau : aucun appel
        Http::assertSentCount(2);
    }

    public function test_offres_publiques_sans_les_offres_personnelles(): void
    {
        $this->seedBase();
        $this->get('/offres-emploi')->assertOk()->assertSee('content="noindex"', false);
        $base = ['contract_type' => 'CDI', 'status' => 'publiee', 'published_at' => now(), 'description' => 'Texte complet confidentiel'];
        \App\Models\JobOffer::create(['title' => 'Graphiste Cocody'] + $base);
        \App\Models\JobOffer::create(['title' => 'Offre dépassée', 'expires_on' => now()->subDay()] + $base);
        \App\Models\JobOffer::create(['title' => 'Offre en brouillon', 'status' => 'brouillon'] + $base);
        $perso = \App\Models\JobOffer::create(['title' => 'Offre personnelle'] + $base);
        $perso->targets()->create(['target_type' => 'student', 'target_id' => $this->makeStudent(['DG'])->id]);
        $this->get('/offres-emploi')->assertOk()->assertSee('Graphiste Cocody')->assertDontSee('Offre dépassée')->assertDontSee('Offre en brouillon')
            ->assertDontSee('Offre personnelle')->assertDontSee('Texte complet confidentiel')->assertDontSee('content="noindex"', false);
        $this->get('/sitemap.xml')->assertOk()->assertSee('/offres-emploi');
    }

    public function test_tableau_de_bord_sans_lien_interdit_vers_les_versements(): void
    {
        $this->seedBase();
        $this->actingAs($this->makeStaff('Responsable pédagogique'))->get(route('admin.dashboard'))->assertOk()->assertDontSee('vue=versements', false);
        $this->actingAs($this->makeStaff('Super Administrateur'))->get(route('admin.dashboard'))->assertOk()->assertSee('vue=versements', false);
    }
}
