<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* RECO 60 : entreprises partenaires, pages gérées, tâches données par le responsable et pointage quotidien. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reco_companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('sector')->nullable();
            $table->string('city')->nullable();
            $table->string('manager_name');
            $table->string('manager_role')->nullable();
            $table->string('manager_phone', 40);
            $table->string('manager_email')->nullable();
            $table->text('need')->nullable();
            $table->text('objectives')->nullable();
            $table->text('notes')->nullable();                       // visibles de l'équipe EVC seulement
            $table->boolean('active')->default(true);
            $table->text('access_token')->nullable();                // lien privé du responsable (chiffré)
            $table->string('access_hash', 64)->nullable()->unique(); // empreinte servant à la recherche
            $table->timestamp('last_access_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('reco_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reco_company_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 30);
            $table->string('name');
            $table->string('url', 500)->nullable();
            $table->unsignedInteger('followers_start')->nullable();
            $table->unsignedInteger('followers_now')->nullable();
            $table->timestamp('followers_at')->nullable();
            $table->timestamps();
        });
        // Un étudiant peut changer d'entreprise : l'ancienne attribution reste dans l'historique.
        if (! Schema::hasIndex('reco_projects', 'reco_projects_student_id_formation_id_index')) {
            Schema::table('reco_projects', fn (Blueprint $table) => $table->index(['student_id', 'formation_id']));
        }
        if (Schema::hasIndex('reco_projects', 'reco_projects_student_id_formation_id_unique')) {
            Schema::table('reco_projects', fn (Blueprint $table) => $table->dropUnique(['student_id', 'formation_id']));
        }
        Schema::table('reco_projects', function (Blueprint $table) {
            $table->foreignId('reco_company_id')->nullable()->after('formation_id')->constrained()->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->string('manager_appreciation')->nullable();
            $table->text('manager_comment')->nullable();
            $table->timestamp('manager_confirmed_at')->nullable();
            $table->string('ended_reason')->nullable();
            $table->timestamp('ended_at')->nullable();
        });
        Schema::table('reco_entries', function (Blueprint $table) {
            $table->timestamp('confirmed_at')->nullable();   // confirmée par le responsable
        });
        Schema::create('reco_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reco_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reco_page_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('details')->nullable();
            $table->date('due_on')->nullable();
            $table->string('status', 20)->default('a_faire');   // a_faire | en_cours | a_confirmer | termine
            $table->text('student_note')->nullable();
            $table->string('link', 500)->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->text('manager_comment')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            $table->index(['reco_project_id', 'status']);
        });
        Schema::create('reco_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reco_project_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->string('status', 10)->default('present');   // present | retard | absent
            $table->timestamp('checked_at')->nullable();        // heure du pointage par l'étudiant
            $table->timestamp('confirmed_at')->nullable();      // confirmé ou corrigé par le responsable
            $table->timestamps();
            $table->unique(['reco_project_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reco_attendances');
        Schema::dropIfExists('reco_tasks');
        Schema::table('reco_entries', fn (Blueprint $table) => $table->dropColumn('confirmed_at'));
        Schema::table('reco_projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reco_company_id');
            $table->dropConstrainedForeignId('assigned_by');
            $table->dropColumn(['assigned_at', 'manager_appreciation', 'manager_comment', 'manager_confirmed_at', 'ended_reason', 'ended_at']);
        });
        // L'unicité (étudiant, formation) n'est pas rétablie : l'historique peut contenir plusieurs attributions.
        Schema::dropIfExists('reco_pages');
        Schema::dropIfExists('reco_companies');
    }
};
