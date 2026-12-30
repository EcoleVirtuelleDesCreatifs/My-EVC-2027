<?php

namespace Tests\Feature;

use App\Models\Resource;
use App\Support\DecorLivre;
use App\Support\PresentationLivre;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Vitrine et page d'un livre : couleurs tirées de la couverture, découpage de la présentation. */
class DesignLivresTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        Storage::fake('public');
    }

    private function livre(string $titre, array $x = []): Resource
    {
        return Resource::create($x + ['category' => 'ebooks', 'title' => $titre, 'description' => 'Un livre.', 'format' => 'PDF', 'path' => 'a.pdf', 'price' => 2500, 'pages' => 484]);
    }

    private function couverture(string $nom, array $fond, array $motif): string
    {
        $im = imagecreatetruecolor(200, 300);
        imagefill($im, 0, 0, imagecolorallocate($im, ...$fond));
        imagefilledrectangle($im, 60, 90, 140, 200, imagecolorallocate($im, ...$motif));
        ob_start();
        imagepng($im);
        Storage::disk('public')->put($nom, ob_get_clean());

        return '/storage/'.$nom;
    }

    public function test_le_decor_reste_lisible_quelle_que_soit_la_couverture(): void
    {
        foreach ([[5, 5, 5], [250, 245, 235], [128, 128, 128], [200, 30, 40], [20, 150, 80], [240, 210, 40]] as $i => $fond) {
            foreach ([[220, 40, 40], [30, 200, 90], [40, 60, 200]] as $j => $motif) {
                $d = DecorLivre::pour($this->livre("L$i$j", ['cover_image' => $this->couverture("c$i$j.png", $fond, $motif)]));
                $f = DecorLivre::rvb($d['fond']);
                $this->assertGreaterThan(7, DecorLivre::contraste(DecorLivre::rvb($d['encre']), $f), json_encode([$fond, $d]));
                $this->assertGreaterThanOrEqual(4.5, DecorLivre::contraste(DecorLivre::rvb($d['vif']), $f), json_encode([$fond, $motif, $d]));
                $this->assertSame(1.5, $d['ratio']);
            }
        }
    }

    public function test_couverture_absente_ou_illisible(): void
    {
        Storage::disk('public')->put('casse.webp', 'pas une image');
        foreach ([null, '/storage/casse.webp', '/storage/absente.webp'] as $c) {
            $r = $this->livre('Livre '.md5((string) $c), ['cover_image' => $c]);
            $this->assertMatchesRegularExpression('/^--fond:#[0-9a-f]{6};--encre:#[0-9a-f]{6};--vif:#[0-9a-f]{6};--ratio:[\d.]+;--ep:45px$/', DecorLivre::style($r));
            $this->get($r->lienPublic())->assertOk();
        }
        $this->get('/livres')->assertOk()->assertSee('Tous les livres');
    }

    public function test_presentation_decoupee(): void
    {
        $r = $this->livre("LA PORTE D'APRÈS", ['details' => '<p><strong>La Porte d’Après – Choisir sa voie</strong></p><p>Intro du livre.</p><p><strong>Au programme :</strong></p><ul><li>Un</li></ul><p>Auteur : Bilé Bossombra<br>Langue : Français</p>']);
        $p = PresentationLivre::lire($r);
        $this->assertSame('Choisir sa voie', $p['sousTitre']);
        $this->assertSame(['Auteur' => 'Bilé Bossombra', 'Langue' => 'Français'], $p['fiche']);
        $this->assertStringContainsString('<h2>Au programme</h2>', $p['texte']);
        $this->assertStringNotContainsString('Auteur :', $p['texte']);
        $html = $this->get($r->lienPublic())->assertOk()->assertSee('Choisir sa voie')->assertSee('Intro du livre.')->assertSee('livres.css', false)->getContent();
        $this->assertSame(1, substr_count($html, '<h1'));
    }

    public function test_presentation_ecrite_autrement_reste_entiere(): void
    {
        $r = $this->livre('Mon guide', ['details' => '<p>Un texte – avec un tiret, sans fiche.</p><p>Suite.</p>']);
        $p = PresentationLivre::lire($r);
        $this->assertNull($p['sousTitre']);
        $this->assertSame([], $p['fiche']);
        $this->assertStringContainsString('avec un tiret', $p['texte']);
        $this->assertStringContainsString('Suite.', $p['texte']);
    }

    public function test_etagere_de_l_accueil(): void
    {
        $this->get('/')->assertOk()->assertDontSee('id="etagere"', false);
        foreach (range(1, 9) as $i) {
            $this->livre("Tome $i", ['pages' => 450]);
        }
        $html = $this->get('/')->assertOk()->assertSee('Voir tous les livres')->assertSee('livres.css', false)->assertSee('livres.js', false)
            ->assertSee('450 pages, livre numérique')->assertSee('5 000 FCFA')->getContent();
        $this->assertSame(8, substr_count($html, 'class="etag-livre"'));
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(7, preg_match_all('/data-fiche="\d" +inert/', $html));
    }
}
