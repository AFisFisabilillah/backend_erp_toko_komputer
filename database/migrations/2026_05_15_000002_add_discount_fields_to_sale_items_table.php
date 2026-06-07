<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->unsignedBigInteger('subtotal_before_discount')->default(0)->after('price');
            $table->enum('discount_type', ['nominal', 'percent'])->nullable()->after('subtotal_before_discount');
            $table->unsignedBigInteger('discount_value')->default(0)->after('discount_type');
            $table->unsignedBigInteger('discount_amount')->default(0)->after('discount_value');
        });

        DB::table('sale_items')->update([
            'subtotal_before_discount' => DB::raw('subtotal'),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn([
                'subtotal_before_discount',
                'discount_type',
                'discount_value',
                'discount_amount',
            ]);
        });
    }
};
