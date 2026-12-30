<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Les employés d'une boutique. Tant que l'invitation n'est pas acceptée, user_id est vide.
        Schema::create('store_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->cascadeOnDelete(); // un compte = une seule boutique
            $table->string('name', 120);
            $table->string('phone', 20);
            $table->boolean('can_edit_products')->default(false);
            // Compte créé par cette invitation : le patron peut en refaire le mot de passe, et il disparaît avec l'accès.
            $table->boolean('created_account')->default(false);
            $table->string('invite_hash', 64)->nullable()->unique(); // empreinte seulement : le lien n'existe que dans WhatsApp
            $table->timestamp('invite_expires_at')->nullable();
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();
            $table->unique(['store_id', 'phone']);
        });

        // Qui a fait quoi sur une commande. Le nom est recopié : il reste lisible après le départ de l'employé.
        Schema::create('order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('author', 120);
            $table->string('action', 255);
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->string('author', 120)->nullable()->after('reason');
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', fn (Blueprint $table) => $table->dropColumn('author'));
        Schema::dropIfExists('order_events');
        Schema::dropIfExists('store_members');
    }
};
