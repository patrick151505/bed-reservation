<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps list pages fast with a million+ quotations:
 * - quote numbers come from an indexed (year, sequence) pair instead of scanning quote_no text
 *   (text sorting also breaks after 9999: "10000" < "9999");
 * - indexes for the default sort orders, lookups by number and per-client / per-product lists.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->unsignedSmallInteger('number_year')->nullable()->after('quote_no');
            $table->unsignedInteger('number_seq')->nullable()->after('number_year');
            $table->index(['number_year', 'number_seq']);
            $table->index('number_seq');
            $table->index(['deleted_at', 'created_at']);
            $table->index(['client_id', 'created_at']);
            $table->index(['status', 'valid_until']);
        });

        // Fill the sequence for existing original quotations (revisions keep null).
        DB::table('quotations')->whereNull('parent_id')->orderBy('id')->select('id', 'quote_no')->each(function ($q) {
            if (preg_match('/^QT-(\d{4})-(\d+)$/', $q->quote_no, $m)) {
                DB::table('quotations')->where('id', $q->id)->update(['number_year' => (int) $m[1], 'number_seq' => (int) $m[2]]);
            }
        });

        Schema::table('clients', fn (Blueprint $t) => $t->index('name'));
        Schema::table('products', fn (Blueprint $t) => $t->index('name'));
        Schema::table('stock_adjustments', fn (Blueprint $t) => $t->index(['product_id', 'created_at']));
    }

    public function down(): void
    {
        Schema::table('stock_adjustments', fn (Blueprint $t) => $t->dropIndex(['product_id', 'created_at']));
        Schema::table('products', fn (Blueprint $t) => $t->dropIndex(['name']));
        Schema::table('clients', fn (Blueprint $t) => $t->dropIndex(['name']));
        Schema::table('quotations', function (Blueprint $table) {
            $table->dropIndex(['status', 'valid_until']);
            $table->dropIndex(['client_id', 'created_at']);
            $table->dropIndex(['deleted_at', 'created_at']);
            $table->dropIndex(['number_seq']);
            $table->dropIndex(['number_year', 'number_seq']);
            $table->dropColumn(['number_year', 'number_seq']);
        });
    }
};
