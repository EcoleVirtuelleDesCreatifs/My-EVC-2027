<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_modeles', function (Blueprint $t) {
            $t->id();
            $t->string('nom', 100)->unique();           // nom technique chez Meta
            $t->string('titre', 120);
            $t->string('categorie', 20);                // MARKETING | UTILITY
            $t->text('corps');
            $t->string('usage', 20)->nullable()->unique();   // relance automatique : test | solde | seance
            $t->boolean('actif')->default(false);       // relance automatique allumée
            $t->string('statut', 20)->default('brouillon');  // brouillon | attente | approuve | refuse | pause
            $t->string('motif', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('whatsapp_messages', function (Blueprint $t) {
            $t->id();
            $t->string('numero', 20)->index();          // chiffres seuls, avec l'indicatif
            $t->string('nom', 190)->nullable();
            $t->string('sens', 10);                     // recu | envoye
            $t->string('type', 20)->default('texte');   // texte | modele | autre
            $t->text('corps')->nullable();
            $t->string('wa_id', 190)->nullable()->unique();
            $t->string('statut', 20)->default('envoye');     // encours | envoye | livre | lu | echec | recu
            $t->string('erreur', 500)->nullable();
            $t->string('cle', 120)->nullable()->unique();    // évite d'envoyer deux fois la même relance
            $t->foreignId('modele_id')->nullable()->constrained('whatsapp_modeles')->nullOnDelete();
            $t->foreignId('campagne_id')->nullable()->constrained('campagnes')->nullOnDelete();
            $t->foreignId('auteur_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('lu_le')->nullable();         // lu par l'équipe (messages reçus)
            $t->timestamps();
            $t->index(['sens', 'lu_le']);
            $t->index(['sens', 'type', 'created_at']);
        });
        Schema::create('whatsapp_refus', function (Blueprint $t) {
            $t->string('numero', 20)->primary();
            $t->timestamp('created_at')->nullable();
        });
        Schema::table('campagnes', function (Blueprint $t) {
            $t->foreignId('modele_id')->nullable()->constrained('whatsapp_modeles')->nullOnDelete();
            $t->timestamp('programmee_le')->nullable();
            $t->timestamp('validee_le')->nullable();
            $t->foreignId('validee_par')->nullable()->constrained('users')->nullOnDelete();
            $t->string('arret_motif', 500)->nullable();
        });

        $stop = "\n\nPour ne plus recevoir nos messages, répondez STOP.";
        $lien = rtrim((string) config('app.url'), '/').'/preinscription';
        foreach ([
            ['evc_rentree_anciens', 'Nouvelle rentrée, anciens étudiants', 'MARKETING', null, "Bonjour {nom},\n\nIci l’École Virtuelle des Créatifs (EVC). Vous avez suivi une formation avec nous, et une nouvelle rentrée se prépare : c’est l’occasion d’ajouter une compétence à votre parcours.\n\nLes préinscriptions sont ouvertes ici :\n$lien\n\nVoulez-vous recevoir le programme et les tarifs ?$stop"],
            ['evc_rentree_interesses', 'Nouvelle rentrée, personnes intéressées', 'MARKETING', null, "Bonjour {nom},\n\nIci l’École Virtuelle des Créatifs (EVC). Vous vous êtes intéressé à nos formations, et une nouvelle rentrée se prépare.\n\nLes préinscriptions sont ouvertes ici :\n$lien\n\nVoulez-vous recevoir le programme et les tarifs ?$stop"],
            ['evc_rappel_test', 'Test d’éligibilité sans réponse', 'UTILITY', 'test', "Bonjour {nom},\n\nIci l’École Virtuelle des Créatifs, au sujet de votre préinscription {reference}. Votre test d’éligibilité vous attend toujours.\n\nVotre lien personnel :\n{lien}\n\nSi quelque chose vous bloque, répondez à ce message : nous vous aidons."],
            ['evc_rappel_solde', 'Solde de formation à payer', 'UTILITY', 'solde', "Bonjour {nom},\n\nIci l’administration de l’École Virtuelle des Créatifs. Il reste {montant} à régler pour votre formation. Échéance : {date}.\n\nVous pouvez payer depuis votre espace étudiant :\n{lien}\n\nSi votre règlement a déjà été effectué, ne tenez pas compte de ce message."],
            ['evc_rappel_seance', 'Rappel de séance, la veille', 'UTILITY', 'seance', "Bonjour {nom},\n\nVous avez cours demain à l’École Virtuelle des Créatifs : {cours}, {heure}.\n\nLe lien et les détails sont dans votre espace étudiant :\n{lien}\n\nÀ demain !"],
        ] as [$nom, $titre, $cat, $usage, $corps]) {
            \Illuminate\Support\Facades\DB::table('whatsapp_modeles')->insert(['nom' => $nom, 'titre' => $titre, 'categorie' => $cat, 'usage' => $usage, 'corps' => $corps, 'actif' => false, 'statut' => 'brouillon', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('campagnes', function (Blueprint $t) {
            $t->dropConstrainedForeignId('modele_id');
            $t->dropConstrainedForeignId('validee_par');
            $t->dropColumn(['programmee_le', 'validee_le', 'arret_motif']);
        });
        Schema::dropIfExists('whatsapp_refus');
        Schema::dropIfExists('whatsapp_messages');
        Schema::dropIfExists('whatsapp_modeles');
    }
};
