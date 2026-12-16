<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('contact_person')->nullable();
            $table->string('phone', 50)->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Beds physically inside each warehouse (quantity includes the ones under maintenance).
        Schema::create('warehouse_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity')->default(0);
            $table->unsignedInteger('maintenance_quantity')->default(0);
            $table->timestamps();
            $table->unique(['warehouse_id', 'product_id']);
        });

        Schema::table('stock_adjustments', function (Blueprint $table) {
            $table->foreignId('warehouse_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            $table->foreignId('to_warehouse_id')->nullable()->after('warehouse_id')->constrained('warehouses')->nullOnDelete();
            $table->foreignId('quotation_id')->nullable()->after('to_warehouse_id')->constrained()->nullOnDelete();
        });

        // A delivery to a client or a return from a client.
        Schema::create('bed_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10); // delivery | return
            $table->foreignId('warehouse_id')->constrained();
            $table->dateTime('moved_at');
            $table->string('handled_by')->nullable(); // driver / staff
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['quotation_id', 'type']);
        });

        Schema::create('bed_movement_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bed_movement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->string('product_name');
            $table->unsignedInteger('quantity')->default(0); // delivered, or returned in good condition
            $table->unsignedInteger('damaged')->default(0);  // returned, needs repair
            $table->unsignedInteger('lost')->default(0);     // not coming back
            $table->timestamps();
        });

        Schema::table('quotation_attachments', function (Blueprint $table) {
            $table->foreignId('bed_movement_id')->nullable()->after('quotation_id')->constrained()->cascadeOnDelete();
        });

        // Existing stock goes into a default warehouse.
        $now = now();
        $warehouseId = DB::table('warehouses')->insertGetId([
            'code' => 'MAIN', 'name' => 'Main Warehouse', 'is_default' => true, 'is_active' => true,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        DB::table('products')->orderBy('id')->each(function ($product) use ($warehouseId, $now) {
            DB::table('warehouse_stocks')->insert([
                'warehouse_id' => $warehouseId, 'product_id' => $product->id,
                'quantity' => $product->total_quantity, 'maintenance_quantity' => $product->maintenance_quantity,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        });
        DB::table('stock_adjustments')->update(['warehouse_id' => $warehouseId]);
    }

    public function down(): void
    {
        Schema::table('quotation_attachments', fn (Blueprint $t) => $t->dropConstrainedForeignId('bed_movement_id'));
        Schema::dropIfExists('bed_movement_items');
        Schema::dropIfExists('bed_movements');
        Schema::table('stock_adjustments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('quotation_id');
            $table->dropConstrainedForeignId('to_warehouse_id');
            $table->dropConstrainedForeignId('warehouse_id');
        });
        Schema::dropIfExists('warehouse_stocks');
        Schema::dropIfExists('warehouses');
    }
};
