<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SessionExpireeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->app['env'] = 'local';   // Laravel ne contrôle pas le jeton CSRF en environnement « testing »
    }

    public function test_connexion_avec_une_page_perimee(): void
    {
        $s = $this->makeStudent(['CM']);
        $this->post(route('login.attempt'), ['_token' => 'perime', 'login' => $s->user->email, 'password' => 'password'])
            ->assertRedirect(route('login'))->assertSessionHasErrors('login')->assertSessionHasInput('login', $s->user->email)->assertSessionMissing('_old_input.password');
        $this->assertGuest();
        $this->get(route('login'))->assertOk()->assertSee('trop longtemps')->assertSee($s->user->email);
    }

    public function test_deja_connecte_double_clic_ou_autre_onglet(): void
    {
        $s = $this->makeStudent(['CM']);
        $this->actingAs($s->user)->post(route('login.attempt'), ['_token' => 'perime', 'login' => 'x', 'password' => 'y'])->assertRedirect(route('etudiant.accueil'));
        $this->post(route('logout'), ['_token' => 'perime'])->assertRedirect(route('etudiant.accueil'))->assertSessionHas('toast');
        $this->assertAuthenticatedAs($s->user);   // la requête périmée n'est jamais exécutée
    }

    public function test_autres_formulaires_de_compte(): void
    {
        $this->post(route('password.email'), ['_token' => 'perime', 'email' => 'a@b.test'])->assertRedirect(route('password.request'))->assertSessionHasErrors('email');
        $this->post(route('password.update'), ['_token' => 'perime', 'token' => 'abc', 'email' => 'a@b.test', 'activation' => 1])
            ->assertRedirect(route('password.reset', ['token' => 'abc', 'email' => 'a@b.test', 'activation' => 1]));
        $this->post(route('logout'), ['_token' => 'perime'])->assertRedirect(route('login'));
    }

    public function test_connexion_normale_et_page_jamais_mise_en_cache(): void
    {
        $s = $this->makeStudent(['CM']);
        $r = $this->get(route('login'))->assertOk();
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $this->post(route('login.attempt'), ['_token' => session()->token(), 'login' => $s->user->email, 'password' => 'password'])->assertRedirect(route('etudiant.accueil'));
    }
}
