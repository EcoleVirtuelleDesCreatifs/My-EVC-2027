<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** EVC Excellence 2027 : Studio Creative (groupes et jury), Studio Intensif, dossier de certification. */
return new class extends Migration
{
    public function up(): void
    {
        // Les nouvelles conditions ne valent que pour les sessions où l'administration active le programme.
        Schema::table('promotions', fn (Blueprint $table) => $table->boolean('excellence')->default(false));

        Schema::create('studio_groupes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('formation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('promotion_id')->constrained()->cascadeOnDelete();
            $table->string('nom', 80);
            $table->string('projet', 160)->nullable();
            $table->text('brief')->nullable();
            $table->date('due_on')->nullable();
            $table->string('status', 20)->default('ouvert');
            $table->string('path')->nullable();
            $table->string('original_name')->nullable();
            $table->string('lien', 500)->nullable();
            $table->text('message')->nullable();
            $table->timestamp('depose_at')->nullable();
            $table->text('retour')->nullable();
            $table->timestamp('jury_at')->nullable();
            $table->timestamp('jury_due_at')->nullable();
            $table->timestamp('jury_rappel_at')->nullable();
            $table->json('notes')->nullable();
            $table->text('avis')->nullable();
            $table->json('controles')->nullable();
            $table->timestamp('evalue_at')->nullable();
            $table->foreignId('evalue_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('studio_membres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('studio_groupe_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->text('part')->nullable();
            $table->unsignedTinyInteger('note_perso')->nullable();
            $table->timestamps();
            $table->unique(['studio_groupe_id', 'student_id']);
        });

        Schema::create('studio_intensifs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('formation_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->unsignedSmallInteger('ordre')->nullable();
            $table->string('status', 20)->default('convoque');
            $table->text('brief')->nullable();
            $table->string('lieu', 300)->nullable();
            $table->text('report_motif')->nullable();
            $table->timestamp('report_demande_at')->nullable();
            $table->boolean('report_utilise')->default(false);
            $table->timestamp('rappel_at')->nullable();
            $table->json('notes')->nullable();
            $table->text('avis')->nullable();
            $table->text('retour')->nullable();
            $table->foreignId('evalue_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('evalue_at')->nullable();
            $table->timestamps();
        });

        Schema::create('excellence_dossiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('formation_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('note_tp')->nullable();
            $table->json('professionnalisme')->nullable();
            $table->json('portfolio')->nullable();
            $table->string('couleur', 10)->nullable();
            $table->text('plan')->nullable();
            $table->string('decision', 20)->nullable();
            $table->string('mention', 40)->nullable();
            $table->decimal('score', 5, 1)->nullable();
            $table->text('motif')->nullable();
            $table->foreignId('decide_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decide_at')->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'formation_id']);
        });
    }

    public function down(): void
    {
        foreach (['excellence_dossiers', 'studio_intensifs', 'studio_membres', 'studio_groupes'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('promotions', fn (Blueprint $table) => $table->dropColumn('excellence'));
    }
};
