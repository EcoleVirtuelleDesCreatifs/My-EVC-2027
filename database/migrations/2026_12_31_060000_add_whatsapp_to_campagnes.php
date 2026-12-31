<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campagnes', fn (Blueprint $t) => $t->string('canal', 10)->default('email')->after('id'));
        Schema::table('campagne_envois', function (Blueprint $t) {
            $t->string('phone', 40)->nullable()->after('name');
            $t->foreignId('sent_by')->nullable()->after('sent_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('campagne_envois', function (Blueprint $t) {
            $t->dropConstrainedForeignId('sent_by');
            $t->dropColumn('phone');
        });
        Schema::table('campagnes', fn (Blueprint $t) => $t->dropColumn('canal'));
    }
};
