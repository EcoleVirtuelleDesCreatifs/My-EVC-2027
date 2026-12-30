<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Frais XPaye à la charge de l'étudiant : « amount » est le total payé, « price » le prix du livre. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_payments', fn (Blueprint $table) => $table->unsignedInteger('price')->nullable()->after('amount'));
    }

    public function down(): void
    {
        Schema::table('online_payments', fn (Blueprint $table) => $table->dropColumn('price'));
    }
};
