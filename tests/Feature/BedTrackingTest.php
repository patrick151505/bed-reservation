<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AvailabilityService;
use App\Services\BedTracking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BedTrackingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Product $bed;
    private Client $client;
    private int $main;
    private int $north;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->create();
        $this->main = Warehouse::defaultId();
        $this->north = Warehouse::create(['code' => 'NTH', 'name' => 'North Depot'])->id;
        $this->bed = Product::create(['sku' => 'SGL', 'name' => 'Single Bed', 'base_price' => 150, 'buffer_days' => 1, 'is_active' => true]);
        $this->bed->adjustStock('add', 100, null, null, $this->main);
        $this->bed->adjustStock('add', 20, null, null, $this->north);
        $this->client = Client::create(['name' => 'Grand Bay', 'is_active' => true]);
        $this->actingAs($this->admin);
    }

    public function test_delivery_and_return_move_stock_between_warehouse_and_client(): void
    {
        $q = $this->booking(30, today()->addDay(), today()->addDays(3));

        $this->deliver($q, 30, ['handled_by' => 'Juan', 'files' => [UploadedFile::fake()->image('receipt.jpg')]])
            ->assertSessionHas('success');
        $this->assertSame(70, $this->stock($this->main));
        $this->assertSame('at_client', $this->stateOf($q)['key']);
        $this->assertSame(30, $this->stateOf($q)['at_client']);
        $this->assertSame(1, $q->attachments()->where('type', 'delivery')->count());
        $this->assertStringContainsString('Dispatched from Main Warehouse: Single Bed × 30 · by Juan', $q->activities()->latest('id')->value('description'));

        // Partial return: 20 good + 3 damaged to North, 2 lost; 5 stay at the client.
        $this->receive($q, ['good' => 20, 'damaged' => 3, 'lost' => 2], $this->north)->assertSessionHas('success');
        $this->bed->refresh();
        $this->assertSame(20 + 20 + 3, $this->stock($this->north));
        $this->assertSame(3, $this->bed->maintenance_quantity);
        $this->assertSame(118, $this->bed->total_quantity); // 2 lost
        $this->assertSame(5, $this->stateOf($q)['at_client']);

        $this->receive($q, ['good' => 5])->assertSessionHas('success');
        $this->assertSame('returned', $this->stateOf($q)['key']);
        $this->assertSame(75, $this->stock($this->main));

        // Locations & quotation pages render the state.
        $this->get('/locations')->assertOk()->assertSee('North Depot');
        $this->get("/quotations/{$q->id}")->assertOk()->assertSee('Bed Tracking')->assertSee('Returned to North Depot');
        $this->get("/products/{$this->bed->id}")->assertOk()->assertSee('Where are the beds?');
    }

    public function test_limits_on_deliveries_and_returns(): void
    {
        $q = $this->booking(30, today(), today()->addDays(2));

        $this->deliver($q, 31)->assertSessionHasErrors('movement');            // more than booked
        $this->deliver($q, 25, [], $this->north)->assertSessionHasErrors('movement'); // only 20 in North
        $this->assertSame(20, $this->stock($this->north));

        $this->deliver($q, 10);
        $this->receive($q, ['good' => 8, 'lost' => 3])->assertSessionHasErrors('movement'); // only 10 out
        $this->assertSame(10, $this->stateOf($q)['at_client']);

        // Not on draft quotations.
        $draft = $this->booking(5, today(), today(), 'draft');
        $this->deliver($draft, 5)->assertSessionHasErrors('movement');
    }

    public function test_overdue_beds_keep_blocking_stock_until_returned(): void
    {
        $q = $this->booking(40, today()->subDays(6), today()->subDays(3)); // ended 3 days ago, 1 buffer day
        $this->deliver($q, 40);
        $service = app(AvailabilityService::class);

        $this->assertSame('overdue', $this->stateOf($q)['key']);
        $this->assertSame(80, $service->check([$this->bed->id], today()->addDays(10), today()->addDays(12))[$this->bed->id]['available']);

        $cell = $service->calendar(collect([$this->bed]), today(), today())['rows'][0]['cells'][today()->toDateString()];
        $this->assertSame(40, $cell['overdue']);

        $this->receive($q, ['good' => 40]);
        $this->assertSame(120, $service->check([$this->bed->id], today()->addDays(10), today()->addDays(12))[$this->bed->id]['available']);
    }

    public function test_cannot_cancel_while_beds_are_out_and_undo_restores_stock(): void
    {
        $q = $this->booking(10, today(), today()->addDay());
        $this->deliver($q, 10);

        $this->post("/quotations/{$q->id}/status", ['action' => 'cancel'])->assertSessionHas('error');
        $this->assertSame('accepted', $q->fresh()->status);

        $this->receive($q, ['damaged' => 4, 'lost' => 1, 'good' => 5]);
        [$delivery, $return] = $q->movements()->get()->all();

        $this->delete("/quotations/{$q->id}/movements/{$delivery->id}")->assertSessionHas('error'); // not the latest
        $this->delete("/quotations/{$q->id}/movements/{$return->id}")->assertSessionHas('success');
        $this->bed->refresh();
        $this->assertSame([120, 0, 90], [$this->bed->total_quantity, $this->bed->maintenance_quantity, $this->stock($this->main)]);
        $this->assertSame(10, $this->stateOf($q)['at_client']);

        $this->delete("/quotations/{$q->id}/movements/{$delivery->id}")->assertSessionHas('success');
        $this->assertSame(100, $this->stock($this->main));
        $this->post("/quotations/{$q->id}/status", ['action' => 'cancel'])->assertSessionHas('success');
    }

    public function test_accepted_revision_takes_over_deliveries(): void
    {
        $q = $this->booking(10, today(), today()->addDays(2));
        $this->deliver($q, 10);

        $this->post("/quotations/{$q->id}/status", ['action' => 'revise']);
        $revision = Quotation::where('parent_id', $q->id)->firstOrFail();
        $revision->items()->update(['quantity' => 8]);

        $docs = ['action' => 'accept', 'po_number' => 'PO1', 'so_number' => 'SO1',
            'po_files' => [UploadedFile::fake()->create('po.pdf', 10, 'application/pdf')], 'so_files' => [UploadedFile::fake()->create('so.pdf', 10, 'application/pdf')]];
        $this->post("/quotations/{$revision->id}/status", $docs)->assertSessionHas('error'); // 10 out, only 8 booked
        $this->assertSame('draft', $revision->fresh()->status);

        $revision->items()->update(['quantity' => 12]);
        $docs['po_files'] = [UploadedFile::fake()->create('po.pdf', 10, 'application/pdf')];
        $docs['so_files'] = [UploadedFile::fake()->create('so.pdf', 10, 'application/pdf')];
        $this->post("/quotations/{$revision->id}/status", $docs)->assertSessionHas('success');

        $state = $this->stateOf($revision->fresh());
        $this->assertSame([10, 2], [$state['at_client'], $state['to_deliver']]);
        $this->assertSame(0, $q->movements()->count());
    }

    public function test_warehouse_management(): void
    {
        $this->get('/warehouses')->assertOk()->assertSee('Main Warehouse')->assertSee('North Depot');
        $this->post('/warehouses', ['code' => 'sth', 'name' => 'South', 'is_active' => 1, 'is_default' => 1])->assertSessionHasNoErrors();
        $south = Warehouse::where('code', 'STH')->firstOrFail();
        $this->assertSame($south->id, Warehouse::defaultId());
        $this->assertFalse(Warehouse::find($this->main)->is_default);

        // A warehouse holding beds can't be deleted; the default one neither.
        $this->delete("/warehouses/{$this->north}")->assertSessionHas('error');
        $this->delete("/warehouses/{$south->id}")->assertSessionHas('error');
        $this->assertModelExists(Warehouse::find($this->north));
    }

    public function test_locations_show_beds_per_hotel_and_days_parked(): void
    {
        $late = $this->booking(12, today()->subDays(9), today()->subDays(2));
        $this->deliver($late, 12);
        \App\Models\BedMovement::where('quotation_id', $late->id)->update(['moved_at' => today()->subDays(9)->setTime(9, 0)]);

        $other = Client::create(['name' => 'Harbor Suites', 'is_active' => true]);
        $current = $this->booking(5, today(), today()->addDays(4));
        $current->forceFill(['client_id' => $other->id])->save();
        $this->deliver($current, 5);

        $this->get('/locations')->assertOk()
            ->assertSee('Where are the beds?')
            ->assertSee('At Hotels')
            ->assertSeeInOrder(['Grand Bay', '12', '9', 'days parked', '2 days late'])  // overdue hotel first
            ->assertSee('Harbor Suites')
            ->assertSee('17'); // beds at hotels in the fleet table

        $overdue = $this->get('/locations?overdue=1')->assertOk()->viewData('hotels');
        $this->assertSame(['Grand Bay'], collect($overdue->items())->pluck('client.name')->all());
        $this->assertSame(9, $overdue->items()[0]['longest']);
        $found = $this->get('/locations?search=harbor')->assertOk()->viewData('hotels');
        $this->assertSame(['Harbor Suites'], collect($found->items())->pluck('client.name')->all());
        $this->get('/locations?sort=name')->assertOk()->assertSeeInOrder(['Grand Bay', 'Harbor Suites']);
    }

    private function booking(int $qty, $start, $end, string $status = 'accepted'): Quotation
    {
        $q = (new Quotation)->forceFill([
            'quote_no' => 'QT-T-'.uniqid(), 'status' => $status, 'client_id' => $this->client->id,
            'start_date' => $start, 'end_date' => $end, 'days' => 1, 'delivery_address' => '12 Bay St',
        ]);
        $q->save();
        $q->items()->create(['product_id' => $this->bed->id, 'product_name' => $this->bed->name, 'quantity' => $qty, 'unit_price' => 150, 'price_source' => 'base', 'line_total' => 150 * $qty]);

        return $q;
    }

    private function deliver(Quotation $q, int $qty, array $extra = [], ?int $warehouse = null)
    {
        return $this->post("/quotations/{$q->id}/movements", $extra + [
            'type' => 'delivery', 'warehouse_id' => $warehouse ?? $this->main, 'items' => [$this->bed->id => ['quantity' => $qty]],
        ]);
    }

    private function receive(Quotation $q, array $counts, ?int $warehouse = null)
    {
        return $this->post("/quotations/{$q->id}/movements", [
            'type' => 'return', 'warehouse_id' => $warehouse ?? $this->main, 'items' => [$this->bed->id => $counts],
        ]);
    }

    private function stock(int $warehouseId): int
    {
        return (int) $this->bed->warehouseStocks()->where('warehouse_id', $warehouseId)->value('quantity');
    }

    private function stateOf(Quotation $q): array
    {
        return app(BedTracking::class)->status($q->fresh());
    }
}
