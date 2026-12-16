<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Revisions: an accepted quotation is changed by creating a revised copy (QT-2026-0001-R1).
        Schema::table('quotations', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('quote_no')->constrained('quotations')->nullOnDelete();
            $table->unsignedSmallInteger('revision')->default(0)->after('parent_id');
        });
    }

    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn('revision');
        });
    }
};
