<?php

namespace Tests\Feature;

use App\Livewire\Admin\WhatsappCentre;
use App\Models\{Campagne, Candidature, Contact, Seance, Setting, WhatsappMessage, WhatsappModele};
use App\Services\WhatsappApi;
use App\Support\{Publics, TarifsWhatsapp};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, DB, Http, Mail};
use Livewire\Livewire;
use Tests\TestCase;

class WhatsappTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->travelTo('2027-01-05 09:00:00');
        Http::preventStrayRequests();
    }

    private function connecter(string $f = '360dialog'): void
    {
        app(WhatsappApi::class)->regler(['fournisseur' => $f, 'cle' => 'cle-secrete', 'numero_id' => '111222333', 'compte_id' => '444555666', 'secret' => 'secret-appli', 'plafond' => 250]);
        WhatsappApi::jeton();
    }

    private function contacts(int $n): void
    {
        for ($i = 1; $i <= $n; $i++) {
            Contact::create(['email' => "c$i@example.test", 'name' => 'KONE AWA', 'phone' => '+22507000000'.sprintf('%02d', $i), 'origines' => ['programme'], 'formations' => ['DG']]);
        }
    }

    private function diffusion(): Campagne
    {
        $m = WhatsappModele::where('nom', 'evc_rentree_interesses')->first();
        $x = Campagne::create(['canal' => 'wa_auto', 'sujet' => 'Rentrée', 'message' => $m->corps, 'modele_id' => $m->id, 'publics' => ['programme'], 'programmee_le' => now()->subMinute()]);
        $x->destinataires(Publics::whatsapp(['programme']));

        return $x;
    }

    private function recu(string $id, string $texte, string $de = '2250700000001'): array
    {
        return ['entry' => [['changes' => [['field' => 'messages', 'value' => ['metadata' => ['phone_number_id' => '111222333'], 'contacts' => [['wa_id' => $de, 'profile' => ['name' => 'Awa']]], 'messages' => [['from' => $de, 'id' => $id, 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => $texte]]]]]]]]];
    }

    public function test_programmer_puis_valider_une_diffusion(): void
    {
        $this->contacts(3);
        $p = Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(WhatsappCentre::class)->assertSee('pas encore connecté');
        $p->call('programmer')->assertSet('fenetre', 'diffusion')->set('d.publics', ['programme'])->assertSee('3 personnes')->assertSee('41 FCFA')
            ->set('d.heure', '22:00')->call('enregistrerDiffusion')->assertHasErrors('d.heure')
            ->set('d.heure', '10:00')->call('enregistrerDiffusion')->assertHasNoErrors()->assertSee('À valider');
        $x = Campagne::where('canal', 'wa_auto')->first();
        $this->assertSame(3, $x->bilan()['attente']);
        $p->call('demanderValidation', $x->id)->call('valider')->assertHasErrors('valider');
        $this->connecter();
        $p->call('valider')->assertHasErrors('valider');   // modèle pas encore accepté
        $this->assertNull($x->fresh()->validee_le);
        $x->modele->update(['statut' => 'approuve']);
        $p->call('valider')->assertHasNoErrors()->assertSee('Programmée');
        $this->artisan('evc:whatsapp');   // pas encore l'heure
        $this->assertSame(0, WhatsappMessage::count());

        Http::fake(['waba-v2.360dialog.io/messages' => Http::sequence()->push(['messages' => [['id' => 'wamid.1']]])->push(['messages' => [['id' => 'wamid.2']]])->push(['error' => ['code' => 131026, 'message' => 'x']], 400)]);
        $this->travelTo('2027-01-06 10:01:00');
        $this->artisan('evc:whatsapp');
        $this->artisan('evc:whatsapp');
        Http::assertSentCount(3);
        Http::assertSent(fn ($r) => $r->hasHeader('D360-API-KEY', 'cle-secrete') && $r['to'] === '2250700000001' && $r['template']['name'] === $x->modele->nom && $r['template']['components'][0]['parameters'][0]['text'] === 'Kone Awa');
        $this->assertSame([2, 0, 1], [$x->bilan()['envoye'], $x->bilan()['attente'], $x->bilan()['echec']]);

        // Accusés : l'état ne recule pas ; puis une réponse.
        $url = '/myevc/webhooks/whatsapp/'.WhatsappApi::jeton();
        foreach (['read', 'delivered'] as $s) {
            $this->postJson($url, ['entry' => [['changes' => [['field' => 'messages', 'value' => ['statuses' => [['id' => 'wamid.1', 'status' => $s]]]]]]]])->assertOk();
        }
        $this->postJson($url, $this->recu('in.1', 'Oui, je veux le programme'))->assertOk();
        $this->postJson($url, $this->recu('in.1', 'Oui, je veux le programme'))->assertOk();
        $this->assertSame(['partis' => 2, 'livres' => 1, 'lus' => 1, 'echecs' => 1, 'reponses' => 1], $x->suivi());
        $p->call('aller', 'diffusions')->assertSee('ont répondu');
    }

    public function test_plafond_heures_refus_et_blocage_du_compte(): void
    {
        $this->contacts(4);
        $this->connecter();
        WhatsappModele::query()->update(['statut' => 'approuve']);
        $x = $this->diffusion();
        $this->artisan('evc:whatsapp');   // non validée : rien
        $x->update(['validee_le' => now()]);
        $this->travelTo('2027-01-05 21:00:00');
        $this->artisan('evc:whatsapp');   // trop tard le soir
        $this->assertSame(0, WhatsappMessage::count());

        $this->travelTo('2027-01-06 09:00:00');
        Setting::put('wa_plafond', '2');
        WhatsappApi::stop('2250700000001');
        $i = 0;
        Http::fake(function () use (&$i) { return Http::response(['messages' => [['id' => 'w'.(++$i)]]]); });
        $this->artisan('evc:whatsapp');
        $this->artisan('evc:whatsapp');
        $this->artisan('evc:whatsapp');
        $this->assertSame(2, $i);
        $this->assertSame([2, 1, 1], [$x->bilan()['envoye'], $x->bilan()['exclu'], $x->bilan()['attente']]);
        $this->assertSame(3, Publics::whatsapp(['programme'])->count());
    }

    public function test_un_compte_bloque_arrete_la_diffusion_sans_perdre_personne(): void
    {
        $this->contacts(2);
        $this->connecter();
        WhatsappModele::query()->update(['statut' => 'approuve']);
        $x = $this->diffusion();
        $x->update(['validee_le' => now()]);
        $admin = $this->makeStaff('Super Administrateur');
        Http::fake(['*' => Http::sequence()->push(['error' => ['code' => 130429, 'message' => 'rate']], 429)->push(['error' => ['code' => 131042, 'message' => 'pay']], 400)]);
        $this->artisan('evc:whatsapp');
        $this->assertNull($x->fresh()->stopped_at);   // cadence : simple pause
        $this->assertTrue(Cache::has('whatsapp-pause'));
        $this->travel(61)->minutes();
        $this->artisan('evc:whatsapp');
        $this->assertStringContainsString('moyen de paiement', $x->fresh()->arret_motif);
        $this->assertSame([2, 0], [$x->bilan()['attente'], WhatsappMessage::count()]);
        $this->assertSame(1, $admin->notifications()->count());
        Livewire::actingAs($admin)->test(WhatsappCentre::class)->assertSee('Arrêtée')->call('basculer', $x->id)->assertSee('En cours');
    }

    public function test_reponses_stop_et_conversation(): void
    {
        $this->connecter('meta');
        $admin = $this->makeStaff('Super Administrateur');
        $url = '/myevc/webhooks/whatsapp/'.WhatsappApi::jeton();
        $this->get($url.'?hub.mode=subscribe&hub.challenge=4321&hub.verify_token='.WhatsappApi::jeton())->assertOk()->assertSee('4321');
        $this->get($url.'?hub.mode=subscribe&hub.challenge=4321&hub.verify_token=faux')->assertForbidden();
        $poster = fn (array $c, ?string $s = null, ?string $u = null) => $this->call('POST', $u ?? $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => $s ?? 'sha256='.hash_hmac('sha256', json_encode($c), 'secret-appli')], json_encode($c));
        $poster($this->recu('a', 'Bonjour'), 'sha256=faux')->assertUnauthorized();
        $poster($this->recu('a', 'Bonjour'), null, '/myevc/webhooks/whatsapp/faux')->assertUnauthorized();
        $this->assertSame(0, WhatsappMessage::count());
        $poster($this->recu('a', '<b>Bonjour</b>'))->assertOk();
        $autre = $this->recu('z', 'Autre société');
        $autre['entry'][0]['changes'][0]['value']['metadata']['phone_number_id'] = '999';
        $poster($autre)->assertOk();
        $this->assertSame([1, 1], [WhatsappMessage::nonLus(), $admin->notifications()->count()]);

        Http::fake(['graph.facebook.com/v25.0/111222333/messages' => Http::response(['messages' => [['id' => 'rep']]])]);
        $p = Livewire::actingAs($admin)->test(WhatsappCentre::class)->call('aller', 'conversations')->call('ouvrir', '2250700000001')->assertSeeHtml('&lt;b&gt;Bonjour')->assertDontSee('Autre société')
            ->set('reponse', 'Bonjour Awa !')->call('repondre')->assertHasNoErrors()->assertSee('Bonjour Awa !');
        $this->assertSame(0, WhatsappMessage::nonLus());
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer cle-secrete') && $r['text']['body'] === 'Bonjour Awa !');
        $poster($this->recu('b', 'Stop.'))->assertOk();
        $this->assertTrue(WhatsappApi::refuse('2250700000001'));
        $poster($this->recu('c', 'Je voudrais un stop motion', '2250700000009'))->assertOk();
        $this->assertFalse(WhatsappApi::refuse('2250700000009'));
        $this->travel(25)->hours();
        $p->set('reponse', 'Trop tard')->call('repondre')->assertHasErrors('reponse');
        WhatsappModele::query()->update(['statut' => 'approuve']);
        $p->set('modeleReponse', (string) WhatsappModele::whereNull('usage')->value('id'))->call('envoyerModele');
        Http::assertSentCount(1);   // STOP respecté
    }

    public function test_modeles_soumission_et_modification(): void
    {
        $admin = $this->makeStaff('Super Administrateur');
        $m = WhatsappModele::where('usage', 'solde')->first();
        $this->assertStringContainsString('Il reste {{2}} à régler', $m->corpsMeta());
        $this->connecter('meta');
        Http::fake(['graph.facebook.com/v25.0/444555666/message_templates*' => Http::sequence()->push(['id' => '1', 'status' => 'PENDING'])->push(['data' => [['name' => $m->nom, 'language' => 'fr', 'status' => 'APPROVED', 'category' => 'UTILITY']]])]);
        $p = Livewire::actingAs($admin)->test(WhatsappCentre::class)->call('aller', 'modeles')->call('basculerAuto', $m->id);
        $this->assertFalse($m->fresh()->actif);
        $p->call('soumettre', $m->id);
        $this->assertSame('attente', $m->fresh()->statut);
        Http::assertSent(fn ($r) => count($r['components'][0]['example']['body_text'][0]) === 4);
        $p->call('actualiserModeles');
        $this->assertTrue($m->fresh()->pret());
        $p->call('basculerAuto', $m->id);
        $this->assertTrue($m->fresh()->actif);
        $p->call('modifierModele', $m->id)->set('m.corps', 'Bonjour {nom}, il reste {cours} à payer cette semaine.')->call('enregistrerModele')->assertHasErrors('m.corps')
            ->set('m.corps', 'Bonjour {nom}, il reste à payer {montant}')->call('enregistrerModele')->assertHasErrors('m.corps')
            ->set('m.corps', 'Bonjour {nom}, il reste {montant} à payer.')->call('enregistrerModele')->assertHasNoErrors();
        $this->assertSame(['evc_rappel_solde_v2', 'brouillon'], [$m->fresh()->nom, $m->fresh()->statut]);
        $p->call('modifierModele')->set('m.titre', 'Portes ouvertes')->set('m.corps', 'Bonjour {nom}, venez samedi à nos portes ouvertes.')->call('enregistrerModele')->assertHasErrors('m.corps')
            ->set('m.corps', 'Bonjour {nom}, venez samedi. Répondez STOP pour ne plus recevoir nos messages.')->call('enregistrerModele')->assertHasNoErrors()->assertSee('Portes ouvertes');
    }

    public function test_relances_automatiques_une_seule_fois(): void
    {
        Mail::fake();
        \Illuminate\Support\Facades\Notification::fake();
        $s = $this->makeStudent(['DG']);
        $s->user->update(['phone' => '+2250700000011']);
        $this->artisan('evc:relances')->assertSuccessful();   // éteinte : aucun appel
        $this->connecter();
        WhatsappModele::whereNotNull('usage')->update(['statut' => 'approuve', 'actif' => true]);
        $s->schedules()->update(['reminded_at' => null]);
        Seance::create(['formation_id' => $s->formations->first()->id, 'title' => 'Couleur', 'mode' => 'virtuel', 'starts_at' => now()->addDay()->setTime(18, 0), 'ends_at' => now()->addDay()->setTime(20, 0)]);
        $i = 0;
        Http::fake(function () use (&$i) { return Http::response(['messages' => [['id' => 'w'.(++$i)]]]); });
        $this->artisan('evc:relances')->assertSuccessful();
        $s->schedules()->update(['reminded_at' => null]);
        $this->artisan('evc:relances')->assertSuccessful();
        $this->assertSame(2, $i);
        $this->assertStringContainsString('Couleur, 18h00', WhatsappMessage::where('cle', 'like', 'seance:%')->value('corps'));
        $this->assertSame(1, \App\Models\AuditLog::where('action', 'like', '%WhatsApp automatique')->count());
    }

    public function test_connexion_reservee_et_cles_jamais_affichees(): void
    {
        Http::fake(['*' => Http::response(['waba_templates' => []])]);
        $p = Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(WhatsappCentre::class)->call('aller', 'connexion')->assertSee('2250717258602')->set('c.fournisseur', '360dialog')
            ->call('connecter')->assertHasErrors('c.cle')->set('c.cle', 'ma-cle-privee')->call('connecter')->assertHasNoErrors()->assertSee('WhatsApp est connecté')->assertDontSee('ma-cle-privee');
        $this->assertStringNotContainsString('ma-cle-privee', (string) DB::table('settings')->where('key', 'wa_cle')->value('value'));
        $this->assertSame('', $p->get('c.cle'));
        $p->call('deconnecter');
        $this->assertFalse(app(WhatsappApi::class)->connecte());
        Livewire::actingAs($this->makeStaff('formateur', 'DG'))->test(WhatsappCentre::class)->assertForbidden();
        $this->assertSame([14, 52], [TarifsWhatsapp::fcfa(['2250700000001'], 'MARKETING'), TarifsWhatsapp::fcfa(['33605668823'], 'MARKETING')]);
    }

    public function test_la_reception_se_regle_chez_meta_sans_copie(): void
    {
        $this->connecter('meta');
        $ok = false;
        Http::fake(function ($r) use (&$ok) {
            return match (true) {
                str_contains($r->url(), '/app?') => Http::response(['id' => '999']),
                str_ends_with($r->url(), '/999/subscriptions') => $ok ? Http::response(['success' => true]) : Http::response(['error' => ['code' => 190, 'message' => 'Invalid']], 400),
                str_ends_with($r->url(), '/444555666/subscribed_apps') => Http::response(['success' => true]),
            };
        });
        $p = Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(WhatsappCentre::class)->call('aller', 'connexion')->assertSee('Activer la réception')
            ->call('brancher')->assertHasErrors('brancher')->assertSee('refuse la clé secrète');
        $this->assertNull(Setting::get('wa_branche'));
        $ok = true;
        $p->call('brancher')->assertHasNoErrors()->assertSee('Réception des réponses activée')->assertDontSee('secret-appli');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/999/subscriptions') && $r->hasHeader('Authorization', 'Bearer 999|secret-appli') && $r['verify_token'] === WhatsappApi::jeton() && str_ends_with($r['callback_url'], '/webhooks/whatsapp/'.WhatsappApi::jeton()));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/subscribed_apps') && $r->hasHeader('Authorization', 'Bearer cle-secrete'));
    }

    public function test_la_reception_est_reservee_aux_parametres(): void
    {
        $this->connecter('meta');
        Http::fake();
        $u = $this->makeStaff('Super Administrateur');
        $u->syncRoles([]);
        $u->givePermissionTo('admin.messages');
        Livewire::actingAs($u->fresh())->test(WhatsappCentre::class)->call('brancher')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_temoin_du_dernier_appel_de_meta(): void
    {
        $this->connecter('meta');
        Setting::put('wa_branche', now()->toDateTimeString());
        $page = fn () => Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(WhatsappCentre::class)->call('aller', 'connexion');
        $page()->assertSee('Meta n’a encore rien envoyé');
        $corps = json_encode(['entry' => []]);
        $envoi = fn ($jeton, $cle) => $this->call('POST', '/myevc/webhooks/whatsapp/'.$jeton, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $corps, $cle)], $corps);
        $envoi('inconnu', 'secret-appli')->assertUnauthorized();
        $this->assertNull(Cache::get(WhatsappApi::TEMOIN));
        $envoi(WhatsappApi::jeton(), 'autre')->assertUnauthorized();
        $page()->assertSee('refusé : la clé secrète');
        $envoi(WhatsappApi::jeton(), 'secret-appli')->assertOk();
        $page()->assertSee('accepté.');
    }
}
