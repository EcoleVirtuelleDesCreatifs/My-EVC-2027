<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fiches de livres ouvertes par les étudiants : une ligne par étudiant, par livre et par jour. La vitrine est déjà mesurée par site_visits. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resource_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resource_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->date('day')->index();
            $table->unsignedInteger('views')->default(1);
            $table->unique(['resource_id', 'student_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resource_views');
    }
};
