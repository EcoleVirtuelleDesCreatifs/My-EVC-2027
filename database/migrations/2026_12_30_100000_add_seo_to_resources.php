<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Référencement des livres : titre et description pour Google, auteur et nombre de pages. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resources', function (Blueprint $table) {
            $table->string('seo_title', 70)->nullable()->after('title');
            $table->string('seo_description', 160)->nullable()->after('seo_title');
            $table->string('author', 120)->nullable()->after('seo_description');
            $table->unsignedSmallInteger('pages')->nullable()->after('author');
        });
    }

    public function down(): void
    {
        Schema::table('resources', fn (Blueprint $table) => $table->dropColumn(['seo_title', 'seo_description', 'author', 'pages']));
    }
};
