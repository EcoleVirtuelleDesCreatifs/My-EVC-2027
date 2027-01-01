<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Conversation d'un étudiant avec un département de l'école (vide : conversation entre personnes, comme avant). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $t) {
            $t->string('departement', 40)->nullable();
            $t->index(['created_by', 'departement']);
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $t) {
            $t->dropIndex(['created_by', 'departement']);
            $t->dropColumn('departement');
        });
    }
};
