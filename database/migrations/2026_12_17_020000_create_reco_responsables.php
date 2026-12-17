<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/* RECO 60 : compte du responsable d'entreprise (invitation), fiche détaillée, documents et notes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reco_companies', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->string('declined_reason')->nullable();
            $table->string('logo_path')->nullable();
            $table->text('description')->nullable();
            $table->string('address')->nullable();
            $table->string('website')->nullable();
            $table->string('hours')->nullable();
            $table->string('team_size', 30)->nullable();
            $table->text('products')->nullable();
            $table->text('audience')->nullable();
            $table->text('tone')->nullable();
            $table->string('brand_colors')->nullable();
            $table->text('to_avoid')->nullable();
        });
        Schema::create('reco_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reco_company_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('file_path');
            $table->string('file_name');
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();
        });
        Schema::table('reco_tasks', fn (Blueprint $table) => $table->unsignedTinyInteger('rating')->nullable());   // 1 à 5
        Schema::create('reco_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reco_project_id')->constrained()->cascadeOnDelete();
            $table->string('moment', 12);      // mi_parcours | final
            $table->json('scores');            // {critère: 1 à 5}
            $table->decimal('score', 4, 1);    // sur 20
            $table->text('comment');
            $table->timestamps();
            $table->unique(['reco_project_id', 'moment']);
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::findOrCreate('entreprise');
    }

    public function down(): void
    {
        Schema::dropIfExists('reco_reviews');
        Schema::table('reco_tasks', fn (Blueprint $table) => $table->dropColumn('rating'));
        Schema::dropIfExists('reco_documents');
        Schema::table('reco_companies', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropUnique(['user_id']);
            $table->dropColumn(['user_id', 'invited_at', 'accepted_at', 'declined_at', 'declined_reason', 'logo_path', 'description', 'address', 'website', 'hours',
                'team_size', 'products', 'audience', 'tone', 'brand_colors', 'to_avoid']);
        });
        // Le rôle « entreprise » est conservé : sans lui, un compte existant perdrait son cloisonnement.
    }
};
