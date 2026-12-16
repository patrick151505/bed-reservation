<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_kpis_and_charts(): void
    {
        $admin = User::factory()->create();
        $bed = Product::create(['sku' => 'SGL', 'name' => 'Single Bed', 'base_price' => 100, 'buffer_days' => 0, 'is_active' => true]);
        $bed->adjustStock('add', 200);
        $client = Client::create(['name' => 'Grand Bay', 'is_active' => true]);

        $make = function (string $status, int $qty, $start, $end, float $total, $acceptedAt = null) use ($client, $bed) {
            $q = (new Quotation)->forceFill(['quote_no' => 'QT-'.uniqid(), 'status' => $status, 'client_id' => $client->id,
                'start_date' => $start, 'end_date' => $end, 'days' => 2, 'total' => $total, 'accepted_at' => $acceptedAt]);
            $q->save();
            $q->items()->create(['product_id' => $bed->id, 'product_name' => $bed->name, 'quantity' => $qty, 'unit_price' => 100, 'price_source' => 'base', 'line_total' => $total]);

            return $q;
        };

        $now = $make('accepted', 50, today(), today()->addDay(), 10000, now());
        $make('accepted', 20, today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->startOfMonth()->addDay(), 5000, now()->subMonth());
        $make('rejected', 10, today()->addDays(3), today()->addDays(4), 2000);
        $make('sent', 10, today()->addDays(3), today()->addDays(4), 3000);

        $this->actingAs($admin)->post("/quotations/{$now->id}/movements", ['type' => 'delivery', 'warehouse_id' => Warehouse::defaultId(),
            'items' => [$bed->id => ['quantity' => 50]]])->assertSessionHas('success');

        $this->get('/dashboard')->assertOk()
            ->assertViewHas('kpi', fn ($kpi) => $kpi['revenue_month'] === 10000.0
                && $kpi['revenue_change'] === 100
                && $kpi['beds_out'] === 50
                && $kpi['utilization'] === 25
                && $kpi['win_rate'] === 67
                && $kpi['pipeline_value'] === 3000.0)
            ->assertViewHas('capacityChart', fn ($c) => $c['capacity'] === 200 && $c['days'][0]['value'] === 50 && $c['days'][3]['pending'] === 10)
            ->assertSee('Booked Revenue')->assertSee('₱10k')->assertSee('Grand Bay');
    }
}
