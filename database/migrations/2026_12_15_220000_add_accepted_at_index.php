<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Dashboard averages (value and length of bookings won in the last 90 days), read from the index only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->index(['accepted_at', 'deleted_at', 'total', 'days'], 'quotations_accepted_avg_index');
        });
    }

    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->dropIndex('quotations_accepted_avg_index');
        });
    }
};
