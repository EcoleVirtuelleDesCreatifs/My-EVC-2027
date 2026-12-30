<?php

namespace Tests\Feature;

use App\Livewire\Admin\Livraisons;
use App\Livewire\Admin\RessourceEditeur;
use App\Livewire\Etudiant\Bibliotheque;
use App\Livewire\Etudiant\PaiementRetour;
use App\Models\DeliveryZone;
use App\Models\OnlinePayment;
use App\Models\Resource;
use App\Models\ResourcePurchase;
use App\Notifications\Avis;
use App\Services\OnlinePaymentService;
use App\Services\XpayeClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Livres imprimés : choix du format, frais de livraison, stock et suivi, pour les visiteurs et les étudiants. */
class LivreImprimeTest extends TestCase
{
    use RefreshDatabase;

    private array $etat = [];

    private DeliveryZone $zone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        Notification::fake();
        Storage::fake('local');
        Storage::fake('public');
        Http::preventStrayRequests();
        XpayeClient::ranger('xpaye_cle', 'xp_live_sk_abcdefgh12345678');
        Http::fake(function (Request $r) {
            if (str_ends_with($r->url(), '/checkout/sessions')) {
                $id = 'pay_'.substr($r['merchant_reference'], -8);
                $this->etat[$id] = ['id' => $id, 'livemode' => true, 'status' => 'created', 'amount' => $r['amount'], 'currency' => 'XOF', 'payment_method' => 'wave_ci', 'merchant_reference' => $r['merchant_reference']];

                return Http::response(['payment' => $this->etat[$id], 'checkout_url' => 'https://pay-v2.xpaye.africa/c/'.$id, 'expires_at' => now()->addMinutes(15)->toIso8601String()], 201);
            }

            return Http::response($this->etat[basename($r->url())]);
        });
        $this->zone = DeliveryZone::create(['name' => 'Abidjan', 'fee' => 2000, 'delay' => '2 jours']);
    }

    private function livre(array $x = []): Resource
    {
        Storage::disk('local')->put('library/l.pdf', '%PDF');

        return Resource::create($x + ['category' => 'ebooks', 'title' => 'La Porte', 'description' => 'd', 'format' => 'PDF', 'path' => 'library/l.pdf', 'price' => 5000, 'paper' => true, 'paper_price' => 8000, 'stock' => 3])->fresh();
    }

    private function payer(OnlinePayment $x): OnlinePayment
    {
        $this->etat[$x->provider_id]['status'] = 'succeeded';

        return app(OnlinePaymentService::class)->verifier($x);
    }

    public function test_visiteur_commande_un_livre_imprime_jusqu_a_la_livraison(): void
    {
        $r = $this->livre();
        $admin = $this->makeStaff('Super Administrateur');
        $this->get($r->lienPublic())->assertOk()->assertSee('dès 10 000 FCFA')->assertSee('Numérique')->assertSee('Imprimé')->assertSee('Abidjan — 2 000 FCFA (2 jours)')->assertSee('Retrait au Centre EVC');
        $base = ['support' => 'papier', 'nom' => 'Awa Koné', 'email' => 'awa@exemple.ci', 'quantite' => 2, 'zone' => $this->zone->id, 'telephone' => '+225 07 00 00 00 00', 'ville' => 'Cocody', 'adresse' => 'Rue 12', 'price' => 1];
        foreach ([['zone' => ''], ['zone' => 999]] as $faux) {
            $this->post(route('livre.acheter', $r), $faux + $base)->assertSessionHasErrors('zone');
        }
        $this->post(route('livre.acheter', $r), ['adresse' => '', 'telephone' => 'abc'] + $base)->assertSessionHasErrors(['adresse', 'telephone']);
        $this->post(route('livre.acheter', $r), ['quantite' => 4] + $base)->assertSessionHasErrors('quantite');   // 3 en stock
        $this->assertSame(0, OnlinePayment::count());

        $this->post(route('livre.acheter', $r), $base)->assertSessionHasNoErrors()->assertRedirectContains('xpaye.africa');
        $x = OnlinePayment::sole();
        $this->assertSame([34000, 2000, OnlinePaymentService::total(34000), 'papier', 2], [$x->prix(), $x->shipping, $x->amount, $x->support, $x->quantity]);   // 2 × 16 000 + livraison non doublée
        $this->assertSame(3, $r->fresh()->stock);   // rien n'est réservé avant le paiement
        $this->payer($x);
        $this->payer($x->fresh());
        $a = ResourcePurchase::sole();
        $this->assertSame([32000, 2000, 'a_preparer', 1], [(int) $a->amount, $a->shipping, $a->delivery_status, $r->fresh()->stock]);
        Notification::assertSentOnDemand(Avis::class, fn ($n) => $n->title === 'Votre commande est confirmée' && str_contains((string) $n->toMail((object) [])->render(), 'Rue 12, Cocody'));
        Notification::assertSentTo($admin, Avis::class, fn ($n) => $n->title === 'Livre à expédier');

        // Le livre imprimé n'ouvre pas le fichier numérique
        $this->get($x->suivi())->assertOk()->assertSee('votre commande est confirmée')->assertSee('Rue 12, Cocody')->assertSee('En préparation')->assertDontSee('Télécharger mon livre');
        $this->get(route('livre.telecharger', $x->buyer_token))->assertForbidden();
        $this->get(route('livre.recu', $x->buyer_token))->assertOk();

        $page = Livewire::actingAs($admin)->test(Livraisons::class)->assertSee('Awa Koné')->assertSee('Rue 12, Cocody')->call('ouvrirDepart', $a->id)->set('message', 'Livreur : 0101')->call('partir')->assertHasNoErrors();
        Notification::assertSentOnDemand(Avis::class, fn ($n) => $n->title === 'Votre livre est en route' && $n->mailData['conseil'] === 'Livreur : 0101');
        $page->set('vue', 'expedie')->assertSee('Awa Koné')->call('terminer', $a->id);
        $this->assertSame('livre', $a->fresh()->delivery_status);
        auth()->logout();
        $this->get($x->suivi())->assertSee('Livrée');
        $this->actingAs($admin)->get(route('admin.ventes', ['vue' => 'valide']))->assertSee('Imprimé × 2');
        $this->get(route('admin.paiements-en-ligne'))->assertSee('Livre imprimé : La Porte × 2');
    }

    public function test_etudiant_achete_les_deux_formats_a_son_prix(): void
    {
        $r = $this->livre();
        $s = $this->makeStudent();
        $retrait = DeliveryZone::where('pickup', true)->firstOrFail();
        $page = Livewire::actingAs($s->user)->test(Bibliotheque::class)->call('voir', $r->id)->assertSee('Version numérique')->assertSee('Commander · 8 000 FCFA')
            ->call('commanderPapier')->call('payerPapier')->assertHasErrors(['zone', 'telephone'])
            ->set('commande.zone', (string) $this->zone->id)->assertSee('Payer 10 530 FCFA')->set('commande.zone', (string) $retrait->id)->assertDontSee('Adresse de livraison')->set('commande.telephone', '0700000000')->call('payerPapier')->assertHasNoErrors();
        $x = OnlinePayment::sole();
        $page->assertRedirect($x->checkout_url);
        $this->assertSame([8000, 0], [$x->prix(), $x->shipping]);
        $this->payer($x);
        $this->assertFalse($s->fresh()->aAchete($r->id));
        $this->actingAs($s->user)->get(route('etudiant.ressource', $r))->assertRedirect(route('etudiant.bibliotheque', ['livre' => $r->id]));
        Livewire::actingAs($s->user)->test(PaiementRetour::class, ['paiement' => $x])->assertSee('votre commande est confirmée')->assertDontSee('Télécharger mon livre');
        Notification::assertSentTo($s->user, Avis::class, fn ($n) => $n->title === 'Votre commande est confirmée');

        // Le fichier reste achetable, puis un second exemplaire imprimé
        Livewire::actingAs($s->user)->test(Bibliotheque::class)->call('voir', $r->id)->call('payerEnLigne')->assertHasNoErrors();
        $this->payer(OnlinePayment::latest('id')->first());
        $this->assertTrue($s->fresh()->aAchete($r->id));
        Livewire::actingAs($s->user)->test(Bibliotheque::class)->call('voir', $r->id)->assertSee('Dans mon étagère')->assertSee('Commander · 8 000 FCFA')
            ->call('commanderPapier')->set('commande.zone', (string) $retrait->id)->set('commande.telephone', '0700000000')->call('payerPapier')->assertHasNoErrors();
        $this->payer(OnlinePayment::latest('id')->first());
        $this->assertSame([1, 2], [ResourcePurchase::where('support', 'numerique')->count(), ResourcePurchase::where('support', 'papier')->count()]);
        Livewire::actingAs($s->user)->test(Bibliotheque::class)->call('choisirRayon', 'achats')->assertSee('Livre imprimé')->assertSee('En préparation');
        $this->assertSame(['a_preparer', 1], [ResourcePurchase::where('support', 'papier')->first()->delivery_status, $r->fresh()->stock]);
    }

    public function test_stock_epuise_et_livre_imprime_seulement(): void
    {
        $r = $this->livre(['price' => null, 'path' => null, 'stock' => 1]);
        $this->get('/livres')->assertSee('Livre imprimé')->assertSee('16 000 FCFA');
        $s = $this->makeStudent();
        $this->actingAs($s->user)->get(route('etudiant.ressource', $r))->assertRedirect();   // pas de fichier gratuit par erreur
        auth()->logout();
        $d = ['nom' => 'Awa Koné', 'quantite' => 1, 'zone' => $this->zone->id, 'telephone' => '0700000000', 'ville' => 'Cocody', 'adresse' => 'Rue 12'];
        foreach (['a@b.ci', 'c@d.ci'] as $mail) {   // deux acheteurs en même temps pour le dernier exemplaire
            $this->post(route('livre.acheter', $r), ['email' => $mail] + $d)->assertSessionHasNoErrors();
        }
        $admin = $this->makeStaff('Super Administrateur');
        OnlinePayment::all()->each(fn ($x) => $this->payer($x));
        $this->assertSame([0, 2], [$r->fresh()->stock, ResourcePurchase::count()]);
        Notification::assertSentTo($admin, Avis::class, fn ($n) => $n->title === 'Livre à expédier, stock insuffisant');
        $this->get($r->lienPublic())->assertOk()->assertSee('épuisé')->assertSee('schema.org/OutOfStock');
        $this->post(route('livre.acheter', $r), ['email' => 'e@f.ci'] + $d)->assertSessionHasErrors('quantite');
    }

    public function test_reglages_des_formats_et_des_zones(): void
    {
        $r = $this->livre(['paper' => false, 'paper_price' => null, 'stock' => null]);
        $this->get($r->lienPublic())->assertOk()->assertDontSee('Livraison ou retrait')->assertSee('Payer 10 530 FCFA');
        $this->actingAs($this->makeStaff('Super Administrateur'));
        $ed = Livewire::test(RessourceEditeur::class, ['resource' => $r])->assertSet('r.numerique', true)->assertSet('r.paper', false)
            ->set('r.paper', true)->call('enregistrer')->assertHasErrors('r.paper_price')
            ->set('r.paper_price', 9000)->assertSee('18 000 FCFA')->set('r.stock', 12)->set('r.numerique', false)->call('enregistrer')->assertHasNoErrors();
        $r->refresh();
        $this->assertSame([null, true, 9000, 12], [$r->price, $r->paper, $r->paper_price, $r->stock]);
        Livewire::test(RessourceEditeur::class, ['resource' => $r])->assertSet('r.numerique', false)->set('r.paper', false)->call('enregistrer')->assertHasErrors('r.numerique');
        Livewire::test(Livraisons::class)->call('editerZone')->set('z.name', 'Bouaké')->call('enregistrerZone')->assertHasErrors('z.fee')->set('z.fee', 3500)->call('enregistrerZone')->assertHasNoErrors()->assertSee('Bouaké');
        DeliveryZone::query()->update(['active' => false]);
        $this->assertFalse($r->fresh()->papierDisponible());
        auth()->logout();
        $this->actingAs($this->makeStudent()->user)->get(route('admin.livraisons'))->assertForbidden();
    }

    public function test_statistiques_de_consultation(): void
    {
        [$a, $b] = [$this->livre(), $this->livre(['title' => 'Le Logo'])];
        $s = $this->makeStudent();
        $visite = fn ($r, $ua) => $this->withHeader('User-Agent', $ua)->get($r->lienPublic('whatsapp'))->assertOk();
        $visite($a, 'Mozilla/5.0 A');
        $visite($a, 'Mozilla/5.0 A');
        $visite($a, 'Mozilla/5.0 B');
        $visite($a, 'Googlebot/2.1');
        Livewire::actingAs($s->user)->test(Bibliotheque::class)->call('voir', $b->id)->call('voir', $b->id)->call('voir', 99999);
        $this->actingAs($s->user)->get(route('etudiant.bibliotheque', ['livre' => $b->id]))->assertOk();
        $l = \App\Support\StatsLivres::depuis(now()->subDay());
        $this->assertSame([[$a->id, 3, 2, 0], [$b->id, 0, 0, 3]], $l->map(fn ($x) => [$x->livre->id, $x->vitrine, $x->visiteurs, $x->bibliotheque])->all());
        $this->assertSame([1, 'Réseaux sociaux'], [$l[1]->etudiants, $l[0]->canal]);
        $this->get(route('admin.livres-stats'))->assertForbidden();
        $this->actingAs($this->makeStaff('Super Administrateur'))->get(route('admin.livres-stats'))->assertOk()->assertSee('Le plus consulté')->assertSee('La Porte');
        $this->travel(40)->days();
        Livewire::test(\App\Livewire\Admin\LivresStats::class)->assertDontSee('Le plus consulté')->set('periode', 0)->set('tri', 'bibliotheque')->assertSeeInOrder(['Le Logo', 'La Porte']);
    }

    public function test_pays_demande_pour_l_etranger(): void
    {
        $r = $this->livre();
        $z = DeliveryZone::create(['name' => 'Étranger', 'fee' => 15500, 'abroad' => true]);
        $d = ['support' => 'papier', 'nom' => 'Awa Koné', 'email' => 'awa@exemple.ci', 'quantite' => 1, 'zone' => $z->id, 'telephone' => '+33 6 00 00 00 00', 'ville' => 'Lyon', 'adresse' => 'Rue 12'];
        $this->get($r->lienPublic())->assertSee('id="lv-pays"', false);
        $this->post(route('livre.acheter', $r), $d)->assertSessionHasErrors('pays');
        $this->post(route('livre.acheter', $r), ['pays' => 'France'] + $d)->assertSessionHasNoErrors();
        $this->assertSame(['Rue 12, Lyon, France', 31500], [\App\Support\CommandePapier::lignes(OnlinePayment::sole()->delivery)['Adresse'], OnlinePayment::sole()->prix()]);
        $this->post(route('livre.acheter', $r), ['zone' => $this->zone->id, 'email' => 'b@c.ci'] + $d)->assertSessionHasNoErrors();   // Abidjan : pas de pays
        $s = $this->makeStudent();
        Livewire::actingAs($s->user)->test(Bibliotheque::class)->call('voir', $r->id)->call('commanderPapier')->assertDontSee('ap-pays')->set('commande.zone', (string) $z->id)->assertSee('ap-pays', false)
            ->set('commande.telephone', '0700000000')->set('commande.ville', 'Lyon')->set('commande.adresse', 'Rue 1')->call('payerPapier')->assertHasErrors('pays')->set('commande.pays', 'France')->call('payerPapier')->assertHasNoErrors();
        Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(Livraisons::class)->assertSee('Livraison à l’étranger')->call('editerZone', $z->id)->assertSet('z.abroad', true)->call('enregistrerZone')->assertHasNoErrors();
        $this->assertTrue($z->fresh()->abroad);
    }
}
