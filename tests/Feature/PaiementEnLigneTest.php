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
use App\Services\OnlinePaymentService;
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

    private function livre(int $prix = 5000): Resource
    {
        return Resource::create(['category' => 'ebooks', 'title' => 'Livre '.$prix, 'description' => 'd', 'format' => 'PDF', 'url' => 'https://exemple.ci/livre', 'price' => $prix]);
    }

    private function payer(Student $s, ?Resource $r = null): OnlinePayment
    {
        $r ??= Resource::first() ?? $this->livre();
        Livewire::actingAs($s->user)->test(Bibliotheque::class)->call('voir', $r->id)->assertSee('Payer en ligne')->call('payerEnLigne')->assertHasNoErrors()->assertRedirect('https://pay-v2.xpaye.africa/c/'.$this->etat['id']);

        return OnlinePayment::latest('id')->first();
    }

    public function test_livre_paye_au_prix_fixe_puis_ouvert_une_seule_fois(): void
    {
        $s = $this->makeStudent();
        $solde = $s->balance();
        $r = $this->livre(7500);
        $x = $this->payer($s, $r);
        Http::assertSent(fn (Request $q) => $q->method() === 'POST' && $q->url() === 'https://api-v2.xpaye.africa/v1/checkout/sessions' && $q->hasHeader('Authorization', 'Bearer '.self::CLE)
            && $q->hasHeader('Idempotency-Key', $x->reference) && $q['currency'] === 'XOF' && $q['amount'] === 7895 && ! str_contains(strtolower($q['merchant_reference']), 'test'));

        // Retour sans avoir payé, ou webhook annonçant une réussite que XPaye ne confirme pas : rien ne s'ouvre
        Livewire::actingAs($s->user)->test(PaiementRetour::class, ['paiement' => $x])->assertSee('Confirmation en attente');
        $this->webhook()->assertOk();
        $this->assertSame(0, ResourcePurchase::count());
        $this->actingAs($s->user)->get(route('etudiant.ressource', $r))->assertRedirect(route('etudiant.bibliotheque', ['livre' => $r->id]));

        $this->etat['status'] = 'succeeded';
        $this->webhook()->assertOk();
        $this->webhook()->assertOk();
        Livewire::actingAs($s->user)->test(PaiementRetour::class, ['paiement' => $x])->assertSee('votre livre est disponible')->assertSee('Télécharger mon livre');
        $this->artisan('evc:paiements')->assertSuccessful();
        $a = ResourcePurchase::sole();
        Livewire::actingAs($s->user)->test(Bibliotheque::class)->call('choisirRayon', 'mes')->assertSee($r->title)->call('voir', $r->id)->assertSee('Dans mon étagère')->assertDontSee('Payer en ligne');
        $this->assertSame([7500, 'XPaye', 'valide', null], [(int) $a->amount, $a->method, $a->status, $a->decided_by]);
        $this->actingAs($s->user)->get(route('etudiant.ressource', $r))->assertRedirect('https://exemple.ci/livre');
        $this->actingAs($this->makeStaff('Super Administrateur'))->get(route('admin.paiements-en-ligne'))->assertOk()->assertSee($x->reference)->assertSee('7 895')->assertSee('livre 7 500');
        $this->assertSame([0, $solde], [Payment::count(), $s->fresh()->balance()]);
    }

    public function test_frais_payes_par_l_etudiant(): void
    {
        $this->assertSame(5790, OnlinePaymentService::total(5500));
        foreach (['5', '2.5', '3.75', '20'] as $taux) {
            Setting::put('xpaye_frais', $taux);
            foreach ([...range(100, 3000, 7), 5500, 9999, 10000, 25000, 999999] as $prix) {
                $t = OnlinePaymentService::total($prix);
                $net = fn ($x) => $x - (int) ceil(round($x * (float) $taux * 100) / 10000);
                $this->assertTrue($t % 5 === 0 && $net($t) >= $prix && $net($t - 5) < $prix, "$prix à $taux % : $t");
            }
        }
        Setting::put('xpaye_frais', '0');
        $this->assertSame(5503, OnlinePaymentService::total(5503));
        Setting::put('xpaye_frais', '5');
        $s = $this->makeStudent();
        $r = $this->livre(5500);
        Livewire::actingAs($s->user)->test(Bibliotheque::class)->call('voir', $r->id)->assertSee('Frais de paiement en ligne')->assertSee('290 FCFA')->assertSee('Payer en ligne · 5 790 FCFA')
            ->assertDontSee('Payer autrement')->call('acheter')->assertDontSee('J’ai payé, envoyer')->set('moyen', 'Espèces')->call('envoyerAchat')->assertForbidden();
        $this->payer($s, $r);
        $this->etat['status'] = 'succeeded';
        $this->webhook()->assertOk();
        $this->assertSame(5500, (int) ResourcePurchase::sole()->amount);
        $this->actingAs($this->makeStaff('Super Administrateur'));
        Livewire::test(Parametres::class)->assertSet('xpFrais', '5')->set('xpFrais', '45')->call('connecterXpaye')->assertHasErrors('xpFrais')->set('xpFrais', '2,5')->call('connecterXpaye')->assertHasNoErrors();
        $this->assertSame(2.5, OnlinePaymentService::taux());
    }

    public function test_historique_et_recu(): void
    {
        [$s, $autre] = [$this->makeStudent(), $this->makeStudent()];
        $r = $this->livre(5500);
        Livewire::actingAs($s->user)->test(Bibliotheque::class)->call('choisirRayon', 'achats')->assertSee('Aucun achat pour le moment');
        $rate = $this->payer($s, $r);
        $this->etat['status'] = 'failed';
        $this->webhook()->assertOk();
        $x = $this->payer($s, $r);
        Livewire::actingAs($s->user)->test(Bibliotheque::class)->call('choisirRayon', 'achats')->assertSee('Échoué')->assertSee('Reprendre')->assertDontSee('recus/livres');
        $this->etat['status'] = 'succeeded';
        $this->webhook()->assertOk();
        $a = ResourcePurchase::sole();
        $lien = route('pdf.recu.livre', $a);
        Livewire::actingAs($s->user)->test(Bibliotheque::class)->call('choisirRayon', 'achats')->assertSee($rate->reference)->assertSee($x->reference)->assertSee('5 790 FCFA')->assertSee('1 livre payé')->assertSee($lien)->assertDontSee('Reprendre');
        Livewire::actingAs($s->user)->test(Paiements::class)->assertSee('Mes livres achetés')->assertSee($lien)->assertDontSee($rate->reference);
        Livewire::actingAs($s->user)->test(PaiementRetour::class, ['paiement' => $x])->assertSee($lien);
        $this->assertStringStartsWith('%PDF', $this->actingAs($s->user)->get($lien)->assertOk()->getContent());
        $html = view('pdf.recu-livre', ['a' => $a->fresh(), 'address' => '', 'email' => '', 'phone' => '', 'rccm' => ''])->render();
        foreach (['LIV-00001', $s->user->name, 'Livre 5500', '5 500 FCFA', '290 FCFA', '5 790 FCFA', 'Wave', $x->reference] as $texte) {
            $this->assertStringContainsString(e($texte), $html);
        }
        $this->actingAs($autre->user)->get($lien)->assertForbidden();
        $this->actingAs($this->makeStaff('Super Administrateur'))->get($lien)->assertOk();
        $a->update(['status' => 'refuse']);
        $this->actingAs($s->user)->get($lien)->assertNotFound();
    }

    private function payerTranche(Student $s): OnlinePayment
    {
        Livewire::actingAs($s->user)->test(Paiements::class)->call('payerTranche')->assertHasNoErrors()->assertRedirect('https://pay-v2.xpaye.africa/c/'.$this->etat['id']);

        return OnlinePayment::latest('id')->first();
    }

    public function test_premier_versement_manuel_puis_tranches_en_ligne(): void
    {
        $s = $this->makeStudent();
        [$acompte, $solde] = $s->schedules()->orderBy('due_on')->get()->all();
        Livewire::actingAs($s->user)->test(Paiements::class)->assertSee('premier versement')->assertDontSee('Payer en ligne')->call('payerTranche')->assertHasErrors('xpaye');
        $this->assertSame(0, OnlinePayment::count());

        // Premier versement partiel : le reste de l'acompte se paie en ligne, puis le solde
        app(\App\Services\PaymentService::class)->record($s, $acompte->amount - 10000, 'Espèces');
        $total = OnlinePaymentService::total(10000);
        $this->assertSame(10530, $total);
        Livewire::actingAs($s->user)->test(Paiements::class)->assertSee('Payer ma prochaine tranche')->assertSee('Payer en ligne · 10 530 FCFA')->assertSee('Autres moyens de paiement');
        $x = $this->payerTranche($s);
        $this->assertSame(['formation', $acompte->id, 10000, 10530], [$x->kind, $x->payment_schedule_id, $x->prix(), $x->amount]);
        $this->webhook()->assertOk();
        $this->assertSame(1, Payment::count());
        $this->etat['status'] = 'succeeded';
        $this->webhook()->assertOk();
        $this->webhook()->assertOk();
        $p = Payment::latest('id')->first();
        $this->assertSame([2, 10000, 'XPaye', $acompte->id, null], [Payment::count(), (int) $p->amount, $p->method, $p->payment_schedule_id, $p->recorded_by]);
        $this->assertStringContainsString('530 FCFA en plus', $p->note);
        $this->assertSame((int) $solde->amount, $s->fresh()->balance());
        Livewire::actingAs($s->user)->test(PaiementRetour::class, ['paiement' => $x])->assertSee('votre versement est enregistré')->assertSee(route('pdf.recu', $p))->assertDontSee('Télécharger mon livre');
        $this->actingAs($s->user)->get(route('pdf.recu', $p))->assertOk();
        Livewire::actingAs($s->user)->test(Bibliotheque::class)->call('choisirRayon', 'achats')->assertDontSee($x->reference);
        $this->actingAs($this->makeStaff('Super Administrateur'))->get(route('admin.paiements-en-ligne'))->assertOk()->assertSee($x->reference)->assertSee('Formation : '.$acompte->label);

        $y = $this->payerTranche($s);
        $this->assertSame([$solde->id, (int) $solde->amount], [$y->payment_schedule_id, $y->prix()]);
        $this->etat['status'] = 'succeeded';
        $this->webhook()->assertOk();
        $this->assertSame(0, $s->fresh()->balance());
        Livewire::actingAs($s->user)->test(Paiements::class)->assertDontSee('Payer en ligne')->call('payerTranche')->assertHasErrors('xpaye');
    }

    public function test_tranche_deja_soldee_ou_paiement_en_attente(): void
    {
        $s = $this->makeStudent();
        app(\App\Services\PaymentService::class)->record($s, (int) $s->schedules()->orderBy('due_on')->first()->amount, 'Espèces');
        $x = $this->payerTranche($s);
        $this->etat['status'] = 'pending';
        $this->webhook()->assertOk();
        Livewire::actingAs($s->user)->test(Paiements::class)->call('payerTranche')->assertRedirect(route('etudiant.paiement.retour', $x));   // pas de second paiement
        $this->assertSame(1, OnlinePayment::count());

        // L'école encaisse la même tranche en espèces entre-temps : rien n'est perdu, l'étudiant a un avoir
        app(\App\Services\PaymentService::class)->record($s->fresh(), $s->fresh()->balance(), 'Espèces');
        $this->etat['status'] = 'succeeded';
        $this->webhook()->assertOk();
        $s = $s->fresh();
        $this->assertSame([0, $x->prix()], [$s->balance(), $s->totalPaid() - $s->totalDue()]);
        $this->assertStringContainsString('Avoir', $x->fresh()->message);
    }

    public function test_un_livre_gratuit_ne_se_paie_pas(): void
    {
        $gratuit = $this->livre(0);
        Livewire::actingAs($this->makeStudent()->user)->test(Bibliotheque::class)->call('voir', $gratuit->id)->assertDontSee('Payer en ligne')->call('payerEnLigne')->assertNotFound();
        $this->assertSame(0, OnlinePayment::count());
    }

    public function test_signature_exigee(): void
    {
        $this->payer($this->makeStudent());
        $this->etat['status'] = 'succeeded';
        $this->webhook(secret: 'whsec_faux')->assertUnauthorized();
        $this->webhook(t: time() - 600)->assertUnauthorized();
        $this->postJson(route('webhook.xpaye'), [])->assertUnauthorized();
        $this->assertSame(0, ResourcePurchase::count());
        $this->webhook('pay_inconnu')->assertOk();   // autre site du même compte marchand
    }

    public function test_montant_ou_reference_differents(): void
    {
        $s = $this->makeStudent();
        $x = $this->payer($s);
        $this->etat = ['status' => 'succeeded', 'amount' => 100] + $this->etat;
        $this->webhook()->assertOk();
        $this->assertSame('a_verifier', $x->fresh()->status);
        $y = $this->payer($s, $this->livre(9000));
        $this->etat = ['status' => 'succeeded', 'merchant_reference' => 'AUTRE'] + $this->etat;
        $this->webhook()->assertStatus(503);
        $this->assertSame('cree', $y->fresh()->status);
        $this->assertSame(0, ResourcePurchase::count());
    }

    public function test_page_reprise_cloisonnement_et_nouveau_prix(): void
    {
        $s = $this->makeStudent();
        $x = $this->payer($s);
        $this->payer($s);
        $this->assertSame(1, OnlinePayment::count());
        $this->actingAs($this->makeStudent()->user)->get(route('etudiant.paiement.retour', $x))->assertNotFound();
        $this->etat['status'] = 'failed';
        $this->webhook()->assertOk();
        $this->actingAs($s->user)->get(route('etudiant.paiement.retour', $x))->assertOk()->assertSee('n’a pas abouti');
        Resource::first()->update(['price' => 6500]);   // l'administration change le prix
        $this->assertSame(6500, $this->payer($s)->prix());
    }

    public function test_livre_achete_en_ligne_et_double_paiement_signale(): void
    {
        $s = $this->makeStudent();
        $r = $this->livre();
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
        $r = $this->livre();
        Livewire::actingAs($autre->user)->test(Bibliotheque::class)->call('voir', $r->id)->assertDontSee('Payer en ligne')->call('payerEnLigne')->assertHasErrors('xpaye');
        $x = $this->payer($essai);
        $this->etat['status'] = 'succeeded';
        $this->webhook()->assertOk();
        $this->assertSame('reussi', $x->fresh()->status);
        $this->assertSame(0, ResourcePurchase::count());
        Livewire::actingAs($essai->user)->test(PaiementRetour::class, ['paiement' => $x])->assertSee('Paiement d’essai réussi')->assertDontSee('Télécharger mon livre');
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
        Livewire::actingAs($s->user)->test(Bibliotheque::class)->call('voir', $this->livre()->id)->assertDontSee('Payer en ligne')->assertSee('Acheter');
    }
}
