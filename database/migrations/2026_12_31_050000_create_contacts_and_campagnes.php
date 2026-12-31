<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Personnes à informer ou à relancer, hors comptes étudiants : demandes de programme, anciens étudiants, imports.
        Schema::create('contacts', function (Blueprint $t) {
            $t->id();
            $t->string('name', 160)->nullable();
            $t->string('email')->unique();
            $t->string('phone', 40)->nullable();
            $t->string('country', 80)->nullable();
            $t->string('city', 120)->nullable();
            $t->json('formations')->nullable();
            $t->json('origines');
            $t->text('note')->nullable();
            $t->timestamp('contacted_at')->nullable();   // première prise de contact
            $t->timestamps();
        });
        Schema::create('campagnes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('news_id')->nullable()->constrained('news')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('sujet', 180);
            $t->text('message')->nullable();
            $t->string('bouton', 60)->nullable();
            $t->string('lien')->nullable();
            $t->json('publics')->nullable();
            $t->timestamp('stopped_at')->nullable();
            $t->timestamps();
        });
        Schema::create('campagne_envois', function (Blueprint $t) {
            $t->id();
            $t->foreignId('campagne_id')->constrained('campagnes')->cascadeOnDelete();
            $t->string('email');
            $t->string('name', 160)->nullable();
            $t->string('etat', 12)->default('attente')->index();   // attente | envoye | echec | exclu
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            $t->unique(['campagne_id', 'email']);
        });
        Schema::table('newsletter_subscribers', function (Blueprint $t) {
            $t->string('name', 160)->nullable()->after('email');
            $t->string('source', 30)->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('newsletter_subscribers', fn (Blueprint $t) => $t->dropColumn(['name', 'source']));
        Schema::dropIfExists('campagne_envois');
        Schema::dropIfExists('campagnes');
        Schema::dropIfExists('contacts');
    }
};
