<?php

namespace Tests\Feature;

use App\Livewire\Admin\Bibliotheque as AdminBibliotheque;
use App\Livewire\Admin\RessourceEditeur;
use App\Livewire\Admin\Ventes;
use App\Livewire\Etudiant\Bibliotheque;
use App\Models\Formation;
use App\Models\Resource;
use App\Models\ResourcePurchase;
use App\Notifications\Avis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Bibliothèque : couvertures, présentation mise en forme, livres payants. */
class LibrairieTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        Storage::fake('local');
        Storage::fake('public');
        Notification::fake();
    }

    private function livre(array $x = []): Resource
    {
        Storage::disk('local')->put('library/livre.pdf', '%PDF');

        return Resource::create($x + ['category' => 'ebooks', 'title' => 'Livre payant', 'description' => 'Un livre', 'format' => 'PDF', 'path' => 'library/livre.pdf', 'price' => 5000]);
    }

    public function test_couverture_texte_mis_en_forme_et_prix(): void
    {
        $this->actingAs($this->makeStaff('Super Administrateur'));
        $ed = Livewire::test(RessourceEditeur::class)->assertSee('Image de couverture')->assertSee('Prix')
            ->set('r.title', 'La Carte')->set('r.description', '<h2>Sommaire</h2><p><b>Couleur</b><script>alert(1)</script></p>')
            ->set('couverture', UploadedFile::fake()->image('c.jpg', 1600, 2400))->set('fichier', UploadedFile::fake()->create('l.pdf', 20, 'application/pdf'))
            ->set('r.paid', true)->call('enregistrer')->assertHasErrors('r.price');
        $ed->set('r.price', 5500)->assertSee('290 FCFA')->assertSee('5 790 FCFA')->set('r.price', 'abc')->assertDontSee('5 790 FCFA');
        $ed->set('r.price', 7500)->assertSee('7 895 FCFA')->call('enregistrer')->assertHasNoErrors();
        $r = Resource::where('title', 'La Carte')->firstOrFail();
        $this->assertSame(7500, (int) $r->price);
        $this->assertStringContainsString('<h2>Sommaire</h2>', $r->details);
        $this->assertStringNotContainsString('script', $r->details);
        $this->assertStringNotContainsString('<', $r->description);
        $img = substr($r->cover_image, 9);
        Storage::disk('public')->assertExists($img);
        $this->assertSame([720, 1080], array_slice(getimagesizefromstring(Storage::disk('public')->get($img)), 0, 2));

        // Modifier sans rien toucher conserve tout ; retirer l'image la supprime ; repasser gratuit efface le prix
        Livewire::test(RessourceEditeur::class, ['resource' => $r])->assertSet('r.price', 7500)->call('enregistrer')->assertHasNoErrors();
        $this->assertSame($r->cover_image, $r->fresh()->cover_image);
        Livewire::test(RessourceEditeur::class, ['resource' => $r])->call('enleverCouverture')->set('r.paid', false)->call('enregistrer')->assertHasNoErrors();
        $this->assertNull($r->fresh()->cover_image);
        $this->assertNull($r->fresh()->price);
        Storage::disk('public')->assertMissing($img);
    }

    public function test_images_refusees_et_anciennes_fiches_conservees(): void
    {
        $this->actingAs($this->makeStaff('Super Administrateur'));
        $r = $this->livre(['price' => null, 'description' => 'Ancien texte simple']);
        Livewire::test(RessourceEditeur::class, ['resource' => $r])->assertSet('r.description', '<p>Ancien texte simple</p>')
            ->set('couverture', UploadedFile::fake()->create('c.pdf', 10, 'application/pdf'))->assertHasErrors('couverture')
            ->set('couverture', UploadedFile::fake()->image('p.png', 50, 50))->assertHasErrors('couverture')->assertSet('couverture', null);
    }

    public function test_un_formateur_ne_change_pas_le_prix(): void
    {
        $r = $this->livre(['formation_id' => Formation::where('code', 'DG')->value('id')]);
        $this->actingAs($this->makeStaff('formateur', 'DG'));
        Livewire::test(RessourceEditeur::class, ['resource' => $r])->assertDontSee('Prix étudiant')->set('r.paid', false)->call('enregistrer')->assertHasNoErrors();
        $this->assertSame(5000, (int) $r->fresh()->price);
    }

    public function test_achat_de_bout_en_bout(): void
    {
        $r = $this->livre();
        $s = $this->makeStudent();
        $admin = $this->makeStaff('Super Administrateur');
        $solde = $s->balance();

        // Pas de téléchargement sans achat
        $this->actingAs($s->user)->get(route('etudiant.ressource', $r))->assertRedirect(route('etudiant.bibliotheque', ['livre' => $r->id]));
        $this->assertSame(0, (int) $r->fresh()->downloads_count);
        $page = Livewire::actingAs($s->user)->test(Bibliotheque::class)->assertSee('Livres en vente')->call('voir', $r->id)->assertSee('Acheter')
            ->call('acheter')->call('envoyerAchat')->assertHasErrors('moyen')
            ->set('moyen', 'Wave')->call('envoyerAchat')->assertHasErrors('reference')
            ->set('reference', 'TX-1')->set('preuve', UploadedFile::fake()->image('p.jpg'))->call('envoyerAchat')->assertHasNoErrors()->assertSee('en cours de vérification');
        $a = ResourcePurchase::sole();
        Notification::assertSentTo($admin, Avis::class);
        $page->call('acheter')->set('moyen', 'Wave')->set('reference', 'TX-2')->call('envoyerAchat')->assertHasErrors('achat');
        $this->get(route('etudiant.ressource', $r))->assertRedirect();
        $this->get(route('fichier.achat', $a))->assertForbidden();
        $this->get(route('admin.ventes'))->assertForbidden();

        // Refus motivé, nouvelle déclaration, confirmation
        $this->actingAs($admin)->get(route('fichier.achat', $a))->assertOk();
        Livewire::actingAs($admin)->test(Ventes::class)->assertSee('Livre payant')->assertSeeHtml('et-photo')->assertSeeHtml('tag-elig')->call('ouvrirRefus', $a->id)->call('refuser')->assertHasErrors('motif')
            ->set('motif', 'Référence introuvable.')->call('refuser')->assertHasNoErrors();
        $r->update(['price' => 6000]);
        Livewire::actingAs($s->user)->test(Bibliotheque::class)->call('voir', $r->id)->assertSee('Référence introuvable.')
            ->call('acheter')->set('moyen', 'Espèces')->call('envoyerAchat')->assertHasNoErrors();
        $this->assertSame(6000, (int) $a->fresh()->amount);
        Livewire::actingAs($admin)->test(Ventes::class)->call('valider', $a->id)->assertSee('6 000');
        Notification::assertSentTo($s->user, Avis::class, fn ($n) => $n->title === 'Votre livre est disponible' && $n->mail);
        $this->actingAs($s->user)->get(route('etudiant.ressource', $r))->assertDownload('livre-payant.pdf');
        $this->assertSame($solde, $s->fresh()->balance());   // la scolarité n'est pas touchée

        // L'acheteur garde son livre : hors publication, puis après la formation ; le livre vendu ne se supprime pas
        $r->update(['published' => false]);
        Livewire::actingAs($s->user)->test(Bibliotheque::class)->assertSee('Livre payant');
        $s->update(['access_until' => now()->subDay()->toDateString()]);
        $this->actingAs($s->user->fresh())->get(route('etudiant.ressource', $r))->assertDownload('livre-payant.pdf');
        $this->get(route('etudiant.bibliotheque'))->assertRedirect(route('etudiant.accueil'));
        Livewire::actingAs($admin)->test(AdminBibliotheque::class)->call('supprimer', $r->id);
        $this->assertModelExists($r);
    }
}
