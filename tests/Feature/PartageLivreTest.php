<?php

namespace Tests\Feature;

use App\Livewire\Admin\RessourceEditeur;
use App\Livewire\CommandeLivre;
use App\Livewire\Etudiant\Bibliotheque;
use App\Models\OnlinePayment;
use App\Models\Resource;
use App\Models\ResourcePurchase;
use App\Notifications\Avis;
use App\Services\XpayeClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Lien d'achat partagé par un étudiant : un acheteur sans compte paie, puis reçoit son livre. */
class PartageLivreTest extends TestCase
{
    use RefreshDatabase;

    private array $etat = [];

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
                $this->etat[$id] = ['id' => $id, 'livemode' => true, 'status' => 'created', 'amount' => $r['amount'], 'currency' => 'XOF', 'fee_amount' => 100, 'payment_method' => 'wave_ci', 'merchant_reference' => $r['merchant_reference'], 'customer' => $r['customer'], 'return_url' => $r['return_url']];

                return Http::response(['payment' => $this->etat[$id], 'checkout_url' => 'https://pay-v2.xpaye.africa/c/'.$id, 'expires_at' => now()->addMinutes(15)->toIso8601String()], 201);
            }

            return Http::response($this->etat[basename($r->url())]);
        });
    }

    private function livre(array $x = []): Resource
    {
        Storage::disk('local')->put('library/livre.pdf', '%PDF');

        return Resource::create($x + ['category' => 'ebooks', 'title' => 'La Carte de l’infographiste', 'description' => 'Un livre', 'format' => 'PDF', 'path' => 'library/livre.pdf', 'price' => 5500, 'licence' => 'Réservé EVC'])->fresh();
    }

    private function commander(Resource $r, string $email = 'awa@exemple.ci'): OnlinePayment
    {
        $this->post(route('livre.acheter', $r), ['nom' => 'Awa Koné', 'email' => $email, 'price' => 1, 'amount' => 1])->assertSessionHasNoErrors()->assertRedirectContains('https://pay-v2.xpaye.africa/c/');

        return OnlinePayment::latest('id')->first();
    }

    public function test_l_etudiant_partage_un_lien_public(): void
    {
        $r = $this->livre();
        $s = $this->makeStudent();
        $lien = $r->lienPublic();
        $this->assertStringEndsWith('/livres/'.$r->id.'-la-carte-de-linfographiste', $lien);
        Livewire::actingAs($s->user)->test(Bibliotheque::class)->call('voir', $r->id)->assertSee('Payer en ligne · 5 790 FCFA')->assertSee('11 000 FCFA')->assertSee('Partager ce livre')->assertSee($lien)
            ->assertSee('https://wa.me/?text=', false)->assertSee(rawurlencode('utm_source=whatsapp'), false)->assertDontSee('merci de ne pas le partager');
        auth()->logout();
        $page = $this->get($lien)->assertOk()->assertSee('La Carte de l’infographiste')->assertSee('11 000 FCFA')->assertSee('Payer 11 580 FCFA')->assertDontSee('5 500 FCFA')->assertDontSee('library/livre.pdf');
        preg_match('#<meta property="og:image" content="[^"]+(/livres/[^"]+)">#', $page->getContent(), $m);
        $image = $this->get($m[1])->assertOk()->assertHeader('Content-Type', 'image/jpeg')->baseResponse->getFile()->getPathname();
        $this->assertSame([1200, 630], array_slice(getimagesize($image), 0, 2));
        $this->get('/livres/'.$r->id.'-ancien-titre')->assertRedirect($lien);

        // Non partageable : gratuit, brouillon ou vente fermée par l'administration
        foreach ([['price' => null], ['price' => 5500, 'published' => false], ['published' => true, 'public_sale' => false]] as $x) {
            $r->update($x);
            $this->get($lien)->assertNotFound();
            $this->post(route('livre.acheter', $r), ['nom' => 'Awa Koné', 'email' => 'a@b.ci'])->assertNotFound();
        }
        Livewire::actingAs($s->user)->test(Bibliotheque::class)->call('voir', $r->id)->assertSee('Payer en ligne')->assertDontSee('Partager ce livre');
    }

    public function test_acheteur_sans_compte_paie_et_recoit_son_livre(): void
    {
        $r = $this->livre();
        $admin = $this->makeStaff('Super Administrateur');
        $this->post(route('livre.acheter', $r), ['nom' => '', 'email' => 'faux'])->assertSessionHasErrors(['nom', 'email']);
        $x = $this->commander($r, ' AWA@exemple.ci ');
        $p = $this->etat[$x->provider_id];
        $this->assertSame([11580, 11000, null, 'awa@exemple.ci'], [$x->amount, $x->prix(), $x->student_id, $x->buyer_email]);
        $this->assertSame([['email' => 'awa@exemple.ci', 'first_name' => 'Awa', 'last_name' => 'Koné'], $x->suivi()], [$p['customer'], $p['return_url']]);

        // Rien ne s'ouvre avant la confirmation, ni avec une autre adresse
        $this->get($x->suivi())->assertOk()->assertSee('Confirmation en attente')->assertSee('noindex')->assertDontSee('Télécharger mon livre');
        $this->get(route('livre.telecharger', $x->buyer_token))->assertForbidden();
        $this->get(route('livre.recu', $x->buyer_token))->assertNotFound();

        $this->etat[$x->provider_id]['status'] = 'succeeded';
        Livewire::test(CommandeLivre::class, ['token' => $x->buyer_token])->assertSee('votre livre est disponible')->assertSee('Télécharger mon livre')->call('verifier');
        $a = ResourcePurchase::sole();
        $this->assertSame([11000, 'valide', null, 'Awa Koné'], [(int) $a->amount, $a->status, $a->student_id, $a->acheteur()]);
        Notification::assertSentOnDemandTimes(Avis::class, 1);
        Notification::assertSentOnDemand(Avis::class, fn ($n, $via, $to) => $to->routes['mail'] === 'awa@exemple.ci' && $via === ['mail'] && $n->url === $x->suivi()
            && str_contains((string) $n->toMail($to)->render(), 'Bonjour Awa Koné') && ! str_contains((string) $n->toMail($to)->render(), 'Une connexion à votre compte'));
        $this->get(route('livre.telecharger', $x->buyer_token))->assertDownload('la-carte-de-linfographiste.pdf');
        $this->get(route('livre.recu', $x->buyer_token))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('pdf.recu.livre', $a))->assertRedirect(route('login'));
        $this->actingAs($this->makeStudent()->user)->get(route('pdf.recu.livre', $a))->assertForbidden();

        $this->actingAs($admin)->get(route('pdf.recu.livre', $a))->assertOk();
        $this->get(route('admin.ventes', ['vue' => 'valide']))->assertOk()->assertSee('Awa Koné')->assertSee('Lien partagé');
        $this->get(route('admin.paiements-en-ligne'))->assertOk()->assertSee('awa@exemple.ci');
        $r->update(['published' => false]);   // retiré de la vente : l'acheteur garde son livre
        $this->get(route('livre.telecharger', $x->buyer_token))->assertDownload();
        $this->get(route('livre.commande', str_repeat('a', 40)))->assertNotFound();
    }

    public function test_pas_de_double_paiement_ni_d_acces_par_simple_email(): void
    {
        $r = $this->livre();
        $x = $this->commander($r);
        $y = $this->commander($r);   // deux onglets
        $this->assertNotSame($x->buyer_token, $y->buyer_token);
        $x->update(['status' => 'en_cours']);
        $this->post(route('livre.acheter', $r), ['nom' => 'Un Tiers', 'email' => 'awa@exemple.ci'])->assertRedirect($r->lienPublic().'#acheter')->assertSessionHasErrors('xpaye');
        foreach ([$x, $y] as $p) {
            $this->etat[$p->provider_id]['status'] = 'succeeded';
            $this->get($p->suivi())->assertOk();
        }
        $this->assertSame(['reussi', 'a_verifier'], [$x->fresh()->status, $y->fresh()->status]);
        $this->assertSame(1, ResourcePurchase::count());
        $this->get(route('livre.telecharger', $y->buyer_token))->assertForbidden();

        // Déjà payé : le lien repart par e-mail, sans s'afficher et sans nouveau paiement
        $this->followingRedirects()->post(route('livre.acheter', $r), ['nom' => 'Un Tiers', 'email' => 'awa@exemple.ci'])->assertSee('déjà été payé')->assertDontSee($x->buyer_token);
        Notification::assertSentOnDemandTimes(Avis::class, 2);
        $this->assertSame(2, OnlinePayment::count());
        $autre = $this->commander($r, 'yao@exemple.ci');
        $this->etat[$autre->provider_id]['status'] = 'succeeded';
        $this->artisan('evc:paiements');
        $this->travel(3)->minutes();
        $this->artisan('evc:paiements')->assertSuccessful();   // retour perdu : la vérification périodique livre quand même
        $this->assertSame(2, ResourcePurchase::where('status', 'valide')->count());
    }

    public function test_mode_test_et_reglage_de_l_administration(): void
    {
        $r = $this->livre();
        $this->actingAs($this->makeStaff('Super Administrateur'));
        Livewire::test(RessourceEditeur::class, ['resource' => $r])->assertSet('r.public_sale', true)->assertSee('Vente ouverte à tous')->set('r.public_sale', false)->call('enregistrer')->assertHasNoErrors();
        $this->assertFalse($r->fresh()->public_sale);
        $r->refresh()->update(['public_sale' => true]);
        XpayeClient::ranger('xpaye_cle', 'xp_test_sk_abcdefgh12345678');
        auth()->logout();
        $this->get($r->lienPublic())->assertOk()->assertSee('pas disponible pour le moment');
        $this->post(route('livre.acheter', $r), ['nom' => 'Awa Koné', 'email' => 'a@b.ci'])->assertSessionHasErrors('xpaye');
        $this->assertSame(0, OnlinePayment::count());
    }

    public function test_librairie_publique(): void
    {
        // Sans livre en vente : ni menu, ni section d'accueil, ni adresse dans le plan du site
        $this->get('/')->assertOk()->assertDontSee('href="/livres"', false);
        $this->get('/livres')->assertOk()->assertSee('Aucun livre n’est en vente');
        $this->assertStringNotContainsString('/livres', $this->get('/sitemap.xml')->getContent());

        $a = $this->livre();
        $b = $this->livre(['title' => 'Kit de modèles', 'category' => 'modeles']);
        foreach ([['title' => 'Livre gratuit', 'price' => null], ['title' => 'Livre brouillon', 'published' => false], ['title' => 'Livre interne', 'public_sale' => false]] as $x) {
            $this->livre($x);
        }
        foreach (['/', '/livres'] as $page) {
            $this->get($page)->assertOk()->assertSee('href="/livres"', false)->assertSee($a->lienPublic())->assertSee($b->lienPublic())->assertSee('11 000 FCFA')->assertDontSee('5 500 FCFA')
                ->assertDontSee('Livre gratuit')->assertDontSee('Livre brouillon')->assertDontSee('Livre interne');
        }
        $this->get('/livres?rayon=modeles')->assertSee('Kit de modèles')->assertDontSee($a->lienPublic());
        $this->get('/livres?rayon=inconnu')->assertOk()->assertSee($a->lienPublic());
        $this->assertStringContainsString(parse_url($a->lienPublic(), PHP_URL_PATH).'</loc>', $this->get('/sitemap.xml')->getContent());
    }
}
