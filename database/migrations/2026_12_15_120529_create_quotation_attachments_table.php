<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // P.O. and Sales Order numbers are required to accept a quotation.
        Schema::table('quotations', function (Blueprint $table) {
            $table->string('po_number', 100)->nullable()->after('override_reason');
            $table->string('so_number', 100)->nullable()->after('po_number');
            $table->index('po_number');
            $table->index('so_number');
        });

        // Uploaded documents (stored on the private disk, served only to logged-in admins).
        Schema::create('quotation_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);            // po | so | other
            $table->string('original_name');
            $table->string('path');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_attachments');
        Schema::table('quotations', function (Blueprint $table) {
            $table->dropIndex(['po_number']);
            $table->dropIndex(['so_number']);
            $table->dropColumn(['po_number', 'so_number']);
        });
    }
};
