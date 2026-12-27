<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promo_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('type', 10); // percent | amount
            $table->unsignedInteger('value');
            $table->unsignedBigInteger('min_order')->default(0);
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('uses')->default(0);
            $table->boolean('once_per_customer')->default(true);
            $table->date('expires_on')->nullable(); // dernier jour valable, à Conakry
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['store_id', 'code']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('discount')->default(0)->after('delivery_fee');
            $table->string('promo_code', 20)->nullable()->after('discount');
        });
        // La base refuse une commande dont le total est faux : la règle tient maintenant compte de la remise.
        $this->dropTotalRule();
        $this->addTotalRule('total + discount = subtotal + delivery_fee');

        // Un avis par commande livrée : c'est ce qui le relie à un vrai achat.
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->string('author', 60);
            $table->string('comment', 500)->nullable();
            $table->string('reply', 500)->nullable();
            $table->boolean('comment_hidden')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
        // Retour en arrière : la remise passe dans le sous-total, le total payé par le client ne change pas.
        $this->dropTotalRule();
        DB::table('orders')->where('discount', '>', 0)->update(['subtotal' => DB::raw('subtotal - discount')]);
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['discount', 'promo_code']));
        $this->addTotalRule('total = subtotal + delivery_fee');
        Schema::dropIfExists('promo_codes');
    }

    /** SQLite (tests) n'a pas cette règle. */
    private function hasRules(): bool
    {
        return DB::getDriverName() === 'mysql'; // même condition que la migration qui a créé la règle
    }

    private function dropTotalRule(): void
    {
        if ($this->hasRules()) {
            DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_total');
        }
    }

    private function addTotalRule(string $rule): void
    {
        if ($this->hasRules()) {
            DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_total CHECK ({$rule})");
        }
    }
};
