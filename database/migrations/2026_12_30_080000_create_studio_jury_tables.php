<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Jury du Studio Creative : membres enregistrés par l'administration et évaluation de chacun par lien privé. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jury_membres', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 120);
            $table->string('email', 150)->unique();
            $table->string('fonction', 160)->nullable();
            $table->foreignId('formation_id')->nullable()->constrained()->nullOnDelete();   // vide = toutes les formations
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('studio_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('studio_groupe_id')->constrained()->cascadeOnDelete();
            $table->foreignId('jury_membre_id')->constrained()->cascadeOnDelete();
            $table->timestamp('envoye_at')->nullable();
            $table->boolean('envoi_echoue')->default(false);
            $table->timestamp('recu_at')->nullable();
            $table->timestamp('rappel_at')->nullable();
            $table->timestamp('decline_at')->nullable();
            $table->string('decline_motif', 300)->nullable();
            $table->json('notes')->nullable();
            $table->json('perso')->nullable();
            $table->json('controles')->nullable();
            $table->text('avis')->nullable();
            $table->timestamp('rendu_at')->nullable();
            $table->timestamps();
            $table->unique(['studio_groupe_id', 'jury_membre_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('studio_evaluations');
        Schema::dropIfExists('jury_membres');
    }
};
