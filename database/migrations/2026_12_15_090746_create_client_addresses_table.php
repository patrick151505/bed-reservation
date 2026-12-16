<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A client can have many delivery / pickup locations.
        Schema::create('client_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('label', 100);               // e.g. Main Hotel, Annex Building
            $table->text('address');
            $table->string('contact_person')->nullable();
            $table->string('phone', 50)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        // Move any existing single address into the new table, then drop the old column.
        DB::table('clients')->whereNotNull('address')->where('address', '<>', '')->orderBy('id')
            ->each(fn ($client) => DB::table('client_addresses')->insert([
                'client_id' => $client->id,
                'label' => 'Main',
                'address' => $client->address,
                'is_default' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]));

        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn('address'));
    }

    public function down(): void
    {
        Schema::table('clients', fn (Blueprint $table) => $table->text('address')->nullable()->after('phone'));

        DB::table('client_addresses')->where('is_default', true)->orderBy('id')
            ->each(fn ($row) => DB::table('clients')->where('id', $row->client_id)->update(['address' => $row->address]));

        Schema::dropIfExists('client_addresses');
    }
};
