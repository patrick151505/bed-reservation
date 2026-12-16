<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Reusable price rules (e.g. Silver = ₱10 off/day, Gold = 10% off) tagged onto clients.
        Schema::create('pricing_tiers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->string('description')->nullable();
            $table->string('adjustment_type', 10);            // fixed | percent
            $table->string('direction', 10)->default('discount'); // discount | markup
            $table->decimal('value', 12, 2);
            $table->string('color', 20)->default('gray');      // badge color
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pricing_tiers');
    }
};
