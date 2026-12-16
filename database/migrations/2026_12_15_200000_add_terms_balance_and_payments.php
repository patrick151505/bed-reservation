<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Client balances: every client has a credit term (default 30 days). An accepted booking is due
 * term_days after its rental start date. Payments are recorded per booking; quotations.amount_paid
 * keeps the running sum so balances stay fast to list and total.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->unsignedSmallInteger('term_days')->default(30)->after('payment_terms');
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->unsignedSmallInteger('term_days')->nullable()->after('payment_terms');
            $table->date('due_date')->nullable()->after('term_days');
            $table->decimal('amount_paid', 14, 2)->default(0)->after('total');
            // Most bookings are in the past: "has not ended yet" is the selective condition
            // for availability, dispatch and return checks.
            $table->index(['status', 'end_date']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('paid_at');
            $table->string('method', 30);
            $table->string('reference', 100)->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('proof_path')->nullable();
            $table->string('proof_name')->nullable();
            $table->string('proof_mime', 100)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['client_id', 'paid_at']);
            $table->index(['quotation_id', 'paid_at']);
        });

        // Existing accepted bookings: default 30-day term from the rental start date.
        DB::table('quotations')->whereIn('status', ['accepted'])->whereNull('due_date')->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('quotations')->where('id', $row->id)->update([
                        'term_days' => 30,
                        'due_date' => \Illuminate\Support\Carbon::parse($row->start_date)->addDays(30)->toDateString(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');

        Schema::table('quotations', function (Blueprint $table) {
            $table->dropIndex(['status', 'end_date']);
            $table->dropColumn(['term_days', 'due_date', 'amount_paid']);
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn('term_days');
        });
    }
};
