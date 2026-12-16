<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use App\Services\AvailabilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Product $bed;
    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->bed = Product::create(['sku' => 'SGL', 'name' => 'Single Bed', 'base_price' => 150, 'buffer_days' => 1, 'is_active' => true]);
        $this->bed->adjustStock('add', 100);
        $this->client = Client::create(['name' => 'Grand Bay', 'is_active' => true]);
    }

    public function test_calendar_counts_booked_buffer_and_open_quotes(): void
    {
        $this->quotation('accepted', 30, '2027-01-03', '2027-01-04');
        $this->quotation('sent', 50, '2027-01-04', '2027-01-05');
        $this->quotation('draft', 99, '2027-01-04', '2027-01-04', validUntil: '2026-01-01'); // expired: ignored
        $this->quotation('rejected', 99, '2027-01-04', '2027-01-04');                        // ignored

        $calendar = app(AvailabilityService::class)->calendar(collect([$this->bed]), Carbon::parse('2027-01-02'), Carbon::parse('2027-01-06'));
        $cells = $calendar['rows'][0]['cells'];

        $this->assertSame(['booked' => 0, 'buffer' => 0, 'overdue' => 0, 'pending' => 0, 'free' => 100], $cells['2027-01-02']);
        $this->assertSame(['booked' => 30, 'buffer' => 0, 'overdue' => 0, 'pending' => 50, 'free' => 70], $cells['2027-01-04']);
        $this->assertSame(['booked' => 0, 'buffer' => 30, 'overdue' => 0, 'pending' => 50, 'free' => 70], $cells['2027-01-05']); // 1 buffer day
        $this->assertSame(100, $cells['2027-01-06']['free']);
        $this->assertSame(70, $calendar['rows'][0]['min_free']);
        $this->assertCount(2, $calendar['entries'][$this->bed->id]['2027-01-04']);
    }

    public function test_open_revision_of_a_booking_is_not_counted_twice(): void
    {
        $booking = $this->quotation('accepted', 40, '2027-02-01', '2027-02-02');
        $revision = $this->quotation('draft', 45, '2027-02-01', '2027-02-02');
        $revision->forceFill(['parent_id' => $booking->id, 'revision' => 1])->save();

        $cells = app(AvailabilityService::class)
            ->calendar(collect([$this->bed]), Carbon::parse('2027-02-01'), Carbon::parse('2027-02-01'))['rows'][0]['cells'];

        $this->assertSame(['booked' => 40, 'buffer' => 0, 'overdue' => 0, 'pending' => 0, 'free' => 60], $cells['2027-02-01']);
    }

    public function test_page_renders_with_navigation_filters_and_quick_check(): void
    {
        $this->quotation('accepted', 30, '2027-03-02', '2027-03-03');
        $this->actingAs($this->admin);

        $this->get('/availability')->assertOk()->assertSee('Single Bed')->assertSee('Quick Check');
        $this->get('/availability?from=2027-03-01&days=7')->assertOk()->assertSee('Mar 1 – Mar 7, 2027')->assertSee('QT-');
        $this->get('/availability?from=garbage&days=999&product=abc')->assertOk(); // bad input falls back to defaults

        $this->get('/availability?check_start=2027-03-03&check_end=2027-03-01')->assertOk()
            ->assertViewHas('check', fn ($check) => $check->first()['available'] === 70)
            ->assertSee('start=2027-03-01&amp;end=2027-03-03', false);

        // "Create quotation for these dates" prefills the form.
        $this->get('/quotations/create?start=2027-03-01&end=2027-03-03')->assertOk()
            ->assertSee('value="2027-03-01"', false)->assertSee('value="2027-03-03"', false);
    }

    public function test_guests_cannot_see_availability(): void
    {
        $this->get('/availability')->assertRedirect('/login');
    }

    private function quotation(string $status, int $qty, string $start, string $end, ?string $validUntil = '2099-01-01'): Quotation
    {
        static $n = 0;
        $q = (new Quotation)->forceFill([
            'quote_no' => 'QT-T-'.++$n, 'status' => $status, 'client_id' => $this->client->id,
            'start_date' => $start, 'end_date' => $end, 'days' => 1, 'valid_until' => $validUntil,
        ]);
        $q->save();
        $q->items()->create(['product_id' => $this->bed->id, 'product_name' => $this->bed->name, 'quantity' => $qty, 'unit_price' => 150, 'price_source' => 'base', 'line_total' => 150 * $qty]);

        return $q;
    }
}
