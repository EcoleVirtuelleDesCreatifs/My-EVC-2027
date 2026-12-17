<?php

namespace Tests\Feature;

use App\Livewire\Admin\ActualiteEditeur;
use App\Livewire\Admin\Actualites;
use App\Models\News;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ActualitesEditorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        Storage::fake('public');
        $this->actingAs($this->makeStaff('Super Administrateur'));
    }

    private function article(array $plus = []): News
    {
        return News::create($plus + ['title' => 'Texte existant', 'slug' => 'texte-existant', 'category' => 'Événements', 'excerpt' => 'Résumé', 'body' => '<p>Texte</p>', 'cover' => '/image.jpg']);
    }

    public function test_publier_garde_la_mise_en_forme_et_filtre_le_html_dangereux(): void
    {
        Livewire::test(ActualiteEditeur::class)->assertSee('Mise en forme du texte')
            ->set('n.title', 'Nouvelle actualité éditoriale')->set('n.excerpt', 'Le chapeau de notre actualité.')
            ->set('n.body', '<h2>Nos résultats</h2><p><strong>Bravo</strong> à tous.</p><hr><ul><li>Un projet</li></ul><a href="https://example.test/formation">Formation</a><script>alert(1)</script><img src=x onerror=alert(1)><img src="https://ailleurs.test/a.jpg"><img src="/storage/actualites/../secret.jpg"><a href="javascript:alert(1)">Interdit</a>')
            ->set('couverture', UploadedFile::fake()->image('couverture.jpg'))->call('publier')->assertHasNoErrors()->assertRedirect(route('admin.actualites'));
        $news = News::where('slug', 'nouvelle-actualite-editoriale')->firstOrFail();
        foreach (['<h2>Nos résultats</h2>', '<strong>Bravo</strong>', '<hr', '<ul><li>Un projet</li></ul>', 'https://example.test/formation'] as $expected) {
            $this->assertStringContainsString($expected, $news->body);
        }
        foreach (['<script', '<img', 'javascript:', 'onerror'] as $bad) {
            $this->assertStringNotContainsString($bad, $news->body);
        }
        Storage::disk('public')->assertExists(str_replace('/storage/', '', $news->cover));
        $this->get(route('site.actualite', $news))->assertOk()->assertSee('<h2>Nos résultats</h2>', false)->assertDontSee('javascript:', false);
    }

    public function test_les_images_du_texte_sont_rangees_une_seule_fois_et_affichees_sur_le_site(): void
    {
        $page = Livewire::test(ActualiteEditeur::class)->set('n.title', 'Avec image')->set('n.excerpt', 'Résumé')
            ->set('couverture', UploadedFile::fake()->image('c.jpg'))->set('nouvellesImages', [UploadedFile::fake()->image('photo.jpg')]);
        $nom = $page->get('images')[0]->getFilename();
        $body = '<p>Avant</p><p><img src="/image-temporaire/'.rawurlencode($nom).'" alt="Remise des certificats"></p>';
        $page->set('n.body', $body)->call('enregistrerBrouillon', true)->assertHasNoErrors();
        // Le navigateur garde l'adresse provisoire : elle doit rester comprise aux enregistrements suivants.
        $page->set('n.body', $body.'<p>Après</p>')->call('enregistrerBrouillon', true)->call('publier')->assertHasNoErrors();
        $this->assertCount(1, Storage::disk('public')->files('actualites/images'));
        $news = News::where('title', 'Avec image')->sole();
        $this->assertMatchesRegularExpression('#<img src="/storage/actualites/images/\w+\.jpg" alt="Remise des certificats">#', $news->body);
        $this->get(route('site.actualite', $news))->assertOk()->assertSee('<img loading="lazy" decoding="async" src="/storage/actualites/images/', false);
        Livewire::test(ActualiteEditeur::class, ['id' => $news->id])->assertSet('n.body', $news->body);
    }

    public function test_un_fichier_qui_n_est_pas_une_image_est_refuse(): void
    {
        Livewire::test(ActualiteEditeur::class)->set('nouvellesImages', [UploadedFile::fake()->create('page.html', 10, 'text/html')])->assertHasErrors('images')->assertSet('images', [])
            ->set('couverture', UploadedFile::fake()->create('virus.svg', 10, 'image/svg+xml'))->assertHasErrors('couverture')->assertSet('couverture', null);
    }

    public function test_le_brouillon_s_enregistre_avec_un_titre_seul_et_reste_invisible(): void
    {
        $page = Livewire::test(ActualiteEditeur::class)->set('n.title', 'Une idée')->call('enregistrerBrouillon', true)->assertHasNoErrors()
            ->set('n.title', 'Une idée précisée')->call('enregistrerBrouillon', true);
        $news = News::where('title', 'like', 'Une idée%')->sole();
        $this->assertSame('une-idee-precisee', $news->slug);
        $this->assertNull($news->published_at);
        $this->get('/actualites/'.$news->slug)->assertNotFound();
        $this->get(route('admin.actualites', ['etat' => 'brouillons']))->assertOk()->assertSee('Une idée précisée');
        $page->call('publier')->assertHasErrors(['n.excerpt', 'n.body', 'couverture']);
        $this->assertNull($news->fresh()->published_at);
        $page->set('n.featured', true)->call('enregistrerBrouillon');
    }

    public function test_un_brouillon_a_la_une_ne_retire_pas_l_article_en_place(): void
    {
        $une = $this->article(['published_at' => now()->subDay(), 'featured' => true]);
        $page = Livewire::test(ActualiteEditeur::class)->set('n.title', 'Suivant')->set('n.featured', true)->call('enregistrerBrouillon');
        $this->assertTrue($une->fresh()->featured);
        $page->set('n.excerpt', 'Résumé')->set('n.body', '<p>Texte</p>')->set('couverture', UploadedFile::fake()->image('c.jpg'))->call('publier')->assertHasNoErrors();
        $this->assertFalse($une->fresh()->featured);
    }

    public function test_modifier_un_article_en_ligne_garde_son_adresse_et_sa_date(): void
    {
        $date = now()->subDays(3)->startOfSecond();
        $news = $this->article(['published_at' => $date, 'views' => 12, 'body' => "Première ligne\nSeconde ligne\n\nDeuxième paragraphe<script>alert(1)</script>"]);
        $news->update(['body' => "Première ligne\nSeconde ligne\n\nDeuxième paragraphe"]);
        $page = Livewire::test(ActualiteEditeur::class, ['id' => $news->id])
            ->assertSet('n.body', "<p>Première ligne<br />\nSeconde ligne</p>\n<p>Deuxième paragraphe</p>")->assertSet('n.newsletter', false)
            ->set('n.title', 'Titre corrigé')->set('n.body', '<p>Texte modifié</p>')->call('publier')->assertHasNoErrors();
        $news->refresh();
        $this->assertSame(['Titre corrigé', 'texte-existant', '<p>Texte modifié</p>'], [$news->title, $news->slug, $news->body]);
        $this->assertTrue($date->equalTo($news->published_at));
        $page->call('enregistrerBrouillon', true)->assertStatus(409);
        Livewire::test(ActualiteEditeur::class, ['id' => $news->id])->call('depublier');
        $news->refresh();
        $this->assertNull($news->published_at);
        $this->assertSame(['texte-existant', 12], [$news->slug, (int) $news->views]);
    }

    public function test_un_contenu_vide_ou_uniquement_dangereux_est_refuse(): void
    {
        foreach (['<p><br></p>', '<p>&nbsp;</p>', '<script>alert(1)</script>'] as $body) {
            Livewire::test(ActualiteEditeur::class)->set('n.title', 'Publication vide')->set('n.excerpt', 'Résumé')
                ->set('n.body', $body)->set('couverture', UploadedFile::fake()->image('image.jpg'))->call('publier')->assertHasErrors('n.body');
        }
        $this->assertFalse(News::where('title', 'Publication vide')->exists());
    }

    public function test_l_editeur_s_ouvre_depuis_les_actualites_et_reste_reserve_aux_personnes_autorisees(): void
    {
        $news = $this->article();
        $this->get(route('admin.actualites'))->assertOk()->assertSee('Rédiger un article')->assertDontSee('Éditeur d’article')->assertSee(route('admin.actualite.modifier', $news->id), false);
        $this->get(route('admin.actualite.nouvelle'))->assertOk();
        $this->get(route('admin.actualite.modifier', $news->id))->assertOk();
        Livewire::test(Actualites::class)->set('q', 'introuvable')->assertSee('Aucun article ne correspond')->set('q', 'existant')->assertSee('Texte existant');
        $this->actingAs($this->makeStudent()->user)->get(route('admin.actualite.nouvelle'))->assertForbidden();
    }

    public function test_aucun_texte_n_est_perdu_avec_une_balise_inconnue(): void
    {
        foreach (['<p><span style="color:red">Mot</span></p>', '<p><font>Mot</font></p>', '<section><p>Mot</p></section>', '<h1>Mot</h1>', '<p><code>Mot</code></p>', '<figure><figcaption>Mot</figcaption></figure>', '<p><s>Mot</s></p>'] as $html) {
            foreach ([\App\Support\ProjectBrief::sanitize($html), News::sanitizeBody($html), \App\Support\TexteRiche::nettoyer($html)] as $propre) {
                $this->assertStringContainsString('Mot', $propre, $html);
                $this->assertStringNotContainsString('style', $propre);
            }
        }
        $this->assertSame('', \App\Support\TexteRiche::nettoyer('<style>Mot</style><script>Mot</script>'));
    }
}
