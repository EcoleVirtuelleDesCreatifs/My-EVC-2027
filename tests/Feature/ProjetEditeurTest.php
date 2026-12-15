<?php

namespace Tests\Feature;

use App\Livewire\Admin\ProjetEditeur;
use App\Models\Assignment;
use App\Models\Formation;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ProjetEditeurTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_pages_et_liens_du_catalogue_reserves_aux_habilites(): void
    {
        $admin = $this->makeStaff('Super Administrateur');
        $this->actingAs($admin)->get(route('admin.projet.nouveau'))->assertOk()->assertSee('Éditeur de consignes');
        $this->get(route('admin.projets', ['onglet' => 'catalogue']))->assertOk()->assertSee(route('admin.projet.nouveau'), false);
        $student = $this->makeStudent();
        $this->actingAs($student->user)->get(route('admin.projet.nouveau'))->assertForbidden();
    }

    public function test_creation_avec_mise_en_forme_et_nettoyage_du_html(): void
    {
        $admin = $this->makeStaff('Super Administrateur');
        $f = Formation::where('code', 'CM')->firstOrFail();
        Livewire::actingAs($admin)->test(ProjetEditeur::class)
            ->set('p.formation_id', $f->id)->set('p.title', 'Projet éditorial')->set('p.type', 'Débutant')
            ->set('p.brief', '<h2>Objectif</h2><p onclick="alert(1)">Créer <strong>trois posts</strong>.</p><ul><li>Un visuel</li></ul><script>alert(1)</script><a href="javascript:alert(2)">lien</a>')
            ->call('enregistrer')->assertHasNoErrors()->assertRedirect(route('admin.projets', ['onglet' => 'catalogue', 'formation' => $f->id]));
        $this->assertSame('Projet créé.', session('toast'));
        $p = Project::where('title', 'Projet éditorial')->firstOrFail();
        $this->assertSame('html', $p->brief_format);
        $this->assertStringContainsString('<strong>trois posts</strong>', $p->brief);
        $this->assertStringContainsString('<li>Un visuel</li>', $p->brief);
        foreach (['<script', 'onclick', 'javascript:'] as $bad) {
            $this->assertStringNotContainsString($bad, $p->brief);
        }
    }

    public function test_modification_d_un_brief_texte_preserve_les_retours_et_la_formation_cm(): void
    {
        $admin = $this->makeStaff('Super Administrateur');
        $f = Formation::where('code', 'CM')->firstOrFail();
        $p = Project::create(['formation_id' => $f->id, 'title' => 'CM-01', 'type' => 'Débutant', 'brief' => "Consigne une\nConsigne deux <texte>", 'published' => true]);
        $this->actingAs($admin)->get(route('admin.projet.modifier', $p))->assertOk();
        Livewire::actingAs($admin)->test(ProjetEditeur::class, ['project' => $p])->assertSet('projectId', $p->id)
            ->set('p.title', 'CM-01 modifié')->call('enregistrer')->assertHasNoErrors();
        $p->refresh();
        $this->assertSame($f->id, $p->formation_id);
        $this->assertStringContainsString('<br', $p->brief);
        $this->assertStringContainsString('&lt;texte&gt;', $p->brief);
        $this->assertDatabaseCount('projects', 1);
    }

    public function test_consigne_visuellement_vide_ou_trop_longue_refusee(): void
    {
        $admin = $this->makeStaff('Super Administrateur');
        foreach (['<p><br></p>', '<p>&nbsp; &#8203;</p>', '<script>texte</script>', '<p>'.str_repeat('a', 20001).'</p>'] as $brief) {
            Livewire::actingAs($admin)->test(ProjetEditeur::class)->set('p.title', 'Projet')->set('p.type', 'Projet')
                ->set('p.brief', $brief)->call('enregistrer')->assertHasErrors('p.brief');
        }
        $this->assertDatabaseCount('projects', 0);
    }

    public function test_fiche_du_catalogue_structuree_sans_recrire_le_texte_en_base(): void
    {
        $admin = $this->makeStaff('Super Administrateur');
        $f = Formation::where('code', 'CM')->firstOrFail();
        $text = "PROJET CM-01 · Débutant\nDurée indicative : 2 à 4 h\n\nANNONCEUR Mama Kitchen\nPROBLÉMATIQUE Définir la marque\nOBJECTIF Créer une fiche\nINDICATEURS DE\nRÉUSSITE\nFiche validée\nTEXTES FOURNIS Le goût de la maison\nLIVRABLES PDF 2 pages\nRÈGLES DE PRODUCTION COMMUNES\nImages libres de droits\nGrille d’évaluation\nNote sur 20";
        $p = Project::create(['formation_id' => $f->id, 'title' => 'CM-01 — Fiche marque', 'type' => 'Débutant', 'brief' => $text, 'published' => true]);
        $html = $p->briefHtml();
        $this->assertStringContainsString('<table>', $html);
        $this->assertStringContainsString('data-section="problematique"', $html);
        $this->assertStringContainsString('data-section="textes-fournis"', $html);
        $this->assertStringContainsString('INDICATEURS DE RÉUSSITE', $html);
        $this->assertStringContainsString('Images libres de droits', $html);
        $this->assertStringContainsString('Note sur 20', $html);
        $this->assertSame($text, $p->fresh()->brief);
        Livewire::actingAs($admin)->test(ProjetEditeur::class, ['project' => $p])->assertSet('p.brief', $html)
            ->assertSee('project-sheet-header', false)->call('enregistrer')->assertHasNoErrors();
        $p->refresh();
        $this->assertSame('html', $p->brief_format);
        $this->assertStringContainsString('data-section="problematique"', $p->brief);
        $this->assertStringContainsString('<details>', $p->brief);
        $this->assertStringContainsString('Fiche validée', $p->brief);
        $this->assertStringContainsString('Images libres de droits', $p->brief);
        $this->assertSame($f->id, $p->formation_id);
    }

    public function test_ancien_brief_deja_enregistre_en_html_simple_adopte_la_fiche_sans_perte(): void
    {
        $html = "PROJET CM-01 · Débutant<br />\nANNONCEUR Mama Kitchen<br />\nPROBLÉMATIQUE Définir la marque<br />\nOBJECTIF Créer une fiche<br />\nLIVRABLES PDF";
        $p = new Project(['brief_format' => 'html', 'brief' => $html]);
        $this->assertStringContainsString('<table>', $p->briefHtml());
        $this->assertStringContainsString('data-section="problematique"', $p->briefHtml());
        $this->assertStringContainsString('Mama Kitchen', $p->briefHtml());
        $this->assertSame($html, $p->brief);
        $custom = new Project(['brief_format' => 'html', 'brief' => '<h2>Objectif</h2><p>Créer <strong>trois posts</strong>.</p>']);
        $this->assertStringContainsString('<strong>trois posts</strong>', $custom->briefHtml());
        $this->assertStringNotContainsString('<table>', $custom->briefHtml());
    }

    public function test_modele_du_document_vide_ne_suffit_pas_pour_creer_un_projet(): void
    {
        $admin = $this->makeStaff('Super Administrateur');
        Livewire::actingAs($admin)->test(ProjetEditeur::class)->set('p.title', 'CM-02 — Nouveau projet')
            ->call('enregistrer')->assertHasErrors('p.brief');
        $this->assertDatabaseCount('projects', 0);
    }

    public function test_tableaux_conserves_sans_style_script_ou_attribut_evenement(): void
    {
        $html = \App\Support\ProjectBrief::sanitize('<table style="background:red"><tbody><tr data-section="problematique" onclick="alert(1)"><th scope="row">PROBLÉMATIQUE</th><td>Texte <strong>important</strong><script>alert(2)</script></td></tr></tbody></table>');
        $this->assertStringContainsString('<table>', $html);
        $this->assertStringContainsString('data-section="problematique"', $html);
        $this->assertStringContainsString('<strong>important</strong>', $html);
        foreach (['style=', 'onclick=', '<script', 'alert('] as $bad) {
            $this->assertStringNotContainsString($bad, $html);
        }
    }

    public function test_formation_d_un_projet_attribue_non_modifiable_et_rendu_etudiant_securise(): void
    {
        $admin = $this->makeStaff('Super Administrateur');
        $s = $this->makeStudent(['CM']);
        $f = $s->formations->first();
        $p = Project::create(['formation_id' => $f->id, 'title' => 'Projet CM', 'type' => 'Projet', 'brief_format' => 'html',
            'brief' => '<h2>Livrables</h2><p><strong>Deux posts</strong></p><img src=x onerror="alert(1)"><script>alert(2)</script>', 'published' => true]);
        $a = Assignment::create(['project_id' => $p->id, 'student_id' => $s->id, 'due_on' => now()->addDays(3)]);
        Livewire::actingAs($admin)->test(ProjetEditeur::class, ['project' => $p])
            ->set('p.formation_id', Formation::where('code', 'DG')->value('id'))->call('enregistrer')->assertHasErrors('p.formation_id');
        $this->actingAs($s->user)->get(route('etudiant.projet', $a))->assertOk()
            ->assertSee('<strong>Deux posts</strong>', false)->assertDontSee('onerror=', false)->assertDontSee('<script>alert(2)', false);
        $this->assertSame($f->id, $p->fresh()->formation_id);
    }

    public function test_rubriques_vides_retirees_a_l_enregistrement(): void
    {
        $admin = $this->makeStaff('Super Administrateur');
        Livewire::actingAs($admin)->test(ProjetEditeur::class)->set('p.title', 'DG-01 — Logo')
            ->set('p.brief', '<table><tbody><tr data-section="rubrique"><th scope="row">CIBLE</th><td><p><br></p></td></tr><tr data-section="rubrique"><th scope="row">MISSION</th><td><p>Créer un logo</p></td></tr></tbody></table>')
            ->call('enregistrer')->assertHasNoErrors();
        $brief = Project::firstOrFail()->brief;
        $this->assertStringNotContainsString('CIBLE', $brief);
        $this->assertStringContainsString('Créer un logo', $brief);
    }

    public function test_fichiers_joints_ajoutes_telecharges_puis_retires(): void
    {
        Storage::fake('local');
        $admin = $this->makeStaff('Super Administrateur');
        $s = $this->makeStudent(['CM']);
        $autre = $this->makeStudent(['CM']);
        $f = $s->formations->first();
        Livewire::actingAs($admin)->test(ProjetEditeur::class)
            ->set('p.formation_id', $f->id)->set('p.title', 'CM-01 — Menu')->set('p.brief', '<p>Créer un menu</p>')
            ->set('nouveaux', [UploadedFile::fake()->create('Logo client.pdf', 20), UploadedFile::fake()->create('script.php', 1)])
            ->assertHasErrors('fichiers')->assertCount('fichiers', 1)->assertSee('Logo client.pdf')
            ->set('nouveaux', [UploadedFile::fake()->create('textes.docx', 10)])->assertCount('fichiers', 2)
            ->call('enregistrer')->assertHasNoErrors()->assertReturned(true);
        $p = Project::firstOrFail();
        $this->assertSame(['Logo client.pdf', 'textes.docx'], $p->files->pluck('original_name')->all());
        $file = $p->files->first();
        Storage::disk('local')->assertExists($file->path);

        $a = Assignment::create(['project_id' => $p->id, 'student_id' => $s->id, 'due_on' => now()->addDays(3)]);
        $this->actingAs($s->user)->get(route('etudiant.projet', $a))->assertOk()->assertSee('Logo client.pdf');
        $this->get(route('fichier.projet', $file))->assertOk()->assertDownload('Logo client.pdf');
        $this->actingAs($autre->user)->get(route('fichier.projet', $file))->assertForbidden();
        $this->actingAs($this->makeStaff('formateur', 'CM'))->get(route('fichier.projet', $file))->assertOk();
        $this->actingAs($this->makeStaff('formateur', 'DG'))->get(route('fichier.projet', $file))->assertForbidden();

        $edit = Livewire::actingAs($admin)->test(ProjetEditeur::class, ['project' => $p])->call('basculerRetrait', $file->id);
        Storage::disk('local')->assertExists($file->path);
        $edit->call('enregistrer')->assertHasNoErrors();
        $this->assertSame(['textes.docx'], $p->files()->pluck('original_name')->all());
        Storage::disk('local')->assertMissing($file->path);
    }

    public function test_nombre_de_fichiers_limite_et_retrait_limite_au_projet(): void
    {
        Storage::fake('local');
        $admin = $this->makeStaff('Super Administrateur');
        $f = Formation::where('code', 'CM')->firstOrFail();
        [$p, $q] = collect(['A', 'B'])->map(fn ($t) => Project::create(['formation_id' => $f->id, 'title' => $t, 'type' => 'Projet', 'brief' => 'Texte', 'published' => true]))->all();
        foreach (range(1, 19) as $i) {
            $p->files()->create(['path' => "projets/a$i", 'original_name' => "$i.pdf", 'size' => 1]);
        }
        $etranger = $q->files()->create(['path' => 'projets/b', 'original_name' => 'b.pdf', 'size' => 1]);
        Livewire::actingAs($admin)->test(ProjetEditeur::class, ['project' => $p])->call('basculerRetrait', $etranger->id)
            ->set('nouveaux', [UploadedFile::fake()->create('x.pdf', 1), UploadedFile::fake()->create('y.pdf', 1)])
            ->assertHasErrors('fichiers')->assertCount('fichiers', 1)->call('enregistrer')->assertHasNoErrors();
        $this->assertSame(20, $p->files()->count());
        $this->assertModelExists($etranger);
    }

    public function test_nouveau_projet_en_page_libre_avec_images_dans_le_texte(): void
    {
        Storage::fake('local');
        $admin = $this->makeStaff('Super Administrateur');
        $s = $this->makeStudent(['CM']);
        $autre = $this->makeStudent(['CM']);
        $edit = Livewire::actingAs($admin)->test(ProjetEditeur::class)->assertSet('p.brief', '')->assertSee('pe-article', false)
            ->set('nouvellesImages', [UploadedFile::fake()->image('moodboard.jpg', 40, 30), UploadedFile::fake()->create('faux.png', 5, 'text/html')])
            ->assertHasErrors('images')->assertCount('images', 1);
        $temp = \App\Support\ProjectBrief::TEMP_IMAGE.rawurlencode($edit->get('images')[0]->getFilename());
        $edit->set('p.formation_id', $s->formations->first()->id)->set('p.title', 'CM-02 — Article')
            ->set('p.brief', '<p>Contexte</p><p><img src="'.$temp.'" alt="Planche" onerror="alert(1)"></p><img src="https://pirate.test/x.png"><img src="/myevc/deconnexion">')
            ->call('enregistrer')->assertHasNoErrors();
        $p = Project::firstOrFail();
        $image = $p->images()->firstOrFail();
        $url = route('fichier.projet.image', $image, false);
        $this->assertStringContainsString('<img src="'.$url.'" alt="Planche">', $p->brief);
        $this->assertSame(1, substr_count($p->brief, '<img'));
        $this->assertCount(0, $p->files);

        $a = Assignment::create(['project_id' => $p->id, 'student_id' => $s->id, 'due_on' => now()->addDays(3)]);
        $this->actingAs($s->user)->get(route('etudiant.projet', $a))->assertOk()->assertSee('src="'.$url.'"', false);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($autre->user)->get($url)->assertForbidden();

        Livewire::actingAs($admin)->test(ProjetEditeur::class, ['project' => $p])->call('enregistrer')->assertHasNoErrors();
        $this->assertModelExists($image);
        Livewire::actingAs($admin)->test(ProjetEditeur::class, ['project' => $p->fresh()])->set('p.brief', '<p>Sans image</p>')->call('enregistrer')->assertHasNoErrors();
        $this->assertModelMissing($image);
        Storage::disk('local')->assertMissing($image->path);
    }

    public function test_texte_libre_mis_en_page_pour_tous_les_comptes_sans_modifier_la_base(): void
    {
        $brief = '<b>Votre mission</b><div>Reproduisez le logo « NCI ».</div><div><br /></div><div><b>Consignes de réalisation</b></div>'
            .'<div>1. Préparez.</div><div>2. Dessinez &lt;à la main&gt;.</div><div><br /></div><div><b>Lien :</b> https://www.youtube.com/watch?v=a&amp;t=5s</div><div>- AI</div><div>- PNG</div><div>Salon 2026</div>';
        foreach (['DG', 'CM', 'GIA'] as $code) {
            $s = $this->makeStudent([$code]);
            $p = Project::create(['formation_id' => $s->formations->first()->id, 'title' => 'Brief libre '.$code, 'type' => 'Personnel', 'brief_format' => 'html', 'brief' => $brief, 'published' => true]);
            $a = Assignment::create(['project_id' => $p->id, 'student_id' => $s->id, 'due_on' => now()->addDays(3)]);
            $this->actingAs($s->user)->get(route('etudiant.projet', $a))->assertOk()
                ->assertSee('is-article', false)->assertSee('<h3>Votre mission</h3><p>Reproduisez le logo « NCI ».</p><h3>Consignes de réalisation</h3>', false)
                ->assertSee('<ol><li>Préparez.</li><li>Dessinez &lt;à la main&gt;.</li></ol>', false)
                ->assertSee('<a href="https://www.youtube.com/watch?v=a&amp;t=5s">', false)
                ->assertSee('<ul><li>AI</li><li>PNG</li></ul><p>Salon 2026</p>', false);
            $this->assertSame($brief, $p->fresh()->brief);
            $this->assertSame('<h3>MISSION</h3><p>Créer 3 affiches.</p><ul><li><strong>logo.ai</strong> : Source</li><li><strong>logo.png</strong> : Final</li></ul>',
                \App\Support\ProjectBrief::article("MISSION<br />\n<br />\nCréer 3 affiches.<br />\n<br />\nlogo.ai\tSource<br />\nlogo.png\tFinal"));
            $this->assertSame($p->briefHtml(), \App\Support\ProjectBrief::article($p->briefHtml()));
        }
    }
}
