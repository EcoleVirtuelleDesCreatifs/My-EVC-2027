<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ErreursTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_introuvable_affichage_public(): void
    {
        $this->get('/une-page-qui-nexiste-pas')
            ->assertNotFound()
            ->assertSee('Page introuvable')
            ->assertSee('Oups, cette page s’est envolée.');
    }

    public function test_page_introuvable_affichage_myevc(): void
    {
        $this->get('/myevc/une-page-qui-nexiste-pas')
            ->assertNotFound()
            ->assertSee('Cette page n’existe pas dans votre espace MY EVC');
    }

    public function test_page_introuvable_pour_un_etudiant_connecte_renvoi_vers_son_espace(): void
    {
        $this->seedBase();
        $s = $this->makeStudent(['DG']);
        $this->actingAs($s->user)->get('/myevc/une-page-qui-nexiste-pas')
            ->assertNotFound()
            ->assertSee('Revenir à mon espace')
            ->assertSee(route($s->user->homeRoute(), false));
    }

    public function test_page_inexistante_sous_profils_myevc(): void
    {
        $this->seedBase();
        $s = $this->makeStudent(['DG']);
        $this->actingAs($s->user)->get('/myevc/etudiant/un-profil-inexistant')
            ->assertNotFound()
            ->assertSee('MY EVC');
    }

    public function test_acces_interdit_pour_un_etudiant_sur_une_page_admin(): void
    {
        $this->seedBase();
        $s = $this->makeStudent(['DG']);
        $this->actingAs($s->user)->get('/myevc/admin/etudiants')
            ->assertForbidden()
            ->assertSee('Accès refusé')
            ->assertSee('pas ouverte à votre profil');
    }

    public function test_fichier_prive_inexistant_renvoie_une_404_chapee(): void
    {
        $this->seedBase();
        $s = $this->makeStudent(['DG']);
        $this->actingAs($s->user)->get('/myevc/fichiers/depot/999999')
            ->assertNotFound()
            ->assertSee('MY EVC');
    }
}
