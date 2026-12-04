<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_visits', function (Blueprint $table) {
            // Canal d'acquisition de la session (Direct, Recherche, Réseaux sociaux, …).
            $table->string('channel', 20)->default('Direct')->index()->after('referrer_host');
            $table->string('source', 120)->nullable()->after('channel');
            $table->string('device', 10)->nullable()->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('site_visits', function (Blueprint $table) {
            $table->dropIndex(['channel']);
            $table->dropColumn(['channel', 'source', 'device']);
        });
    }
};
