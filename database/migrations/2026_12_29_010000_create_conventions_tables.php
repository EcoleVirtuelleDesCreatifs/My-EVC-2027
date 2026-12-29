<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* E-convention : convention de stage de l'étudiant (une par formation), versions déposées et historique des étapes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conventions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('formation_id')->constrained()->cascadeOnDelete();
            $table->string('status', 30)->default('brouillon');      // voir Convention::STATUSES
            $table->string('number', 30)->nullable()->unique();      // attribué à la validation
            $table->string('company_name')->nullable();
            $table->json('infos')->nullable();                        // champs du formulaire, mêmes noms que dans le PDF
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->text('feedback')->nullable();                     // dernier retour de l'EVC
            $table->timestamp('filled_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('report_submitted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'formation_id']);
            $table->index('status');
        });

        Schema::create('convention_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('convention_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);                               // signee | rapport | attestation
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('path');
            $table->string('original_name');
            $table->unsignedInteger('size');
            $table->timestamps();
        });

        Schema::create('convention_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('convention_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 30);                             // état atteint
            $table->string('title');
            $table->text('message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('convention_events');
        Schema::dropIfExists('convention_files');
        Schema::dropIfExists('conventions');
    }
};
