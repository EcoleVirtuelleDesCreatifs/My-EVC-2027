<?php

namespace Tests\Feature;

use App\Livewire\Etudiant\QuizPassage;
use App\Livewire\Etudiant\Reco;
use App\Livewire\Etudiant\Video as VideoPage;
use App\Livewire\Gestion\QuizEditeur;
use App\Livewire\Gestion\RecoFiche;
use App\Livewire\Gestion\WebTv;
use App\Livewire\Shared\Messagerie;
use App\Models\Conversation;
use App\Models\Formation;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\RecoProject;
use App\Models\Video;
use App\Services\MessagingService;
use App\Services\QuizService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ModulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        Storage::fake('local');
    }

    private function quiz(string $code = 'DG', array $attrs = []): Quiz
    {
        $q = Quiz::create($attrs + ['formation_id' => Formation::where('code', $code)->value('id'), 'title' => 'QCM test', 'duration_min' => 10, 'attempts_allowed' => 2, 'pass_percent' => 60, 'published' => true]);
        foreach ([['A ?', ['oui', 'non'], 0], ['B ?', ['x', 'y', 'z'], 2], ['C ?', ['1', '2'], 1]] as $i => [$t, $o, $a]) {
            $q->questions()->create(['text' => $t, 'options' => $o, 'answer' => $a, 'position' => $i]);
        }

        return $q->load('questions');
    }

    /* ---------------- Web TV ---------------- */

    public function test_web_tv_publication_lecture_et_acces(): void
    {
        $trainer = $this->makeStaff('formateur', 'DG');
        $s = $this->makeStudent(['DG']);
        $other = $this->makeStudent(['CM']);

        Livewire::actingAs($trainer)->test(WebTv::class)->call('creer')
            ->set('v.title', 'Tutoriel calques')->set('v.source', 'fichier')->set('fichier', UploadedFile::fake()->create('calques.mp4', 900, 'video/mp4'))
            ->call('enregistrer')->assertHasNoErrors();
        $v = Video::firstOrFail();
        Storage::disk('local')->assertExists($v->path);
        $this->assertSame(1, $s->user->notifications()->count());

        $this->actingAs($s->user)->get(route('etudiant.video', $v))->assertOk()->assertSee('Tutoriel calques');
        $this->actingAs($s->user)->get(route('fichier.video', $v))->assertOk();
        $this->actingAs($other->user)->get(route('etudiant.video', $v))->assertForbidden();
        $this->actingAs($other->user)->get(route('fichier.video', $v))->assertForbidden();

        Livewire::actingAs($s->user)->test(VideoPage::class, ['video' => $v])->call('progression', 50, 100)->call('progression', 95, 100);
        $p = $v->progress()->where('student_id', $s->id)->first();
        $this->assertSame(95, $p->percent);
        $this->assertNotNull($p->completed_at);
        $this->assertSame(1, $v->fresh()->views_count);
    }

    public function test_la_page_certificats_indique_si_le_compte_est_actif(): void
    {
        $s = $this->makeStudent(['CM']);
        $admin = $this->makeStaff('Super Administrateur');
        $s->user->forceFill(['email_verified_at' => null])->save();
        Livewire::actingAs($admin)->test(\App\Livewire\Admin\Certificats::class)->assertSee("En attente d'activation");
        $s->user->forceFill(['email_verified_at' => now()])->save();
        Livewire::actingAs($admin)->test(\App\Livewire\Admin\Certificats::class)->assertSee('Compte activé')->assertDontSee("En attente d'activation");
    }

    public function test_confirmation_certificat_sans_selection_ne_provoque_pas_d_erreur_serveur(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $admin = $this->makeStaff('Super Administrateur');
        foreach ([null, '', '12', '12-abc', '0-1'] as $selection) {
            Livewire::actingAs($admin)->test(\App\Livewire\Admin\Certificats::class)
                ->set('delivrer', $selection)->call('confirmer')->assertHasErrors('delivrer');
        }
        $this->assertDatabaseCount('certificates', 0);
        \Illuminate\Support\Facades\Notification::assertNothingSent();
    }

    public function test_decision_du_jury_transmet_sans_delivrer_ni_notifier_avant_publication(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $s = $this->makeStudent(['CM']);
        $admin = $this->makeStaff('Super Administrateur');
        $fid = $s->formations->first()->id;
        config(['services.registre.url' => 'https://registre.example.test', 'services.registre.token' => str_repeat('a', 64)]);
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response([
            'id' => 41, 'type' => 'certificat', 'formation' => 'CM', 'matricule' => $s->matricule,
            'statut' => 'brouillon', 'reference' => null, 'pdf_disponible' => false,
        ], 200)]);
        $page = Livewire::actingAs($admin)->test(\App\Livewire\Admin\Certificats::class)
            ->call('ouvrir', $s->id, $fid)->assertHasNoErrors()->assertSet('delivrer', $s->id.'-'.$fid)
            ->assertSee('Transmettre au registre officiel')->assertSee('wire:loading.attr="disabled"', false);
        // Conditions manquantes : la transmission est bloquée sans confirmation explicite
        $page->call('confirmer')->assertHasErrors('confirmerManquants')->assertSet('delivrer', $s->id.'-'.$fid);
        $page->set('confirmerManquants', true)->call('confirmer')->assertHasNoErrors()->assertSet('delivrer', null)->assertSee('Dossier reçu par le registre');
        $page->call('confirmer')->assertHasErrors('delivrer');
        $page->call('ouvrir', $s->id, $fid)->set('confirmerManquants', true)->call('confirmer')->assertHasNoErrors();
        $this->assertDatabaseCount('certificates', 0);
        $this->assertDatabaseCount('certificate_requests', 1);
        \Illuminate\Support\Facades\Notification::assertNothingSent();
    }

    public function test_conditions_certificats_admin_visibles_et_completes(): void
    {
        $this->makeStudent(['CM']);
        $admin = $this->makeStaff('Super Administrateur');
        $this->actingAs($admin)->get(route('admin.certificats'))->assertOk()
            ->assertSee('Formation soldée')->assertSee('RECO 60 évalué')->assertSee('Toutes les séances réalisées')
            ->assertSee('Éligibilité en cours')->assertSee('Il reste')->assertSee('elig-l', false);
        Livewire::actingAs($admin)->test(\App\Livewire\Admin\Certificats::class)->set('etat', 'eligible')->assertSee('Aucun étudiant ici')
            ->set('etat', 'encours')->assertSee('Décision du jury')->set('q', 'personne de ce nom')->assertDontSee('Décision du jury');
    }

    public function test_lecteur_youtube_et_acces_direct_sans_parametres_de_playlist(): void
    {
        $s = $this->makeStudent(['CM']);
        $v = Video::create(['formation_id' => Formation::where('code', 'CM')->value('id'), 'title' => 'Vidéo YouTube',
            'module' => 'Tutoriels', 'source' => 'youtube', 'url' => 'https://www.youtube.com/watch?v=VrPKpng-TrI&list=RDVrPKpng-TrI&start_radio=1', 'published' => true]);
        $this->assertSame('https://www.youtube.com/watch?v=VrPKpng-TrI', $v->externalUrl());
        $this->actingAs($s->user)->get(route('etudiant.video', $v))->assertOk()
            ->assertSee('referrerpolicy="strict-origin-when-cross-origin"', false)
            ->assertSee('Regarder sur YouTube')->assertSee($v->externalUrl(), false)
            ->assertSee('https://www.youtube-nocookie.com/embed/VrPKpng-TrI', false);
        $this->assertNull((new Video(['source' => 'fichier']))->externalUrl());
    }

    public function test_lien_youtube_valide_et_converti(): void
    {
        $trainer = $this->makeStaff('formateur', 'DG');
        Livewire::actingAs($trainer)->test(WebTv::class)->call('creer')->set('v.title', 'Masterclass')->set('v.source', 'youtube')
            ->set('v.url', 'https://example.com/pas-youtube')->call('enregistrer')->assertHasErrors('v.url')
            ->set('v.url', 'https://youtu.be/dQw4w9WgXcQ')->call('enregistrer')->assertHasNoErrors();
        $this->assertStringContainsString('youtube-nocookie.com/embed/dQw4w9WgXcQ', Video::firstOrFail()->embedUrl());
    }

    /* ---------------- QCM ---------------- */

    public function test_un_certificat_delivre_reste_visible_dans_le_suivi(): void
    {
        $s = $this->makeStudent(['CM']);
        \App\Models\Certificate::create(['code' => 'EVC-CM-2026-0042', 'student_id' => $s->id,
            'formation_id' => $s->formations->first()->id, 'issued_on' => now(), 'appreciation' => 'Très bien']);

        Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(\App\Livewire\Admin\Certificats::class)
            ->assertSee('Certificat délivré')->assertSee('EVC-CM-2026-0042')
            ->assertDontSee('Décision du jury');
    }

    public function test_un_quiz_peut_etre_supprime_avec_ses_passages(): void
    {
        $s = $this->makeStudent(['DG']);
        $q = $this->quiz();
        $svc = app(QuizService::class);
        $svc->submit($svc->start($q, $s), $q->questions->mapWithKeys(fn ($x) => [$x->id => 0])->all());
        $this->assertDatabaseHas('quiz_attempts', ['quiz_id' => $q->id]);

        Livewire::actingAs($this->makeStaff('Super Administrateur'))->test(\App\Livewire\Gestion\Quiz::class)
            ->call('supprimer', $q->id)->assertHasNoErrors();

        $this->assertDatabaseMissing('quizzes', ['id' => $q->id]);
        $this->assertDatabaseMissing('quiz_questions', ['quiz_id' => $q->id]);
        $this->assertDatabaseMissing('quiz_attempts', ['quiz_id' => $q->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Quiz supprimé']);
    }

    public function test_quiz_correction_tentatives_et_temps(): void
    {
        $s = $this->makeStudent(['DG']);
        $q = $this->quiz();
        $svc = app(QuizService::class);
        [$a, $b, $c] = $q->questions;

        $att = $svc->start($q, $s);
        $this->assertSame($att->id, $svc->start($q, $s)->id, 'une tentative ouverte est reprise');
        $att = $svc->submit($att, [$a->id => 0, $b->id => 0, $c->id => 0]);
        $this->assertSame([1, 3, 33], [$att->score, $att->total, $att->percent]);
        $this->assertFalse($att->passed());

        // Deuxième tentative expirée : soumise automatiquement avec les réponses enregistrées
        $att2 = $svc->start($q, $s);
        $att2->update(['answers' => [$a->id => 1], 'started_at' => now()->subMinutes(30)]);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try {
            $svc->start($q, $s);
        } finally {
            $this->assertNotNull($att2->fresh()->submitted_at);
            $this->assertSame(0, $att2->fresh()->score);
            $this->assertSame(2, QuizAttempt::where('student_id', $s->id)->count(), 'pas de 3e tentative');
        }
    }

    public function test_passage_du_quiz_depuis_l_interface(): void
    {
        $s = $this->makeStudent(['DG']);
        $q = $this->quiz();
        [$a, $b, $c] = $q->questions;
        Livewire::actingAs($s->user)->test(QuizPassage::class, ['quiz' => $q])->call('commencer')
            ->call('repondre', $a->id, 0)->call('repondre', $b->id, 2)->call('repondre', $c->id, 1)->call('soumettre')->assertSee('100 %');
        $this->assertSame(100, QuizAttempt::firstOrFail()->percent);
        // La bonne réponse n'est jamais envoyée au navigateur pendant le passage
        $this->assertFalse(str_contains(json_encode(Livewire::actingAs($s->user)->test(QuizPassage::class, ['quiz' => $this->quiz()])->call('commencer')->snapshot), '"answer"'));
    }

    public function test_quiz_hors_formation_ou_brouillon_inaccessible(): void
    {
        $s = $this->makeStudent(['CM']);
        $this->actingAs($s->user)->get(route('etudiant.quiz.passer', $this->quiz('DG')))->assertForbidden();
        $s2 = $this->makeStudent(['DG']);
        $this->actingAs($s2->user)->get(route('etudiant.quiz.passer', $this->quiz('DG', ['published' => false])))->assertForbidden();
    }

    public function test_editeur_de_quiz_et_portee_formateur(): void
    {
        $trainer = $this->makeStaff('formateur', 'DG');
        $q = $this->quiz('DG', ['published' => false]);
        Livewire::actingAs($trainer)->test(QuizEditeur::class, ['quiz' => $q])->call('nouvelleQuestion')
            ->set('qq.text', 'Nouvelle ?')->set('qq.options', ['a', ''])->call('enregistrerQuestion')->assertHasErrors('qq.options.1')
            ->set('qq.options', ['a', 'b', 'c'])->set('qq.answer', 2)->call('enregistrerQuestion')->assertHasNoErrors()->call('publier');
        $this->assertSame(4, $q->questions()->count());
        $this->assertTrue($q->fresh()->published);

        $cm = $this->makeStaff('formateur', 'CM');
        $this->actingAs($cm)->get(route('formateur.quiz.editeur', $q))->assertForbidden();
    }

    public function test_quiz_obligatoire_et_reco_dans_les_conditions_du_certificat(): void
    {
        $s = $this->makeStudent(['CM']);
        $q = $this->quiz('CM', ['required' => true]);
        $checks = $s->certificationChecks(Formation::where('code', 'CM')->first());
        $this->assertArrayHasKey('Quiz obligatoires réussis', $checks);
        $this->assertArrayHasKey('RECO 60 évalué', $checks);
        $this->assertFalse($checks['Quiz obligatoires réussis']);
        QuizAttempt::create(['quiz_id' => $q->id, 'student_id' => $s->id, 'answers' => [], 'score' => 3, 'total' => 3, 'percent' => 100, 'started_at' => now(), 'submitted_at' => now()]);
        $this->assertTrue($s->fresh()->certificationChecks(Formation::where('code', 'CM')->first())['Quiz obligatoires réussis']);
    }

    /* ---------------- RECO 60 ---------------- */

    public function test_cycle_complet_reco_60(): void
    {
        $s = $this->makeStudent(['CM']);
        $trainer = $this->makeStaff('formateur', 'CM');

        $co = \App\Models\RecoCompany::create(['name' => 'Bissap', 'manager_name' => 'Mme Koffi', 'manager_phone' => '0700000001']);
        $p = RecoProject::create(['reco_company_id' => $co->id, 'manager_confirmed_at' => now(), 'student_id' => $s->id, 'formation_id' => Formation::where('code', 'CM')->value('id'), 'name' => 'Lancement Bissap', 'description' => 'Présence en ligne d\'une marque de jus.',
            'steps' => RecoProject::TEMPLATES['CM'], 'started_on' => now()->toDateString()]);
        $this->assertSame(1, $p->day());
        $lw = Livewire::actingAs($s->user)->test(Reco::class)->assertSee('Lancement Bissap');

        $lw->call('ouvrirJournal')->set('e.action', 'Campagne Meta')->set('e.result', '260 clics')->set('e.hours', 3)
            ->set('preuve', UploadedFile::fake()->create('ads.pdf', 50, 'application/pdf'))->call('ajouterEntree')->assertHasNoErrors();
        $entry = $p->entries()->firstOrFail();

        $lw->set('rapport', UploadedFile::fake()->create('rapport.pdf', 120, 'application/pdf'));
        $lw->call('rendreRapport')->assertHasNoErrors();
        $this->assertSame('rendu', $p->fresh()->status);

        // Le rapport rendu, l'étudiant ne peut plus modifier le journal
        Livewire::actingAs($s->user)->test(Reco::class)->set('e', ['entry_date' => now()->toDateString(), 'action' => 'Encore', 'hours' => 1])->call('ajouterEntree')->assertStatus(422);
        $this->assertSame(1, $p->entries()->count());

        Livewire::actingAs($trainer)->test(RecoFiche::class, ['project' => $p->fresh()])
            ->set('retours.'.$entry->id, 'Bon CPC.')->call('commenter', $entry->id)
            ->set('appreciation', 'Très bien')->set('evaluation', 'Projet rigoureux et bien mesuré.')->call('evaluer')->assertHasNoErrors();
        $p->refresh();
        $this->assertSame(['evalue', 'Très bien', 'Bon CPC.'], [$p->status, $p->appreciation, $entry->fresh()->feedback]);
        $this->assertTrue($s->fresh()->certificationChecks(Formation::where('code', 'CM')->first())['RECO 60 évalué']);

        $this->actingAs($s->user)->get(route('fichier.reco', $entry))->assertOk();
        $this->actingAs($s->user)->get(route('fichier.reco.rapport', $p))->assertOk();
        $this->actingAs($this->makeStudent(['CM'])->user)->get(route('fichier.reco', $entry))->assertForbidden();
        $this->actingAs($this->makeStaff('formateur', 'DG'))->get(route('formateur.reco.fiche', $p))->assertForbidden();
    }

    /* ---------------- Messagerie ---------------- */

    public function test_notifications_visibles_dans_le_menu_de_tous_les_roles(): void
    {
        $s = $this->makeStudent(['DG']);
        $trainer = $this->makeStaff('formateur', 'DG');
        $admin = $this->makeStaff('Super Administrateur');
        foreach ([$s->user, $trainer, $admin] as $user) {
            $user->notify(new \App\Notifications\Avis('Information', 'Notification de test'));
            $groups = \App\Support\Menu::groups($user);
            $notification = collect($groups[0][1])->first(fn ($item) => $item[0] === 'myevc.notifications');
            $this->assertNotNull($notification);
            $this->assertSame(1, $notification[3]);
            $this->actingAs($user)->get(route('myevc.messagerie'))->assertOk()
                ->assertSee('x-on:menu-compteurs.window', false)
                ->assertSee('x-text="unreadMessages"', false)->assertSee('x-text="unreadNotifications"', false);
        }
    }

    public function test_une_notification_ouverte_quitte_la_liste_et_se_retrouve(): void
    {
        $admin = $this->makeStaff('Super Administrateur');
        $autre = $this->makeStaff('Super Administrateur');
        $admin->notify(new \App\Notifications\Avis('Dossier reçu', 'Awa a postulé', '/myevc/admin'));
        $admin->notify(new \App\Notifications\Avis('Paiement reçu', '10 000 FCFA'));
        $autre->notify(new \App\Notifications\Avis('Privée', 'Autre personne'));
        $id = fn ($t) => $admin->notifications()->get()->first(fn ($n) => $n->data['title'] === $t)->id;
        $page = fn () => Livewire::actingAs($admin)->test(\App\Livewire\Shared\Notifications::class);
        $page()->assertSee('Dossier reçu')->assertDontSee('Déjà ouvertes (')->call('ouvrir', $id('Dossier reçu'))->assertRedirect('/myevc/admin');
        $page()->assertDontSee('Awa a postulé')->assertSee('Paiement reçu')->assertSee('Déjà ouvertes (1)')->call('ranger', $id('Paiement reçu'))->assertSee('Vous êtes à jour')
            ->set('vue', 'ouvertes')->assertSee('Awa a postulé')->assertSee('Paiement reçu')->assertDontSee('Autre personne')->call('remettre', $id('Dossier reçu'))->assertDontSee('Awa a postulé')
            ->set('vue', 'nouvelles')->assertSee('Awa a postulé');
        $page()->call('ranger', $autre->notifications()->first()->id);
        $this->assertNull($autre->notifications()->first()->read_at, 'Jamais celle d’un autre.');
    }

    public function test_compteurs_menu_synchronises_apres_reception_et_lecture(): void
    {
        $s = $this->makeStudent(['DG']);
        $trainer = $this->makeStaff('formateur', 'DG');
        $svc = app(MessagingService::class);
        $svc->start($s->user, [$trainer->id], 'Question', 'Bonjour');
        $c = $svc->start($s->user, [$trainer->id], 'Autre question', 'Deuxième conversation');
        $trainer->notify(new \App\Notifications\Avis('Information', 'À conserver'));
        $menu = Livewire::actingAs($trainer)->test(\App\Livewire\Shared\MenuCompteurs::class)
            ->assertDispatched('menu-compteurs', messages: 2, notifications: 3);
        Livewire::actingAs($trainer)->test(Messagerie::class, ['conversation' => $c->id])
            ->assertDispatched('menu-actualiser');
        $menu->dispatch('menu-actualiser')->assertDispatched('menu-compteurs', messages: 1, notifications: 2);
        Livewire::actingAs($trainer)->test(\App\Livewire\Shared\Notifications::class)
            ->call('toutLu')->assertDispatched('menu-actualiser');
        $menu->dispatch('menu-actualiser')->assertDispatched('menu-compteurs', messages: 1, notifications: 0);
    }

    public function test_un_nouveau_message_recu_declenche_une_sonnerie_sans_doublon(): void
    {
        $s = $this->makeStudent(['DG']);
        $trainer = $this->makeStaff('formateur', 'DG');
        $svc = app(MessagingService::class);
        $c = $svc->start($s->user, [$trainer->id], 'Sonneries', 'Ancien message');
        $page = Livewire::actingAs($s->user)->test(Messagerie::class, ['conversation' => $c->id]);
        $page->assertNotDispatched('message-recu');
        $svc->send($c, $trainer, 'Nouvelle réponse');
        $page->call('actualiser')->assertDispatched('message-recu');
        $page->call('actualiser')->assertNotDispatched('message-recu');
        $page->set('texte', 'Merci')->call('envoyer');
        $page->call('actualiser')->assertNotDispatched('message-recu');
    }

    public function test_les_messages_d_autrui_ne_declenchent_pas_de_sonnerie(): void
    {
        $s = $this->makeStudent(['DG']);
        $other = $this->makeStudent(['DG']);
        $trainer = $this->makeStaff('formateur', 'DG');
        $svc = app(MessagingService::class);
        $c = $svc->start($other->user, [$trainer->id], 'Privé', 'Autre conversation');
        $page = Livewire::actingAs($s->user)->test(Messagerie::class);
        $svc->send($c, $trainer, 'Message privé');
        $page->call('actualiser')->assertNotDispatched('message-recu');
    }

    public function test_accuses_de_lecture_et_son_apres_envoi_reussi(): void
    {
        $s = $this->makeStudent(['DG']);
        $trainer = $this->makeStaff('formateur', 'DG');
        $svc = app(MessagingService::class);
        $page = Livewire::actingAs($s->user)->test(Messagerie::class)->call('ouvrirNouveau')
            ->set('destinataires', [$trainer->id])->set('objet', 'Lecture')->set('premier', 'Bonjour')
            ->call('demarrer')->assertDispatched('message-envoye')->assertSee('data-read="false"', false);
        $c = Conversation::firstOrFail();
        $svc->markRead($c, $trainer);
        $page->call('$refresh')->assertSee('data-read="true"', false)->assertSee('Lu par tous les destinataires');
        $page->set('texte', 'Deuxième message')->call('envoyer')->assertDispatched('message-envoye')
            ->assertSee('data-read="false"', false)->assertSee('data-read="true"', false);
    }

    public function test_accuse_bleu_attend_la_lecture_de_tous_les_destinataires(): void
    {
        $s = $this->makeStudent(['DG']);
        $trainer = $this->makeStaff('formateur', 'DG');
        $admin = $this->makeStaff('Super Administrateur');
        $svc = app(MessagingService::class);
        $c = $svc->start($s->user, [$trainer->id, $admin->id], 'Groupe', 'Message collectif');
        $svc->markRead($c, $trainer);
        $page = Livewire::actingAs($s->user)->test(Messagerie::class, ['conversation' => $c->id]);
        $page->assertSee('data-read="false"', false)->assertDontSee('data-read="true"', false);
        $svc->markRead($c, $admin);
        $page->call('$refresh')->assertSee('data-read="true"', false);
    }

    public function test_actualisation_en_arriere_plan_ne_marque_pas_les_messages_comme_lus(): void
    {
        $s = $this->makeStudent(['DG']);
        $trainer = $this->makeStaff('formateur', 'DG');
        $svc = app(MessagingService::class);
        $c = $svc->start($s->user, [$trainer->id], 'Lecture visible', 'Premier message');
        $page = Livewire::actingAs($trainer)->test(Messagerie::class, ['conversation' => $c->id]);
        $svc->send($c, $s->user, 'Nouveau message');
        $page->call('actualiser', false);
        $this->assertSame(1, Conversation::unreadCount($trainer));
        $page->call('actualiser', true);
        $this->assertSame(0, Conversation::unreadCount($trainer));
    }

    public function test_message_invalide_ne_declenche_pas_le_son(): void
    {
        $s = $this->makeStudent(['DG']);
        $trainer = $this->makeStaff('formateur', 'DG');
        $c = app(MessagingService::class)->start($s->user, [$trainer->id], 'Validation', 'Bonjour');
        Livewire::actingAs($s->user)->test(Messagerie::class, ['conversation' => $c->id])
            ->set('texte', '')->call('envoyer')->assertHasErrors('texte')->assertNotDispatched('message-envoye');
    }

    public function test_messagerie_destinataires_envoi_et_non_lus(): void
    {
        $s = $this->makeStudent(['DG']);
        $dg = $this->makeStaff('formateur', 'DG');
        $cm = $this->makeStaff('formateur', 'CM');
        $other = $this->makeStudent(['DG']);
        $svc = app(MessagingService::class);

        $ids = $svc->recipients($s->user)->pluck('id');
        $this->assertTrue($ids->contains($dg->id));
        $this->assertFalse($ids->contains($cm->id), 'un étudiant n\'écrit qu\'aux formateurs de ses formations');
        $this->assertFalse($ids->contains($other->user_id), 'pas de messagerie entre étudiants');

        Livewire::actingAs($s->user)->test(Messagerie::class)->call('ouvrirNouveau')
            ->set('destinataires', [$dg->id, $other->user_id])->set('objet', 'Question logo')->set('premier', 'Bonjour, une question.')->call('demarrer')->assertHasNoErrors();
        $c = Conversation::firstOrFail();
        $this->assertEqualsCanonicalizing([$s->user_id, $dg->id], $c->participants->pluck('id')->all(), 'un destinataire non autorisé est ignoré');
        $this->assertSame(1, Conversation::unreadCount($dg));
        $this->assertSame(0, Conversation::unreadCount($s->user));

        Livewire::actingAs($dg)->test(Messagerie::class, ['conversation' => $c->id])->call('ouvrir', $c->id)
            ->set('texte', 'Passe jeudi.')->set('piece', UploadedFile::fake()->create('brief.pdf', 30, 'application/pdf'))->call('envoyer')->assertHasNoErrors();
        $this->assertSame(0, Conversation::unreadCount($dg));
        $this->assertSame(1, Conversation::unreadCount($s->user));

        $m = $c->messages()->whereNotNull('file_path')->firstOrFail();
        $this->actingAs($s->user)->get(route('fichier.message', $m))->assertOk();
        $this->actingAs($other->user)->get(route('fichier.message', $m))->assertForbidden();
        Livewire::actingAs($other->user)->test(Messagerie::class)->call('ouvrir', $c->id)->assertDontSee('Passe jeudi')->assertDontSee('Question logo');
    }
}
