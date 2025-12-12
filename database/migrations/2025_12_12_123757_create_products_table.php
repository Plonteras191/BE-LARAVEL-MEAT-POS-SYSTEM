<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id('product_id');
            $table->string('type', 100);
            $table->unsignedBigInteger('category_id')->nullable();
            $table->string('supplier', 100)->nullable();
            $table->decimal('weight', 10, 2);
            $table->decimal('price', 10, 2);
            $table->date('expiry_date')->nullable();
            $table->decimal('stock_alert', 10, 2)->default(10.00);
            $table->boolean('is_deleted')->default(0);
            $table->timestamps();

            $table->foreign('category_id')->references('category_id')->on('categories');
            $table->unique(['type', 'supplier'], 'unique_product_supplier');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
