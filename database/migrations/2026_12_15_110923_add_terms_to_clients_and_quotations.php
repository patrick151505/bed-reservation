<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Client's standard terms, copied into each new quotation (editable there).
        Schema::table('clients', function (Blueprint $table) {
            $table->string('payment_terms')->nullable()->after('pricing_tier_id');
            $table->text('terms')->nullable()->after('payment_terms');
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->string('payment_terms')->nullable()->after('notes');
            $table->text('terms')->nullable()->after('payment_terms');
        });
    }

    public function down(): void
    {
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn(['payment_terms', 'terms']));
        Schema::table('quotations', fn (Blueprint $table) => $table->dropColumn(['payment_terms', 'terms']));
    }
};
