<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Covering indexes: these totals and counts are read straight from the index, without
 * touching the table rows, so they stay fast with a million quotations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            // Status tab counts on the quotations list (GROUP BY status).
            $table->index(['deleted_at', 'status'], 'quotations_deleted_status_index');
            // "Expired" count: draft/sent past valid_until.
            $table->index(['status', 'valid_until', 'deleted_at'], 'quotations_status_valid_deleted_index');
            // Client balances (per client) and receivables / overdue totals.
            $table->index(['client_id', 'status', 'deleted_at', 'due_date', 'total', 'amount_paid'], 'quotations_client_balance_index');
            $table->index(['status', 'deleted_at', 'due_date', 'total', 'amount_paid'], 'quotations_receivables_index');
            // Dashboard: revenue per month and top clients (accepted bookings by start date).
            $table->index(['status', 'deleted_at', 'start_date', 'client_id', 'total'], 'quotations_revenue_index');
        });

        // Replaced by the covering indexes above (the database kept picking these and then reading every row).
        foreach (['quotations_status_valid_until_index', 'quotations_status_due_date_index', 'quotations_client_id_status_index'] as $old) {
            if (Schema::hasIndex('quotations', $old)) {
                Schema::table('quotations', fn (Blueprint $table) => $table->dropIndex($old));
            }
        }
    }

    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->dropIndex('quotations_deleted_status_index');
            $table->dropIndex('quotations_status_valid_deleted_index');
            $table->dropIndex('quotations_client_balance_index');
            $table->dropIndex('quotations_receivables_index');
            $table->dropIndex('quotations_revenue_index');
            $table->index(['status', 'valid_until']);
        });
    }
};
