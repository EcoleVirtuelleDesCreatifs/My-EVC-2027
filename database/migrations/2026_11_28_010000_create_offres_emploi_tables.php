<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_offers', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->string('company')->nullable();
            $t->string('location')->nullable();
            $t->string('contract_type')->default('CDI');
            $t->string('salary')->nullable();
            $t->text('description')->nullable();
            $t->string('external_url')->nullable();
            $t->string('status')->default('brouillon');
            $t->timestamp('published_at')->nullable();
            $t->date('expires_on')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('job_offer_targets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_offer_id')->constrained('job_offers')->cascadeOnDelete();
            $t->string('target_type');
            $t->unsignedBigInteger('target_id');
            $t->timestamps();
            $t->unique(['job_offer_id', 'target_type', 'target_id']);
        });

        Schema::create('job_applications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_offer_id')->constrained('job_offers')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->text('message')->nullable();
            $t->string('cv_path')->nullable();
            $t->string('cv_name')->nullable();
            $t->boolean('join_dossier_cv')->default(false);
            $t->string('status')->default('envoyee');
            $t->timestamps();
            $t->unique(['job_offer_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_applications');
        Schema::dropIfExists('job_offer_targets');
        Schema::dropIfExists('job_offers');
    }
};
