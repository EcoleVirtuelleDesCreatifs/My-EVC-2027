<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* E-convention : dépôt du rapport et de la fiche ouvert par l'administration avant la date prévue (stage terminé plus tôt). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conventions', fn (Blueprint $table) => $table->timestamp('report_open_at')->nullable()->after('validated_by'));
    }

    public function down(): void
    {
        Schema::table('conventions', fn (Blueprint $table) => $table->dropColumn('report_open_at'));
    }
};
