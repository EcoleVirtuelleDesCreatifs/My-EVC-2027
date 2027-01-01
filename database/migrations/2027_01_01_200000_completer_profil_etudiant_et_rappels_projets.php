<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const AJOUTS = [
        'students' => ['reseaux' => 'json', 'urgence' => 'json', 'logiciels' => 'string', 'disponibilite' => 'string'],
        'assignments' => ['rappel_avant' => 'date', 'rappel_retard' => 'date'],   // date limite pour laquelle le rappel est déjà parti
    ];

    public function up(): void
    {
        foreach (self::AJOUTS as $table => $colonnes) {
            foreach ($colonnes as $nom => $type) {
                if (! Schema::hasColumn($table, $nom)) {
                    Schema::table($table, fn (Blueprint $t) => $t->{$type}($nom)->nullable());
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::AJOUTS as $table => $colonnes) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(array_keys($colonnes)));
        }
    }
};
