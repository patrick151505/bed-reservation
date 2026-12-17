<?php

namespace Tests\Feature;

use App\Models\Addon;
use App\Models\Client;
use App\Models\PricingTier;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use App\Services\AvailabilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QuotationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Product $single;
    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->create();
        $this->single = Product::create(['sku' => 'SGL', 'name' => 'Single Bed', 'base_price' => 150, 'buffer_days' => 1, 'is_active' => true]);
        $this->single->adjustStock('add', 100);

        $tier = PricingTier::create(['name' => 'Silver', 'adjustment_type' => 'fixed', 'direction' => 'discount', 'value' => 10, 'color' => 'gray']);
        $this->client = Client::create(['name' => 'Grand Bay', 'is_active' => true, 'pricing_tier_id' => $tier->id]);
        $this->client->addresses()->create(['label' => 'Main', 'address' => '12 Bay St', 'is_default' => true]);
    }

    public function test_create_quotation_calculates_prices_addons_and_totals(): void
    {
        $delivery = Addon::create(['name' => 'Delivery Fee', 'charge_type' => 'flat', 'price' => 500]);

        $this->actingAs($this->admin)->post('/quotations', [
            'client_id' => $this->client->id,
            'client_address_id' => $this->client->addresses->first()->id,
            'start_date' => '2027-01-01', 'end_date' => '2027-01-05',   // 5 days
            'discount' => 100, 'tax_rate' => 12,
            'items' => [['product_id' => $this->single->id, 'quantity' => 10, 'unit_price' => '140.00']],
            'addons' => [
                ['addon_id' => $delivery->id, 'name' => 'Delivery Fee', 'charge_type' => 'flat', 'quantity' => 1, 'unit_price' => 500],
                ['addon_id' => '', 'name' => 'Extra linen', 'charge_type' => 'per_day', 'quantity' => 2, 'unit_price' => 20],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $q = Quotation::with(['items', 'addons'])->first();
        $this->assertSame('QT-'.now()->year.'-0001', $q->quote_no);
        $this->assertSame(5, $q->days);
        $this->assertSame('tier', $q->items[0]->price_source);           // ₱150 − ₱10
        $this->assertEquals(7000, $q->items_total);                      // 10 × 140 × 5
        $this->assertEquals(700, $q->addons_total);                      // 500 + 2 × 20 × 5
        $this->assertEquals(912, $q->tax_amount);                        // (7700 − 100) × 12%
        $this->assertEquals(8512, $q->total);
        $this->assertSame('12 Bay St', $q->delivery_address);
    }

    public function test_new_address_can_be_saved_to_the_client(): void
    {
        $this->actingAs($this->admin)->post('/quotations', [
            'client_id' => $this->client->id,
            'client_address_id' => '',
            'delivery_address' => '45 Annex Rd, Makati',
            'save_address' => '1',
            'new_address_label' => 'Annex',
            'new_address_contact' => 'Ana',
            'new_address_phone' => '0917',
            'start_date' => '2027-01-01', 'end_date' => '2027-01-02',
            'items' => [['product_id' => $this->single->id, 'quantity' => 1]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $address = $this->client->addresses()->where('label', 'Annex')->firstOrFail();
        $this->assertSame('45 Annex Rd, Makati', $address->address);
        $this->assertSame('Ana', $address->contact_person);
        $this->assertFalse($address->is_default);                   // client already had a default

        $q = Quotation::first();
        $this->assertSame($address->id, $q->client_address_id);
        $this->assertSame('45 Annex Rd, Makati', $q->delivery_address);
    }

    public function test_new_address_without_save_is_only_used_on_the_quote(): void
    {
        $this->actingAs($this->admin)->post('/quotations', [
            'client_id' => $this->client->id,
            'delivery_address' => 'One-off site',
            'start_date' => '2027-01-01', 'end_date' => '2027-01-02',
            'items' => [['product_id' => $this->single->id, 'quantity' => 1]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, $this->client->addresses()->count());
        $this->assertNull(Quotation::first()->client_address_id);
        $this->assertSame('One-off site', Quotation::first()->delivery_address);
    }

    public function test_saving_a_new_address_needs_the_address_text(): void
    {
        $this->actingAs($this->admin)->post('/quotations', [
            'client_id' => $this->client->id,
            'save_address' => '1',
            'start_date' => '2027-01-01', 'end_date' => '2027-01-02',
            'items' => [['product_id' => $this->single->id, 'quantity' => 1]],
        ])->assertSessionHasErrors('delivery_address');
    }

    public function test_another_clients_address_is_ignored(): void
    {
        $other = Client::create(['name' => 'Other', 'is_active' => true]);
        $foreign = $other->addresses()->create(['label' => 'X', 'address' => 'Elsewhere', 'is_default' => true]);

        $this->actingAs($this->admin)->post('/quotations', [
            'client_id' => $this->client->id,
            'client_address_id' => $foreign->id,
            'start_date' => '2027-01-01', 'end_date' => '2027-01-02',
            'items' => [['product_id' => $this->single->id, 'quantity' => 1]],
        ])->assertSessionHasNoErrors();

        $this->assertNull(Quotation::first()->client_address_id);
    }

    public function test_manual_price_is_kept_and_flagged(): void
    {
        $q = $this->quote(10, '2027-01-01', '2027-01-02', price: '99');
        $this->assertSame('manual', $q->items[0]->price_source);
        $this->assertEquals(99, $q->items[0]->unit_price);
    }

    public function test_availability_uses_peak_day_and_buffer(): void
    {
        $a = $this->quote(60, '2027-01-01', '2027-01-05');
        $b = $this->quote(30, '2027-01-10', '2027-01-12');
        $this->accept($a);
        $this->accept($b);

        $service = app(AvailabilityService::class);
        $id = $this->single->id;

        // Jan 6 is A's buffer day → 60 booked.
        $this->assertSame(40, $service->check([$id], '2027-01-06', '2027-01-06')[$id]['available']);
        // Jan 7–8 free, but new request's own buffer (Jan 9) doesn't touch B (starts Jan 10).
        $this->assertSame(100, $service->check([$id], '2027-01-07', '2027-01-08')[$id]['available']);
        // Jan 1–12 overlaps both, but never on the same day → peak is 60, not 90.
        $this->assertSame(40, $service->check([$id], '2027-01-01', '2027-01-12')[$id]['available']);
        // Excluding A itself.
        $this->assertSame(100, $service->check([$id], '2027-01-01', '2027-01-05', $a->id)[$id]['available']);

        $this->actingAs($this->admin)
            ->getJson('/quotations/availability?start=2027-01-03&end=2027-01-04&products[]='.$id)
            ->assertOk()->assertJsonPath("{$id}.available", 40);
    }

    public function test_accept_requires_override_reason_when_short(): void
    {
        $this->accept($this->quote(80, '2027-02-01', '2027-02-03'));
        $short = $this->quote(30, '2027-02-02', '2027-02-04');

        $this->actingAs($this->admin)->post("/quotations/{$short->id}/status", ['action' => 'accept'] + $this->docs())
            ->assertSessionHas('error')->assertSessionHas('open_accept');
        $this->assertSame('draft', $short->fresh()->status);

        $this->post("/quotations/{$short->id}/status", ['action' => 'accept', 'override_reason' => 'Early return from Hotel X'] + $this->docs())
            ->assertSessionHas('success');
        $this->assertSame('accepted', $short->fresh()->status);
        $this->assertSame('Early return from Hotel X', $short->fresh()->override_reason);
    }

    public function test_status_flow_and_locking(): void
    {
        $q = $this->quote(5, '2027-03-01', '2027-03-02');
        $this->actingAs($this->admin);

        $this->post("/quotations/{$q->id}/status", ['action' => 'send']);
        $this->assertSame('sent', $q->fresh()->status);

        $this->accept($q);
        $this->get("/quotations/{$q->id}/edit")->assertRedirect("/quotations/{$q->id}");
        $this->put("/quotations/{$q->id}", [])->assertForbidden();
        $this->delete("/quotations/{$q->id}")->assertForbidden();

        $this->post("/quotations/{$q->id}/status", ['action' => 'cancel']);
        $this->assertSame('cancelled', $q->fresh()->status);
        $this->post("/quotations/{$q->id}/status", ['action' => 'send'])->assertSessionHas('error');
    }

    public function test_validation(): void
    {
        $this->actingAs($this->admin)->post('/quotations', [
            'client_id' => $this->client->id, 'start_date' => '2027-01-05', 'end_date' => '2027-01-01',
            'items' => [
                ['product_id' => $this->single->id, 'quantity' => 1],
                ['product_id' => $this->single->id, 'quantity' => 2],
            ],
        ])->assertSessionHasErrors(['end_date', 'items.0.product_id']);

        $this->post('/quotations', ['client_id' => $this->client->id, 'start_date' => '2027-01-01', 'end_date' => '2027-01-02'])
            ->assertSessionHasErrors('items');
    }

    public function test_pages_render(): void
    {
        $q = $this->quote(5, '2027-03-01', '2027-03-02');
        Addon::create(['name' => 'Delivery Fee', 'charge_type' => 'flat', 'price' => 500]);
        $this->actingAs($this->admin);

        foreach (['/quotations', '/quotations?status=draft', '/quotations?status=expired', '/quotations/create',
                  "/quotations/create?client={$this->client->id}", "/quotations/{$q->id}", "/quotations/{$q->id}/edit",
                  "/quotations/{$q->id}/print", '/addons', '/addons/create', '/dashboard'] as $url) {
            $this->get($url)->assertOk();
        }

        $this->getJson("/quotations/client-data/{$this->client->id}")
            ->assertOk()
            ->assertJsonPath("prices.{$this->single->id}.price", 140)
            ->assertJsonPath('addresses.0.label', 'Main');
    }

    public function test_client_terms_flow_into_quotation(): void
    {
        $this->actingAs($this->admin)->put("/clients/{$this->client->id}", [
            'name' => 'Grand Bay', 'is_active' => 1,
            'payment_terms' => 'Net 30 days', 'terms' => 'Liable for damaged beds.',
        ])->assertSessionHasNoErrors();

        $this->getJson("/quotations/client-data/{$this->client->id}")
            ->assertJsonPath('payment_terms', 'Net 30 days')
            ->assertJsonPath('terms', 'Liable for damaged beds.');

        $this->post('/quotations', [
            'client_id' => $this->client->id, 'start_date' => '2027-01-01', 'end_date' => '2027-01-02',
            'payment_terms' => 'COD', 'terms' => 'Special deal for this event.',
            'items' => [['product_id' => $this->single->id, 'quantity' => 1]],
        ])->assertSessionHasNoErrors();

        $q = Quotation::latest('id')->first();
        $this->assertSame('COD', $q->payment_terms);
        $this->get("/quotations/{$q->id}/print")->assertSee('COD')->assertSee('Special deal for this event.');
        $this->get("/clients/{$this->client->id}")->assertSee('Net 30 days');
    }

    public function test_revise_accepted_quotation(): void
    {
        $original = $this->quote(60, '2027-04-01', '2027-04-05');
        $this->accept($original);
        $this->actingAs($this->admin);

        // Revise → new draft copy, original stays accepted.
        $this->post("/quotations/{$original->id}/status", ['action' => 'revise'])->assertRedirect();
        $rev = Quotation::with('items')->where('parent_id', $original->id)->firstOrFail();
        $this->assertSame($original->quote_no.'-R1', $rev->quote_no);
        $this->assertSame('draft', $rev->status);
        $this->assertSame(60, $rev->items[0]->quantity);
        $this->assertSame('accepted', $original->fresh()->status);

        // Revising again opens the same draft instead of making R2.
        $this->post("/quotations/{$original->id}/status", ['action' => 'revise'])->assertRedirect("/quotations/{$rev->id}/edit");
        $this->assertSame(1, Quotation::where('parent_id', $original->id)->count());

        // Grow to 90 beds: only 100 in stock, but the original's 60 count as ours → no shortage.
        $this->put("/quotations/{$rev->id}", [
            'client_id' => $this->client->id, 'start_date' => '2027-04-01', 'end_date' => '2027-04-06',
            'items' => [['product_id' => $this->single->id, 'quantity' => 90]],
        ])->assertSessionHasNoErrors();
        $this->getJson("/quotations/availability?start=2027-04-01&end=2027-04-06&products[]={$this->single->id}&exclude[]={$rev->id}&exclude[]={$original->id}")
            ->assertJsonPath("{$this->single->id}.available", 100);

        // Accept revision → original superseded, only the revision's beds are booked.
        $this->accept($rev->fresh());
        $this->assertSame('superseded', $original->fresh()->status);
        $this->assertSame('accepted', $rev->fresh()->status);
        $this->assertSame(10, app(AvailabilityService::class)->check([$this->single->id], '2027-04-03', '2027-04-03')[$this->single->id]['available']);

        // New quotation numbers ignore revisions.
        $next = $this->quote(1, '2027-05-01', '2027-05-01');
        $this->assertSame('QT-'.now()->year.'-0002', $next->quote_no);

        $this->get("/quotations/{$original->id}")->assertOk()->assertSee('Superseded')->assertSee($rev->quote_no);
        $this->get("/quotations/{$rev->id}")->assertOk()->assertSee('Revision history');
    }

    public function test_rejected_revision_keeps_original_booking(): void
    {
        $original = $this->quote(20, '2027-06-01', '2027-06-02');
        $this->accept($original);
        $this->actingAs($this->admin)->post("/quotations/{$original->id}/status", ['action' => 'revise']);
        $rev = Quotation::where('parent_id', $original->id)->first();

        $this->post("/quotations/{$rev->id}/status", ['action' => 'reject']);
        $this->assertSame('accepted', $original->fresh()->status);
        $this->post("/quotations/{$original->id}/status", ['action' => 'revise']);
        $this->assertSame($original->quote_no.'-R2', Quotation::where('parent_id', $original->id)->latest('id')->first()->quote_no);
    }

    public function test_edit_history_records_before_and_after(): void
    {
        $double = Product::create(['sku' => 'DBL', 'name' => 'Double Bed', 'base_price' => 250, 'buffer_days' => 0, 'is_active' => true]);
        $q = $this->quote(10, '2027-07-01', '2027-07-03');
        $this->assertSame('created', $q->activities()->first()->event);

        // Change qty, dates and add a new product line.
        $this->actingAs($this->admin)->put("/quotations/{$q->id}", [
            'client_id' => $this->client->id, 'start_date' => '2027-07-01', 'end_date' => '2027-07-04',
            'payment_terms' => 'COD',
            'items' => [
                ['product_id' => $this->single->id, 'quantity' => 15],
                ['product_id' => $double->id, 'quantity' => 2],
            ],
        ])->assertSessionHasNoErrors();

        $log = $q->activities()->first();
        $this->assertSame('updated', $log->event);
        $changes = collect($log->changes)->keyBy('field');

        $this->assertSame('Jul 03, 2027', $changes['End date']['before']);
        $this->assertSame('Jul 04, 2027', $changes['End date']['after']);
        $this->assertSame('10 × ₱140.00/day', $changes['Bed: Single Bed']['before']);
        $this->assertSame('15 × ₱140.00/day', $changes['Bed: Single Bed']['after']);
        $this->assertSame('Not included', $changes['Bed: Double Bed']['before']);
        $this->assertSame('COD', $changes['Payment terms']['after']);
        $this->assertSame('Total', collect($log->changes)->last()['field']);

        // Saving with no changes doesn't add noise.
        $this->put("/quotations/{$q->id}", [
            'client_id' => $this->client->id, 'start_date' => '2027-07-01', 'end_date' => '2027-07-04', 'payment_terms' => 'COD',
            'items' => [['product_id' => $this->single->id, 'quantity' => 15], ['product_id' => $double->id, 'quantity' => 2]],
        ])->assertSessionHas('success', 'No changes to save.');
        $this->assertSame(2, $q->activities()->count());

        // Status changes are logged too.
        $this->post("/quotations/{$q->id}/status", ['action' => 'send']);
        $this->assertSame('Status: Draft → Sent', $q->activities()->first()->description);

        $this->get("/quotations/{$q->id}")->assertOk()->assertSee('Change History')->assertSee('Jul 04, 2027')->assertSee('Not included');
    }

    public function test_list_filters_by_status_checkboxes_and_dates(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 20)->setTime(10, 0));

        $old = $this->quote(1, '2027-03-01', '2027-03-02');           // created 40 days ago
        $old->forceFill(['created_at' => now()->subDays(40)])->save();
        $yesterday = $this->quote(1, '2027-02-10', '2027-02-12');
        $yesterday->forceFill(['created_at' => now()->subDay()])->save();
        $today = $this->quote(1, '2027-01-25', '2027-01-26');
        $this->accept($today);
        $this->actingAs($this->admin)->post("/quotations/{$yesterday->id}/status", ['action' => 'send']);

        $see = fn (string $url, array $in, array $out) => tap($this->get($url)->assertOk(), function ($res) use ($in, $out) {
            foreach ($in as $q) { $res->assertSee($q->quote_no); }
            foreach ($out as $q) { $res->assertDontSee($q->quote_no); }
        });

        $see('/quotations?status[]=draft&status[]=sent', [$old, $yesterday], [$today]);
        $see('/quotations?status[]=accepted', [$today], [$old, $yesterday]);
        $see('/quotations?date=today', [$today], [$old, $yesterday]);
        $see('/quotations?date=yesterday', [$yesterday], [$old, $today]);
        $see('/quotations?date=7d', [$today, $yesterday], [$old]);
        $see('/quotations?date=30d&status[]=draft', [], [$old, $yesterday, $today]);
        $see('/quotations?date=custom&from=2026-12-01&to=2026-12-15', [$old], [$yesterday, $today]);
        // Rental dates: active anywhere between Feb 11 and Mar 1.
        $see('/quotations?date=custom&date_field=rental&from=2027-02-11&to=2027-03-01', [$yesterday, $old], [$today]);
        $this->get('/quotations?status[]=bogus&date=custom&from=not-a-date')->assertOk();
    }

    public function test_accept_requires_po_and_so_numbers_and_files(): void
    {
        $q = $this->quote(5, '2027-05-01', '2027-05-02');

        $this->actingAs($this->admin)->post("/quotations/{$q->id}/status", ['action' => 'accept'])
            ->assertSessionHasErrors(['po_number', 'po_files', 'so_number', 'so_files']);
        $this->assertSame('draft', $q->fresh()->status);

        // Wrong file type is rejected.
        $bad = ['po_files' => [UploadedFile::fake()->create('po.docx', 10, 'application/msword')]] + $this->docs();
        $this->post("/quotations/{$q->id}/status", ['action' => 'accept'] + $bad)->assertSessionHasErrors('po_files.0');
        $this->assertSame('draft', $q->fresh()->status);

        $this->accept($q);
        $q->refresh();
        $this->assertSame('accepted', $q->status);
        $this->assertSame(['PO-1001', 'SO-2001'], [$q->po_number, $q->so_number]);
        $this->assertSame(['po', 'so'], $q->attachments()->orderBy('type')->pluck('type')->all());
        $q->attachments->each(fn ($file) => Storage::disk('local')->assertExists($file->path));
        $this->assertStringContainsString('P.O. PO-1001', $q->activities()->latest('id')->first()->description);

        // Searchable by P.O. number.
        $this->get('/quotations?search=PO-1001')->assertOk()->assertSee($q->quote_no);
    }

    public function test_attachments_can_be_viewed_added_and_deleted_safely(): void
    {
        $q = $this->quote(5, '2027-06-01', '2027-06-02');
        $this->accept($q);
        $po = $q->attachments()->where('type', 'po')->first();

        $this->get("/quotations/{$q->id}/attachments/{$po->id}")->assertOk();
        $this->get("/quotations/{$q->id}/attachments/{$po->id}?download=1")->assertDownload('po.pdf');
        $this->get("/quotations/{$q->id}")->assertOk()->assertSee('Booking Documents')->assertSee('PO-1001');

        // The only P.O. file cannot be deleted.
        $this->delete("/quotations/{$q->id}/attachments/{$po->id}")->assertSessionHas('error');
        $this->assertModelExists($po);

        // Update numbers and add a replacement P.O.; then the old one can go.
        $this->put("/quotations/{$q->id}/documents", [
            'po_number' => 'PO-1001-B', 'so_number' => 'SO-2001', 'type' => 'po',
            'files' => [UploadedFile::fake()->create('po-v2.pdf', 50, 'application/pdf')],
        ])->assertSessionHas('success');
        $this->assertSame('PO-1001-B', $q->fresh()->po_number);

        $this->delete("/quotations/{$q->id}/attachments/{$po->id}")->assertSessionHas('success');
        $this->assertModelMissing($po);
        Storage::disk('local')->assertMissing($po->path);

        // Files of another quotation are not reachable through this one.
        $other = $this->quote(1, '2027-06-10', '2027-06-11');
        $this->get("/quotations/{$other->id}/attachments/{$q->attachments()->first()->id}")->assertNotFound();

        // Documents are locked once the booking is cancelled.
        $this->post("/quotations/{$q->id}/status", ['action' => 'cancel']);
        $this->put("/quotations/{$q->id}/documents", ['po_number' => 'X', 'so_number' => 'Y'])->assertForbidden();
    }

    public function test_list_can_be_sorted_by_each_column(): void
    {
        $small = $this->quote(2, '2027-03-01', '2027-03-01');   // 2 beds, latest start
        $big = $this->quote(9, '2027-01-01', '2027-01-01');     // 9 beds, earliest start
        $other = Client::create(['name' => 'Alpha Inn', 'is_active' => true]);
        $alpha = $this->quote(5, '2027-02-01', '2027-02-01');
        $alpha->update(['client_id' => $other->id, 'status' => 'sent']);

        $order = fn (string $sort, string $dir) => $this->actingAs($this->admin)
            ->get("/quotations?sort={$sort}&dir={$dir}")->assertOk()
            ->viewData('quotations')->pluck('id')->all();

        $this->assertSame([$big->id, $alpha->id, $small->id], $order('beds', 'desc'));
        $this->assertSame([$small->id, $alpha->id, $big->id], $order('total', 'asc'));
        $this->assertSame([$big->id, $alpha->id, $small->id], $order('rental', 'asc'));
        $this->assertSame($alpha->id, $order('client', 'asc')[0]);            // Alpha Inn before Grand Bay
        $this->assertSame($alpha->id, $order('status', 'desc')[0]);           // Sent after Draft in the workflow
        $this->assertSame([$alpha->id, $big->id, $small->id], $order('quote_no', 'desc'));

        // Unknown values fall back to newest first.
        $this->assertSame([$alpha->id, $big->id, $small->id], $order('nope; drop', 'sideways'));
    }

    private function quote(int $qty, string $start, string $end, ?string $price = null): Quotation
    {
        $this->actingAs($this->admin)->post('/quotations', [
            'client_id' => $this->client->id, 'start_date' => $start, 'end_date' => $end,
            'items' => [['product_id' => $this->single->id, 'quantity' => $qty, 'unit_price' => $price]],
        ])->assertSessionHasNoErrors();

        return Quotation::with('items')->latest('id')->first();
    }

    private function accept(Quotation $q): void
    {
        $this->actingAs($this->admin)->post("/quotations/{$q->id}/status", ['action' => 'accept'] + $this->docs())->assertSessionHas('success');
    }

    /** Required P.O. / S.O. numbers and files for accepting. */
    private function docs(string $po = 'PO-1001', string $so = 'SO-2001'): array
    {
        return [
            'po_number' => $po,
            'po_files' => [UploadedFile::fake()->create('po.pdf', 120, 'application/pdf')],
            'so_number' => $so,
            'so_files' => [UploadedFile::fake()->image('so.jpg')],
        ];
    }
}
