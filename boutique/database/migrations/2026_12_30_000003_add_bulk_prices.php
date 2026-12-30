<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Prix de gros : [{"min": 6, "price": 130000}, …], du plus petit nombre au plus grand. Null = pas de prix de gros. */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('bulk_prices')->nullable()->after('addons');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('bulk_prices');
        });
    }
};
