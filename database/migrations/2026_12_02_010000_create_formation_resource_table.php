<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Une ressource de bibliothèque peut viser plusieurs formations (resources.formation_id = la première / null = toutes). */
    public function up(): void
    {
        Schema::create('formation_resource', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resource_id')->constrained()->cascadeOnDelete();
            $table->foreignId('formation_id')->constrained()->cascadeOnDelete();
            $table->unique(['resource_id', 'formation_id']);
        });

        DB::table('resources')->whereNotNull('formation_id')->select('id', 'formation_id')->orderBy('id')
            ->each(fn ($r) => DB::table('formation_resource')->insertOrIgnore(['resource_id' => $r->id, 'formation_id' => $r->formation_id]));
    }

    public function down(): void
    {
        Schema::dropIfExists('formation_resource');
    }
};
