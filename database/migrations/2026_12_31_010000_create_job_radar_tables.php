<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Radar Job EVC : annonces repérées sur les sites d'emploi, avant tri et transfert vers les offres. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('job_leads')) {
            Schema::create('job_leads', function (Blueprint $t) {
                $t->id();
                $t->string('source', 30);
                $t->string('url', 700)->nullable();
                $t->char('url_hash', 40)->unique();
                $t->string('empreinte', 190)->nullable()->index();
                $t->string('title', 190);
                $t->string('company', 190)->nullable();
                $t->string('location', 190)->nullable();
                $t->boolean('remote')->default(false);
                $t->string('contract_type', 30)->nullable();
                $t->string('salary', 190)->nullable();
                $t->text('description')->nullable();
                $t->date('published_on')->nullable();
                $t->date('expires_on')->nullable();
                $t->unsignedTinyInteger('score')->default(0);
                $t->json('formations')->nullable();
                $t->json('raisons')->nullable();
                $t->string('alerte', 255)->nullable();
                $t->string('status', 20)->default('nouvelle');
                $t->foreignId('job_offer_id')->nullable()->constrained('job_offers')->nullOnDelete();
                $t->timestamps();
                $t->index(['status', 'score']);
            });
        }
        if (! Schema::hasTable('job_radar_sources')) {
            Schema::create('job_radar_sources', function (Blueprint $t) {
                $t->string('cle', 30)->primary();
                $t->boolean('active')->default(true);
                $t->string('etat', 20)->default('attente');
                $t->string('message', 255)->nullable();
                $t->unsignedInteger('lues')->default(0);
                $t->unsignedInteger('nouvelles')->default(0);
                $t->timestamp('passage_at')->nullable();
                $t->timestamp('pause_jusqua')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('job_leads');
        Schema::dropIfExists('job_radar_sources');
    }
};
