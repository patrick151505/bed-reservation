<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Csv;
use App\Support\ReportRange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Product $bed;
    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-15 10:00:00');
        $this->admin = User::factory()->create();
        $this->bed = Product::create(['sku' => 'SGL', 'name' => 'Single Bed', 'base_price' => 100, 'is_active' => true]);
        $this->bed->adjustStock('add', 10, null, null, Warehouse::defaultId());
        $this->client = Client::create(['name' => 'Grand Bay', 'is_active' => true]);
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_every_report_page_loads_and_guests_are_sent_to_login(): void
    {
        $this->booking('2026-06-10', '2026-06-12', 2, 600);

        foreach (['/reports', '/reports/sales', '/reports/collections', '/reports/aging', '/reports/utilization', '/reports/clients',
            '/reports/sales?range=last_12', '/reports/clients?sort=name', '/reports/aging?sort=oldest', '/reports/collections?method=cash'] as $url) {
            $this->get($url)->assertOk();
        }

        auth()->logout();
        $this->get('/reports/sales')->assertRedirect('/login');
        $this->get('/reports/sales?export=csv')->assertRedirect('/login');
    }

    public function test_sales_counts_accepted_bookings_starting_in_the_range(): void
    {
        $this->booking('2026-06-03', '2026-06-05', 2, 600, paid: 200);   // in June
        $this->booking('2026-06-30', '2026-07-02', 1, 300);              // starts in June, ends in July: still June
        $this->booking('2026-05-20', '2026-05-21', 1, 1000);             // May: previous period
        $this->booking('2026-06-10', '2026-06-11', 5, 9999, status: 'sent'); // not accepted: ignored

        $response = $this->get('/reports/sales?range=this_month')->assertOk();
        $summary = $response->viewData('summary');

        $this->assertSame(900.0, $summary['revenue']);
        $this->assertSame(2, $summary['bookings']);
        $this->assertSame(200.0, $summary['paid']);
        $this->assertSame(700.0, $summary['balance']);
        $this->assertSame(3, $summary['beds']);
        $this->assertSame(2 * 3 + 1 * 3, $summary['bed_days']);
        $this->assertSame(1000.0, $summary['previous']);
        $this->assertSame(-10, $summary['change']);
        $this->assertCount(30, $response->viewData('chart')); // one bar per day of June

        // Client search narrows everything.
        $other = Client::create(['name' => 'Seaside Hotel', 'is_active' => true]);
        $this->booking('2026-06-08', '2026-06-09', 1, 5000, client: $other);
        $this->assertSame(5000.0, $this->get('/reports/sales?search=Seaside')->viewData('summary')['revenue']);
    }

    public function test_sales_csv_export_streams_every_booking_and_escapes_formulas(): void
    {
        $evil = Client::create(['name' => '=HYPERLINK("http://evil.example","x")', 'is_active' => true]);
        $this->booking('2026-06-03', '2026-06-05', 2, 600, client: $evil);

        $response = $this->get('/reports/sales?export=csv&from=2026-06-01&to=2026-06-30')->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('sales_2026-06-01_to_2026-06-30.csv', $response->headers->get('Content-Disposition'));

        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF".'Booking,Client', $csv);
        $this->assertStringContainsString('"\'=HYPERLINK(', $csv); // neutralised, not a live formula
        $this->assertSame(2, substr_count(trim($csv), "\n") + 1); // header + 1 booking
    }

    public function test_collections_totals_payments_by_date_and_method(): void
    {
        $q = $this->booking('2026-06-01', '2026-06-03', 1, 1000);
        $this->payment($q, 300, '2026-06-02', 'cash');
        $this->payment($q, 200, '2026-06-14', 'gcash');
        $this->payment($q, 100, '2026-05-31', 'cash'); // last month

        $response = $this->get('/reports/collections')->assertOk();
        $this->assertSame(500.0, $response->viewData('summary')['total']);
        $this->assertSame(2, $response->viewData('summary')['count']);
        $this->assertSame(100.0, $response->viewData('summary')['previous']);
        $this->assertSame(['Cash', 'GCash / e-wallet'], array_column($response->viewData('methods'), 'label'));

        $this->assertSame(300.0, $this->get('/reports/collections?method=cash')->viewData('summary')['total']);
        $this->assertSame(500.0, $this->get('/reports/collections?method=bogus')->viewData('summary')['total']); // ignored

        $csv = $this->get('/reports/collections?export=csv')->streamedContent();
        $this->assertStringContainsString('2026-06-14,"Grand Bay",', $csv);
        $this->assertStringNotContainsString('2026-05-31', $csv);
    }

    public function test_aging_puts_open_balances_in_the_right_bucket(): void
    {
        $due = fn (int $daysLate) => today()->subDays($daysLate)->toDateString();
        $this->booking('2026-06-20', '2026-06-21', 1, 100, due: $due(-5));   // not yet due
        $this->booking('2026-05-01', '2026-05-02', 1, 200, due: $due(0));    // due today: not late yet
        $this->booking('2026-05-01', '2026-05-02', 1, 300, due: $due(1));    // 1–30
        $this->booking('2026-04-01', '2026-04-02', 1, 400, due: $due(30));   // 1–30
        $this->booking('2026-03-01', '2026-03-02', 1, 500, due: $due(45));   // 31–60
        $this->booking('2026-02-01', '2026-02-02', 1, 600, due: $due(75), paid: 100); // 61–90, 500 left
        $this->booking('2026-01-01', '2026-01-02', 1, 700, due: $due(120));  // over 90
        $this->booking('2026-01-01', '2026-01-02', 1, 800, due: $due(120), paid: 800); // fully paid: not listed

        $totals = $this->get('/reports/aging')->assertOk()->viewData('totals');
        $this->assertEquals(300, $totals->current);
        $this->assertEquals(700, $totals->b30);
        $this->assertEquals(500, $totals->b60);
        $this->assertEquals(500, $totals->b90);
        $this->assertEquals(700, $totals->b90plus);
        $this->assertEquals(2400, $totals->overdue);
        $this->assertEquals(2700, $totals->balance);
        $this->assertEquals(7, $totals->n);

        $csv = $this->get('/reports/aging?export=csv')->streamedContent();
        $this->assertStringContainsString('"Grand Bay",30,7,300,700,500,500,700,2400,2700,', $csv);
    }

    public function test_utilization_counts_only_the_days_inside_the_range(): void
    {
        // 4 beds, May 29 – Jun 3 (6 days): 3 of those days are in June → 12 bed-days, 3/6 of the revenue.
        $this->booking('2026-05-29', '2026-06-03', 4, 1200);
        // 2 beds, Jun 10 – Jun 14 (5 days) → 10 bed-days.
        $this->booking('2026-06-10', '2026-06-14', 2, 500);

        $response = $this->get('/reports/utilization?range=this_month')->assertOk();
        $row = $response->viewData('rows')->getCollection()->firstWhere('id', $this->bed->id);

        $this->assertSame(10, $row['rentable']);
        $this->assertSame(300, $row['capacity']);       // 10 beds × 30 days
        $this->assertSame(22, $row['bed_days']);
        $this->assertSame(7.3, $row['rate']);
        $this->assertSame(2, $row['bookings']);
        $this->assertEqualsWithDelta(600 + 500, $row['revenue'], 0.01);

        $csv = $this->get('/reports/utilization?export=csv')->streamedContent();
        $this->assertStringContainsString('"Single Bed",SGL,10,30,300,22,7.3,2,', $csv);
    }

    public function test_client_summary_groups_revenue_and_win_rate_per_client(): void
    {
        $other = Client::create(['name' => 'Seaside Hotel', 'is_active' => true]);
        $this->booking('2026-06-03', '2026-06-05', 1, 600, paid: 600);
        $this->booking('2026-06-10', '2026-06-11', 1, 400);
        $this->booking('2026-06-12', '2026-06-13', 1, 2000, client: $other);

        $response = $this->get('/reports/clients')->assertOk();
        $rows = $response->viewData('rows')->getCollection();
        $this->assertSame([$other->id, $this->client->id], $rows->pluck('client_id')->map(fn ($v) => (int) $v)->all());
        $this->assertEquals(1000, $rows[1]->revenue);
        $this->assertEquals(400, $rows[1]->balance);
        $this->assertEquals(2, $response->viewData('quoteStats')[$this->client->id]->won);

        $byName = $this->get('/reports/clients?sort=name')->viewData('rows')->getCollection();
        $this->assertSame([$this->client->id, $other->id], $byName->pluck('client_id')->map(fn ($v) => (int) $v)->all());

        $csv = $this->get('/reports/clients?export=csv')->streamedContent();
        $this->assertStringContainsString('"Seaside Hotel",1,2,2000,0,2000,2026-06-12,1,1', $csv);
    }

    public function test_report_ranges_handle_presets_custom_and_bad_input(): void
    {
        $range = fn (array $q) => ReportRange::fromRequest(Request::create('/', 'GET', $q));

        $this->assertSame(['2026-06-01', '2026-06-30'], [$range([])->fromDate(), $range([])->to->toDateString()]);
        $this->assertSame('2026-05-01', $range(['range' => 'last_month'])->fromDate());
        $this->assertSame('2025-07-01', $range(['range' => 'last_12'])->fromDate());
        $this->assertSame('month', $range(['range' => 'last_12'])->grouping());
        $this->assertCount(12, $range(['range' => 'last_12'])->periods());

        $swapped = $range(['from' => '2026-06-20', 'to' => '2026-06-01']);
        $this->assertSame(['2026-06-01', '2026-06-20', 'custom'], [$swapped->fromDate(), $swapped->to->toDateString(), $swapped->preset]);

        foreach (['2026-02-30', 'yesterday', '<script>', '1900-01-01'] as $bad) {
            $this->assertSame('this_month', $range(['from' => $bad, 'to' => $bad])->preset);
        }
        $this->assertSame('this_month', $range(['range' => 'everything'])->preset);

        // Ranges are capped at 10 years.
        $this->assertSame(10, (int) round($range(['from' => '2000-01-01', 'to' => '2026-06-15'])->from->diffInYears('2026-06-15')));

        $this->get('/reports/sales?from=2026-02-30&to=nope')->assertOk();
    }

    public function test_csv_cells_neutralise_spreadsheet_formulas(): void
    {
        foreach (['=1+1', '+SUM(A1)', '-2+3', '@cmd', "\tx"] as $danger) {
            $this->assertSame("'".$danger, Csv::cell($danger));
        }
        $this->assertSame('-25.50', Csv::cell('-25.50'));
        $this->assertSame(-25.5, Csv::cell(-25.5));
        $this->assertSame('Grand Bay', Csv::cell('Grand Bay'));
        $this->assertNull(Csv::cell(null));
    }

    private function booking(string $start, string $end, int $beds, float $total, float $paid = 0, string $status = 'accepted',
        ?Client $client = null, ?string $due = null): Quotation
    {
        $days = Quotation::daysBetween($start, $end);
        $q = (new Quotation)->forceFill([
            'quote_no' => 'QT-T-'.uniqid(), 'status' => $status, 'client_id' => ($client ?? $this->client)->id,
            'start_date' => $start, 'end_date' => $end, 'days' => $days, 'items_total' => $total, 'total' => $total,
            'amount_paid' => $paid, 'due_date' => $status === 'accepted' ? ($due ?? Carbon::parse($start)->addDays(30)->toDateString()) : null,
            'accepted_at' => $status === 'accepted' ? now() : null, 'valid_until' => today()->addDays(7),
        ]);
        $q->save();
        $q->items()->create(['product_id' => $this->bed->id, 'product_name' => $this->bed->name, 'quantity' => $beds,
            'unit_price' => $total / $beds / $days, 'price_source' => 'base', 'line_total' => $total]);

        return $q;
    }

    private function payment(Quotation $q, float $amount, string $date, string $method): void
    {
        (new Payment)->forceFill(['client_id' => $q->client_id, 'quotation_id' => $q->id, 'amount' => $amount,
            'paid_at' => $date, 'method' => $method, 'recorded_by' => $this->admin->id])->save();
    }
}
