<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Livraison à l'étranger : le pays devient obligatoire dans l'adresse. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_zones', fn (Blueprint $table) => $table->boolean('abroad')->default(false)->after('pickup'));
        DB::table('delivery_zones')->where('name', 'Étranger')->update(['abroad' => true]);
    }

    public function down(): void
    {
        Schema::table('delivery_zones', fn (Blueprint $table) => $table->dropColumn('abroad'));
    }
};
