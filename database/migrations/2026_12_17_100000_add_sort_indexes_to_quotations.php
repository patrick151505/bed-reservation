<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sorting the quotations list by rental dates, total or quote number stays fast on 1M+ rows. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->index(['deleted_at', 'start_date', 'end_date'], 'quotations_sort_rental_index');
            $table->index(['deleted_at', 'total'], 'quotations_sort_total_index');
            $table->index(['deleted_at', 'number_year', 'number_seq'], 'quotations_sort_number_index');
        });
    }

    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->dropIndex('quotations_sort_rental_index');
            $table->dropIndex('quotations_sort_total_index');
            $table->dropIndex('quotations_sort_number_index');
        });
    }
};
