<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('product_name');          // snapshot
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 12, 2);    // per bed per day
            $table->string('price_source', 10);      // special | tier | base | manual
            $table->decimal('line_total', 14, 2);    // quantity × unit_price × days
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_items');
    }
};
