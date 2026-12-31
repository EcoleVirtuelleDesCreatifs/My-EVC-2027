<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Un étudiant peut être écarté du suivi du certificat pour une formation, puis y être remis. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('enrollments', 'certificat_ecarte_at')) {
            Schema::table('enrollments', function (Blueprint $t) {
                $t->timestamp('certificat_ecarte_at')->nullable();
                $t->string('certificat_ecarte_motif', 250)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('enrollments', fn (Blueprint $t) => $t->dropColumn(['certificat_ecarte_at', 'certificat_ecarte_motif']));
    }
};
