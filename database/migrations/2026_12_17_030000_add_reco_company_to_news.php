<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Article de présentation d'une entreprise RECO 60. Colonne facultative : les articles existants ne changent pas. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('news', 'reco_company_id')) {
            Schema::table('news', fn (Blueprint $table) => $table->foreignId('reco_company_id')->nullable()->constrained()->nullOnDelete());
        }
    }

    public function down(): void
    {
        Schema::table('news', fn (Blueprint $table) => $table->dropConstrainedForeignId('reco_company_id'));
    }
};
