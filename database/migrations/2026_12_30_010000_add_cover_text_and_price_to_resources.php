<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bibliothèque : image de couverture, présentation mise en forme, prix et achats des livres payants. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resources', function (Blueprint $table) {
            $table->string('cover_image')->nullable()->after('path');
            $table->text('details')->nullable()->after('description');       // texte mis en forme ; « description » en garde le résumé
            $table->unsignedInteger('price')->nullable()->after('licence');  // FCFA ; NULL = gratuit
        });
        Schema::create('resource_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resource_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount');                                // prix au moment de l'achat
            $table->string('method', 40);
            $table->string('transaction_ref', 80)->nullable();
            $table->string('proof_path')->nullable();
            $table->string('status', 20)->default('en_attente')->index();     // en_attente | valide | refuse
            $table->string('reason', 300)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['resource_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resource_purchases');
        Schema::table('resources', fn (Blueprint $table) => $table->dropColumn(['cover_image', 'details', 'price']));
    }
};
