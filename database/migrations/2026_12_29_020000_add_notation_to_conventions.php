<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* E-convention : notes du maître de stage, reportées par l'administration depuis la fiche de notation signée. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conventions', fn (Blueprint $table) => $table->json('notation')->nullable()->after('infos'));
    }

    public function down(): void
    {
        Schema::table('conventions', fn (Blueprint $table) => $table->dropColumn('notation'));
    }
};
