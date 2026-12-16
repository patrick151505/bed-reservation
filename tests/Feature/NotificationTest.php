<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\Setting;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Notifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Product $bed;
    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::flushCache();
        $this->admin = User::factory()->create();
        $this->bed = Product::create(['sku' => 'SGL', 'name' => 'Single Bed', 'base_price' => 150, 'buffer_days' => 0, 'is_active' => true]);
        $this->bed->adjustStock('add', 100);
        $this->client = Client::create(['name' => 'Grand Bay', 'is_active' => true]);
        $this->actingAs($this->admin);
    }

    public function test_dispatch_reminders_follow_the_configured_days(): void
    {
        $in3 = $this->booking(10, today()->addDays(3), today()->addDays(5));
        $in2 = $this->booking(10, today()->addDays(2), today()->addDays(5));
        $today = $this->booking(10, today(), today()->addDays(5));
        $late = $this->booking(10, today()->subDay(), today()->addDays(5));
        $this->booking(10, today()->addDays(4), today()->addDays(5)); // too far ahead with default [3, 0]

        $keys = $this->keys();
        $this->assertContains("dispatch_due:{$in3->id}:3", $keys);
        $this->assertContains("dispatch_due:{$in2->id}:3", $keys);   // still inside the "3 days" stage
        $this->assertContains("dispatch_due:{$today->id}:0", $keys);
        $this->assertContains("dispatch_late:{$late->id}", $keys);
        $this->assertCount(4, $keys);
        $this->assertSame('Dispatch late by 1 day', $this->notes()->first()['title']); // most urgent first

        // Once dispatched, the reminder goes away.
        $this->post("/quotations/{$today->id}/movements", ['type' => 'delivery', 'warehouse_id' => Warehouse::defaultId(),
            'items' => [$this->bed->id => ['quantity' => 10]]])->assertSessionHas('success');
        $this->assertNotContains("dispatch_due:{$today->id}:0", $this->keys());
    }

    public function test_settings_change_what_is_notified(): void
    {
        $this->booking(10, today()->addDays(5), today()->addDays(6));
        $this->assertSame([], $this->keys());

        $this->get('/settings')->assertOk()->assertSee('Dispatch reminder');
        $this->put('/settings', ['notifications' => [
            'dispatch_due' => ['enabled' => '1', 'days' => '7, 3, 0'],
            'dispatch_late' => ['enabled' => '0'],
            'return_due' => ['enabled' => '1', 'days' => '1'],
            'return_overdue' => ['enabled' => '1'],
            'quote_expiring' => ['enabled' => '0', 'days' => ''],
            'overbooked' => ['enabled' => '1', 'days' => '14'],
        ]])->assertSessionHas('success');

        $this->assertSame([7, 3, 0], Notifications::settings()['dispatch_due']['days']);
        $this->assertFalse(Notifications::settings()['quote_expiring']['enabled']);
        $this->assertCount(1, $this->keys()); // the 5-days-ahead booking is now inside the 7-day stage

        $this->put('/settings', ['notifications' => ['dispatch_due' => ['enabled' => '1', 'days' => 'soon']]])
            ->assertSessionHasErrors('notifications.dispatch_due.days');
    }

    public function test_read_state_bell_and_page(): void
    {
        $q = $this->booking(10, today(), today()->addDay());
        $key = "dispatch_due:{$q->id}:0";

        $this->get('/dashboard')->assertOk()->assertSee('Dispatch today')->assertSee('Mark all read');
        $this->get("/notifications/open/{$key}")->assertRedirect("/quotations/{$q->id}");
        $this->assertTrue($this->notes()->firstWhere('key', $key)['read']);

        $this->get('/notifications')->assertOk()->assertSee('Dispatch today');
        $this->get('/notifications/open/dispatch_due:999:0')->assertRedirect('/notifications');
    }

    public function test_expiring_quotes_and_overbooked_days(): void
    {
        $quote = $this->booking(5, today()->addDays(20), today()->addDays(21), 'sent', validUntil: today()->addDays(2));
        $this->booking(80, today()->addDays(3), today()->addDays(4));
        $this->booking(40, today()->addDays(4), today()->addDays(4)); // 120 on day 4, only 100 owned

        $keys = $this->keys();
        $this->assertContains("quote_expiring:{$quote->id}:2", $keys);
        $this->assertContains("overbooked:{$this->bed->id}:".today()->addDays(4)->toDateString(), $keys);
    }

    private function booking(int $qty, $start, $end, string $status = 'accepted', $validUntil = null): Quotation
    {
        $q = (new Quotation)->forceFill([
            'quote_no' => 'QT-T-'.uniqid(), 'status' => $status, 'client_id' => $this->client->id,
            'start_date' => $start, 'end_date' => $end, 'days' => 1, 'valid_until' => $validUntil,
        ]);
        $q->save();
        $q->items()->create(['product_id' => $this->bed->id, 'product_name' => $this->bed->name, 'quantity' => $qty, 'unit_price' => 150, 'price_source' => 'base', 'line_total' => 150 * $qty]);

        return $q;
    }

    private function notes()
    {
        Setting::flushCache();
        app()->forgetScopedInstances();

        return app(Notifications::class)->for($this->admin);
    }

    private function keys(): array
    {
        return $this->notes()->pluck('key')->all();
    }
}
