<?php

namespace Tests\Feature;

use App\Livewire\Admin\Parametres;
use App\Livewire\Etudiant\Bibliotheque;
use App\Livewire\Etudiant\PaiementRetour;
use App\Livewire\Etudiant\Paiements;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Models\Resource;
use App\Models\ResourcePurchase;
use App\Models\Setting;
use App\Models\Student;
use App\Services\XpayeClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** Paiement en ligne XPaye : rien n'est enregistré sans confirmation relue chez XPaye, et jamais deux fois. */
class PaiementEnLigneTest extends TestCase
{
    use RefreshDatabase;

    private const CLE = 'xp_live_sk_abcdefgh12345678';

    private array $etat = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        Notification::fake();
        Http::preventStrayRequests();
        XpayeClient::ranger('xpaye_cle', self::CLE);
        XpayeClient::ranger('xpaye_webhook', 'whsec_secret12345');
        Http::fake(function (Request $r) {
            if (str_ends_with($r->url(), '/checkout/sessions')) {
                $id = 'pay_'.substr($r['merchant_reference'], -8);
                $this->etat = ['id' => $id, 'object' => 'payment', 'livemode' => str_contains($r->url(), '//api-v2.'), 'status' => 'created', 'amount' => $r['amount'], 'currency' => $r['currency'],
                    'fee_amount' => 100, 'payment_method' => 'wave_ci', 'merchant_reference' => $r['merchant_reference'], 'operator_reference' => null, 'failure_message' => null];

                return Http::response(['object' => 'checkout_session', 'payment' => $this->etat, 'checkout_url' => 'https://pay-v2.xpaye.africa/c/'.$id, 'expires_at' => now()->addMinutes(15)->toIso8601String()], 201);
            }

            return str_contains($r->url(), '/payments/') ? Http::response($this->etat) : Http::response(['error' => ['code' => 'scope_missing']], 403);
        });
    }

    private function webhook(?string $id = null, ?string $secret = null, ?int $t = null)
    {
        $corps = json_encode(['id' => 'evt_1', 'type' => 'payment.succeeded', 'data' => ['object' => ['id' => $id ?? $this->etat['id'], 'status' => 'succeeded']]]);
        $t ??= time();

        return $this->call('POST', route('webhook.xpaye'), [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_XPAYE_SIGNATURE' => "t=$t,v1=".hash_hmac('sha256', "$t.$corps", $secret ?? 'whsec_secret12345')], $corps);
    }

    private function payer(Student $s, int $montant = 10000): OnlinePayment
    {
        Livewire::actingAs($s->user)->test(Paiements::class)->assertSee('Payer en ligne')->set('montant', $montant)->call('payerEnLigne')->assertHasNoErrors()->assertRedirect('https://pay-v2.xpaye.africa/c/'.$this->etat['id']);

        return OnlinePayment::latest('id')->first();
    }

    public function test_formation_payee_puis_confirmee_une_seule_fois(): void
    {
        $s = $this->makeStudent();
        $solde = $s->balance();
        $x = $this->payer($s);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === 'https://api-v2.xpaye.africa/v1/checkout/sessions' && $r->hasHeader('Authorization', 'Bearer '.self::CLE)
            && $r->hasHeader('Idempotency-Key', $x->reference) && $r['currency'] === 'XOF' && $r['amount'] === 10000 && ! str_contains(strtolower($r['merchant_reference']), 'test'));

        // Retour sans avoir payé, ou webhook annonçant une réussite que XPaye ne confirme pas : rien n'est enregistré
        Livewire::actingAs($s->user)->test(PaiementRetour::class, ['paiement' => $x])->assertSee('Confirmation en attente');
        $this->webhook()->assertOk();
        $this->assertSame(0, Payment::count());

        $this->etat['status'] = 'succeeded';
        $this->webhook()->assertOk();
        $this->webhook()->assertOk();
        Livewire::actingAs($s->user)->test(PaiementRetour::class, ['paiement' => $x])->assertSee('votre paiement est confirmé')->assertSee('Mon reçu');
        $this->artisan('evc:paiements')->assertSuccessful();
        $p = Payment::sole();
        $this->assertSame([10000, 'XPaye', null], [(int) $p->amount, $p->method, $p->recorded_by]);
        $this->assertStringContainsString('Wave', $p->note);
        $this->assertSame($solde - 10000, $s->fresh()->balance());
        $this->actingAs($this->makeStaff('Super Administrateur'))->get(route('admin.paiements-en-ligne'))->assertOk()->assertSee($x->reference)->assertSee('10 000');
    }

    public function test_signature_exigee(): void
    {
        $this->payer($this->makeStudent());
        $this->etat['status'] = 'succeeded';
        $this->webhook(secret: 'whsec_faux')->assertUnauthorized();
        $this->webhook(t: time() - 600)->assertUnauthorized();
        $this->postJson(route('webhook.xpaye'), [])->assertUnauthorized();
        $this->assertSame(0, Payment::count());
        $this->webhook('pay_inconnu')->assertOk();   // autre site du même compte marchand
    }

    public function test_montant_ou_reference_differents(): void
    {
        $s = $this->makeStudent();
        $x = $this->payer($s);
        $this->etat = ['status' => 'succeeded', 'amount' => 100] + $this->etat;
        $this->webhook()->assertOk();
        $this->assertSame('a_verifier', $x->fresh()->status);
        $y = $this->payer($s, 20000);
        $this->etat = ['status' => 'succeeded', 'merchant_reference' => 'AUTRE'] + $this->etat;
        $this->webhook()->assertStatus(503);
        $this->assertSame('cree', $y->fresh()->status);
        $this->assertSame(0, Payment::count());
    }

    public function test_montants_refuses_page_reprise_et_cloisonnement(): void
    {
        $s = $this->makeStudent();
        foreach ([0, 100, $s->balance() + 1] as $m) {
            Livewire::actingAs($s->user)->test(Paiements::class)->set('montant', $m)->call('payerEnLigne')->assertHasErrors('montant');
        }
        $x = $this->payer($s);
        $this->payer($s);
        $this->assertSame(1, OnlinePayment::count());
        $this->actingAs($this->makeStudent()->user)->get(route('etudiant.paiement.retour', $x))->assertNotFound();
        $this->etat['status'] = 'failed';
        $this->webhook()->assertOk();
        $this->actingAs($s->user)->get(route('etudiant.paiement.retour', $x))->assertOk()->assertSee('n’a pas abouti');
    }

    public function test_livre_achete_en_ligne_et_double_paiement_signale(): void
    {
        $s = $this->makeStudent();
        $r = Resource::create(['category' => 'ebooks', 'title' => 'Livre', 'description' => 'd', 'format' => 'PDF', 'url' => 'https://exemple.ci/livre', 'price' => 5000]);
        $solde = $s->balance();
        Livewire::actingAs($s->user)->test(Bibliotheque::class)->call('voir', $r->id)->assertSee('Payer en ligne')->call('payerEnLigne')->assertRedirect();
        $premier = $this->etat;
        OnlinePayment::query()->update(['expires_at' => now()->subMinute()]);
        Livewire::actingAs($s->user)->test(Bibliotheque::class)->call('voir', $r->id)->call('payerEnLigne')->assertRedirect();
        $this->etat['status'] = 'succeeded';
        $this->webhook()->assertOk();
        $this->assertSame('valide', ResourcePurchase::sole()->status);
        $this->actingAs($s->user)->get(route('etudiant.ressource', $r))->assertRedirect('https://exemple.ci/livre');
        $this->etat = ['status' => 'succeeded'] + $premier;
        $this->webhook()->assertOk();
        $this->assertSame(['a_verifier', 'reussi'], OnlinePayment::orderBy('id')->pluck('status')->all());
        $this->assertSame([0, $solde], [Payment::count(), $s->fresh()->balance()]);
    }

    public function test_mode_test_reserve_a_l_etudiant_d_essai_et_sans_effet_comptable(): void
    {
        XpayeClient::ranger('xpaye_cle', 'xp_test_sk_abcdefgh12345678');
        [$essai, $autre] = [$this->makeStudent(), $this->makeStudent()];
        Setting::put('xpaye_matricule_test', $essai->matricule);
        Livewire::actingAs($autre->user)->test(Paiements::class)->assertDontSee('Payer en ligne')->set('montant', 5000)->call('payerEnLigne')->assertHasErrors('xpaye');
        $x = $this->payer($essai);
        $this->etat['status'] = 'succeeded';
        $this->webhook()->assertOk();
        $this->assertSame('reussi', $x->fresh()->status);
        $this->assertSame(0, Payment::count());
        Livewire::actingAs($essai->user)->test(PaiementRetour::class, ['paiement' => $x])->assertSee('Paiement d’essai réussi')->assertDontSee('Mon reçu');
    }

    public function test_reglages_cle_essayee_chiffree_et_jamais_renvoyee(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*/whoami' => Http::response(['livemode' => true, 'merchant' => ['name' => 'EVC', 'code' => 'PP-F1']]),
            '*/webhook-endpoints*' => fn (Request $r) => $r->method() === 'GET' ? Http::response(['data' => []]) : Http::response(['id' => 'we_1', 'secret' => 'whsec_nouveau123'], 201)]);
        $cle = 'xp_live_sk_nouvelle98765';
        $this->actingAs($this->makeStaff('Super Administrateur'));
        Livewire::test(Parametres::class)->set('xpCle', 'xp_live_pk_publique123')->call('connecterXpaye')->assertHasErrors('xpCle')->assertSet('xpCle', '')
            ->set('xpCle', $cle)->call('connecterXpaye')->assertHasNoErrors()->assertSet('xpCle', '')->assertSee('Actif, argent réel')->assertSee('Branchées')->assertDontSee($cle)->assertDontSee('whsec_nouveau');
        $this->assertSame($cle, XpayeClient::secret('xpaye_cle'));
        $this->assertSame('whsec_nouveau123', XpayeClient::secret('xpaye_webhook'));
        $this->assertFalse(DB::table('settings')->where('value', 'like', '%'.$cle.'%')->exists());
        Livewire::test(Parametres::class)->call('deconnecterXpaye');
        $this->assertFalse(app(XpayeClient::class)->configured());
        $s = $this->makeStudent();
        Livewire::actingAs($s->user)->test(Paiements::class)->assertDontSee('Payer en ligne')->assertSee('Comment payer');
    }
}
