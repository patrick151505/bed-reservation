<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->string('quote_no', 20)->unique();               // QT-2026-0001
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_address_id')->nullable()->constrained()->nullOnDelete();
            $table->text('delivery_address')->nullable();           // snapshot of the address text
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedSmallInteger('days');                   // inclusive: Dec 1–5 = 5
            $table->string('status', 20)->default('draft');         // draft|sent|accepted|rejected|cancelled
            $table->date('valid_until')->nullable();

            $table->decimal('items_total', 14, 2)->default(0);
            $table->decimal('addons_total', 14, 2)->default(0);
            $table->decimal('discount', 14, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);          // VAT %
            $table->decimal('tax_amount', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);

            $table->text('notes')->nullable();
            $table->string('override_reason')->nullable();          // accepted despite short stock
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'start_date', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotations');
    }
};
