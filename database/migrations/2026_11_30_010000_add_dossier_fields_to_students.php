<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('nationality')->nullable()->after('birth_date');
            $table->string('district')->nullable()->after('city');              // commune / quartier
            $table->string('occupation', 40)->nullable()->after('level');       // Élève | Étudiant(e) | Salarié(e) | En recherche
            $table->string('education_level', 40)->nullable()->after('occupation'); // niveau d'études
        });
    }

    public function down(): void
    {
        Schema::table('students', fn (Blueprint $table) => $table->dropColumn(['nationality', 'district', 'occupation', 'education_level']));
    }
};
