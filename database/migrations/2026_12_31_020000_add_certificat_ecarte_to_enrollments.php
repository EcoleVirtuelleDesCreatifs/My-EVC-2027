<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Par formation suivie : étudiant écarté du suivi du certificat, assiduité validée par l'administration. */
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
        if (! Schema::hasColumn('enrollments', 'assiduite_validee_at')) {
            Schema::table('enrollments', fn (Blueprint $t) => $t->timestamp('assiduite_validee_at')->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('enrollments', fn (Blueprint $t) => $t->dropColumn(['certificat_ecarte_at', 'certificat_ecarte_motif', 'assiduite_validee_at']));
    }
};
