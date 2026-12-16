<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Notifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Product $bed;
    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->create();
        $this->bed = Product::create(['sku' => 'SGL', 'name' => 'Single Bed', 'base_price' => 100, 'is_active' => true]);
        $this->bed->adjustStock('add', 100, null, null, Warehouse::defaultId());
        $this->client = Client::create(['name' => 'Grand Bay', 'is_active' => true]);
        $this->actingAs($this->admin);
    }

    public function test_clients_default_to_a_30_day_term(): void
    {
        $this->assertSame(30, $this->client->fresh()->term_days);

        $this->post('/clients', ['name' => 'No Term Given', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(30, Client::where('name', 'No Term Given')->value('term_days'));

        $this->post('/clients', ['name' => 'Net 15', 'term_days' => 15, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(15, Client::where('name', 'Net 15')->value('term_days'));

        $this->get('/clients/create')->assertOk()->assertSee('Credit term (days)')->assertSeeInOrder(['name="term_days"', 'value="30"'], false);
        $this->post('/clients', ['name' => 'Bad', 'term_days' => 999, 'is_active' => 1])->assertSessionHasErrors('term_days');
    }

    public function test_accepting_sets_the_due_date_from_the_client_term(): void
    {
        $this->client->update(['term_days' => 15]);
        $q = $this->accepted(today()->addDays(5), 1000);

        $this->assertSame(15, $q->term_days);
        $this->assertSame(today()->addDays(20)->toDateString(), $q->due_date->toDateString());
        $this->assertSame(['unpaid', 'Unpaid', 'gray'], $q->paymentStatus());

        // The due date can be changed, and it is logged.
        $this->put("/quotations/{$q->id}/due-date", ['due_date' => today()->addDays(40)->toDateString()])->assertSessionHas('success');
        $this->assertSame(today()->addDays(40)->toDateString(), $q->fresh()->due_date->toDateString());
        $this->assertStringContainsString('due date', $q->activities()->latest('id')->value('description'));
    }

    public function test_payments_reduce_the_balance_and_can_be_removed(): void
    {
        $q = $this->accepted(today()->addDay(), 1000);

        $this->pay($q, 400, ['proof' => UploadedFile::fake()->create('slip.pdf', 50, 'application/pdf'), 'reference' => 'BDO-123'])
            ->assertSessionHas('success');
        $q->refresh();
        $this->assertEquals(400, $q->amount_paid);
        $this->assertSame(600.0, $q->balance());
        $this->assertSame('partial', $q->paymentStatus()[0]);
        $payment = Payment::first();
        Storage::disk('local')->assertExists($payment->proof_path);
        $this->get("/payments/{$payment->id}/proof")->assertOk();

        // More than the balance, or a future date, is refused.
        $this->pay($q, 600.01)->assertSessionHasErrors('amount', null, 'payment');
        $this->pay($q, 10, ['paid_at' => today()->addDay()->toDateString()])->assertSessionHasErrors('paid_at', null, 'payment');

        $this->pay($q, 600)->assertSessionHas('success');
        $this->assertSame('paid', $q->fresh()->paymentStatus()[0]);
        $this->pay($q, 1)->assertSessionHas('error'); // already paid

        // A booking with payments can't be cancelled until the payments are removed.
        $this->post("/quotations/{$q->id}/status", ['action' => 'cancel'])->assertSessionHas('error');
        $this->assertSame('accepted', $q->fresh()->status);

        $this->delete("/payments/{$payment->id}")->assertSessionHas('success');
        Storage::disk('local')->assertMissing($payment->proof_path);
        $this->assertEquals(600, $q->fresh()->amount_paid);
        $this->assertStringContainsString('Payment removed', $q->activities()->latest('id')->value('description'));
    }

    public function test_client_balance_and_overdue(): void
    {
        $overdue = $this->accepted(today()->subDays(40), 1000);   // due 10 days ago
        $current = $this->accepted(today()->addDays(10), 500);     // due in 40 days
        $this->pay($overdue, 300);

        Client::attachBalances([$client = $this->client->fresh()]);
        $this->assertEquals(1500, $client->billed);
        $this->assertEquals(300, $client->paid);
        $this->assertEquals(1200, $client->balance);
        $this->assertEquals(700, $client->overdue);
        $this->assertTrue($overdue->fresh()->isOverdue());
        $this->assertFalse($current->fresh()->isOverdue());

        $other = Client::create(['name' => 'Paid Up Inn', 'is_active' => true]);
        $this->get('/clients')->assertOk()->assertSee('₱1,200.00')->assertSee('₱700.00 overdue');
        $this->get('/clients?balance=overdue')->assertOk()->assertSee('Grand Bay')->assertDontSee('Paid Up Inn');
        $this->get("/clients/{$this->client->id}")->assertOk()->assertSee('Remaining balance')->assertSee('Record Payment')->assertSee('days late');
        $this->get("/quotations/{$overdue->id}")->assertOk()->assertSee('Payments')->assertSee('days overdue');

        $this->get('/payments')->assertOk()->assertSee($overdue->quote_no)->assertSee($current->quote_no);
        $this->get('/payments?tab=overdue')->assertOk()->assertSee($overdue->quote_no)->assertDontSee($current->quote_no);
        $this->get('/payments?tab=payments')->assertOk()->assertSee('₱300.00');
        $this->get('/dashboard')->assertOk()->assertSee('Receivables')->assertSee('Overdue payments');

        // Notifications: overdue payment, and a reminder before the due date.
        $types = app(Notifications::class)->for($this->admin)->pluck('type');
        $this->assertContains('payment_overdue', $types);
        $this->assertNotContains('payment_due', $types); // 40 days away, reminders are 3 and 0 days before
    }

    public function test_payments_follow_an_accepted_revision(): void
    {
        $q = $this->accepted(today()->addDays(2), 1000);
        $this->pay($q, 250);

        $this->post("/quotations/{$q->id}/status", ['action' => 'revise']);
        $revision = Quotation::where('parent_id', $q->id)->firstOrFail();
        $this->assertEquals(0, $revision->amount_paid);
        $this->accept($revision);

        $this->assertSame('superseded', $q->fresh()->status);
        $this->assertEquals(0, $q->fresh()->amount_paid);
        $this->assertEquals(250, $revision->fresh()->amount_paid);
        $this->assertSame(1, Payment::where('quotation_id', $revision->id)->count());
    }

    private function accepted($start, float $total): Quotation
    {
        $q = (new Quotation)->forceFill([
            'quote_no' => 'QT-T-'.uniqid(), 'status' => 'draft', 'client_id' => $this->client->id,
            'start_date' => $start, 'end_date' => $start->copy()->addDays(2), 'days' => 3,
            'items_total' => $total, 'total' => $total, 'valid_until' => today()->addDays(7),
        ]);
        $q->save();
        $q->items()->create(['product_id' => $this->bed->id, 'product_name' => $this->bed->name, 'quantity' => 1,
            'unit_price' => $total, 'price_source' => 'base', 'line_total' => $total]);

        return $this->accept($q);
    }

    private function accept(Quotation $q): Quotation
    {
        $this->post("/quotations/{$q->id}/status", [
            'action' => 'accept', 'override_reason' => 'test',
            'po_number' => 'PO-1', 'po_files' => [UploadedFile::fake()->create('po.pdf', 10, 'application/pdf')],
            'so_number' => 'SO-1', 'so_files' => [UploadedFile::fake()->create('so.pdf', 10, 'application/pdf')],
        ])->assertSessionHasNoErrors();

        return tap($q->fresh(), fn ($q) => $this->assertSame('accepted', $q->status));
    }

    private function pay(Quotation $q, float $amount, array $extra = [])
    {
        return $this->post('/payments', $extra + [
            'quotation_id' => $q->id, 'amount' => $amount, 'paid_at' => today()->toDateString(), 'method' => 'bank_transfer',
        ]);
    }
}
