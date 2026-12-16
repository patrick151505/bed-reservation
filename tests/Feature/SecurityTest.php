<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Payment;
use App\Models\Quotation;
use App\Models\QuotationAttachment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Attacks the app should refuse. Runs against the in-memory test database only. */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private string $log;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->create(['email' => 'admin@example.com', 'password' => Hash::make('Secret123')]);
        $this->log = storage_path('framework/testing-security.log');
        @unlink($this->log);
        config(['logging.channels.security' => ['driver' => 'single', 'path' => $this->log, 'level' => 'debug']]);
    }

    protected function tearDown(): void
    {
        @unlink($this->log);
        parent::tearDown();
    }

    public function test_every_page_requires_login(): void
    {
        // Open on purpose: login, health check, files, and invite links (a valid secret token is required; see UserInvitationTest).
        $open = ['login', 'up', 'storage/{path}', 'invite/{token}'];
        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || in_array($route->uri(), $open, true) || str_starts_with($route->uri(), '_')) {
                continue;
            }
            $uri = str_replace(['{key}', '{name}'], ['quote_expiring:1', 'ikf-backup-2026-01-01-000000.zip'], $route->uri()); // match the routes' patterns
            $uri = preg_replace('/\{[^}]+\}/', '1', $uri);
            if ($uri === '/') {
                continue; // redirects to /dashboard
            }
            $this->get('/'.$uri)->assertRedirect('/login');
        }
        // Writes too.
        $this->post('/payments', ['quotation_id' => 1, 'amount' => 1])->assertRedirect('/login');
        $this->delete('/clients/1')->assertRedirect('/login');
    }

    public function test_security_headers(): void
    {
        $response = $this->get('/login');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'same-origin');
        $csp = $response->headers->get('Content-Security-Policy');
        foreach (["frame-ancestors 'self'", "object-src 'none'", "base-uri 'self'", "form-action 'self'"] as $rule) {
            $this->assertStringContainsString($rule, $csp);
        }
        $this->assertFalse($response->headers->has('Strict-Transport-Security')); // only over HTTPS
    }

    public function test_brute_force_lockout_and_logging_without_password(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'admin@example.com', 'password' => "wrong-pass-{$i}"]);
        }
        // Correct password is refused while locked out.
        $message = $this->post('/login', ['email' => 'admin@example.com', 'password' => 'Secret123'])
            ->assertSessionHasErrors('email')->getSession()->get('errors')->first('email');
        $this->assertMatchesRegularExpression('/^Too many login attempts\. Please try again in (5\d|60) seconds\.$/', $message);
        $this->assertGuest();

        $log = file_get_contents($this->log);
        $this->assertStringContainsString('Login failed', $log);
        $this->assertStringContainsString('Login locked out', $log);
        $this->assertStringNotContainsString('wrong-pass', $log);
        $this->assertStringNotContainsString('Secret123', $log);
    }

    public function test_one_ip_cannot_spray_many_emails(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->post('/login', ['email' => "user{$i}@example.com", 'password' => 'Password1']);
        }
        $this->post('/login', ['email' => 'admin@example.com', 'password' => 'Secret123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_no_account_enumeration(): void
    {
        $known = $this->post('/login', ['email' => 'admin@example.com', 'password' => 'nope'])->getSession()->get('errors')->first('email');
        $unknown = $this->post('/login', ['email' => 'ghost@example.com', 'password' => 'nope'])->getSession()->get('errors')->first('email');
        $this->assertSame($known, $unknown);
    }

    public function test_session_id_changes_on_login_and_logout_invalidates(): void
    {
        $this->get('/login');
        $before = session()->getId();
        $this->post('/login', ['email' => 'admin@example.com', 'password' => 'Secret123'])->assertRedirect('/dashboard');
        $this->assertNotSame($before, session()->getId()); // no session fixation
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_deactivated_account_is_signed_out_on_next_request(): void
    {
        $this->actingAs($this->admin)->get('/dashboard')->assertOk();
        $this->admin->forceFill(['is_active' => false])->save();

        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertStringContainsString('Deactivated account signed out', file_get_contents($this->log));
    }

    public function test_unknown_role_has_no_access_and_roles_are_enforced_on_the_server(): void
    {
        $stranger = User::factory()->create();
        $stranger->forceFill(['role' => 'superuser'])->save();
        $this->actingAs($stranger->fresh())->get('/dashboard')->assertForbidden();
        $this->assertStringContainsString('Unknown role denied', file_get_contents($this->log));

        $staff = User::factory()->create();
        $staff->forceFill(['role' => 'staff'])->save();
        $this->actingAs($staff->fresh())->get('/dashboard')->assertOk();
        $this->get('/settings')->assertForbidden();
        $this->put('/settings', [])->assertForbidden();
        $this->get('/users')->assertForbidden();

        $warehouse = User::factory()->create();
        $warehouse->forceFill(['role' => 'warehouse'])->save();
        $this->actingAs($warehouse->fresh())->post('/payments', ['quotation_id' => 1])->assertForbidden();
        $this->get('/reports/sales?export=csv')->assertForbidden();
    }

    public function test_profile_cannot_escalate_role_or_reactivate(): void
    {
        $this->actingAs($this->admin)->put('/profile', [
            'name' => 'Me', 'email' => 'admin@example.com', 'role' => 'superadmin', 'is_active' => 1, 'id' => 999,
        ])->assertSessionHasNoErrors();

        $fresh = $this->admin->fresh();
        $this->assertSame('Me', $fresh->name);
        $this->assertSame('admin', $fresh->role);
        $this->assertSame($this->admin->id, $fresh->id);
    }

    public function test_stored_xss_is_escaped(): void
    {
        $evil = '<script>alert("x")</script><img src=x onerror=alert(1)>';
        $client = Client::create(['name' => $evil, 'contact_person' => $evil, 'notes' => $evil, 'is_active' => true]);
        $client->addresses()->create(['label' => $evil, 'address' => $evil, 'is_default' => true]);

        foreach (['/clients', "/clients/{$client->id}", '/payments'] as $url) {
            $html = $this->actingAs($this->admin)->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('<script>alert("x")</script>', $html, $url);
            $this->assertStringNotContainsString('<img src=x onerror', $html, $url);
        }
        $this->get("/clients/{$client->id}")->assertSee('&lt;script&gt;', false);
    }

    public function test_sql_injection_in_search_and_filters_is_harmless(): void
    {
        Client::create(['name' => 'Grand Bay', 'is_active' => true]);
        $this->actingAs($this->admin);

        foreach (["' OR 1=1 --", '%', '_', "1; DROP TABLE clients; --", "\\' UNION SELECT password FROM users --"] as $payload) {
            $this->get('/quotations?search='.urlencode($payload))->assertOk();
            $this->get('/clients?search='.urlencode($payload))->assertOk();
            $this->get('/locations?sort='.urlencode($payload).'&search='.urlencode($payload))->assertOk();
            $this->get('/payments?tab='.urlencode($payload).'&search='.urlencode($payload))->assertOk();
            $this->get('/quotations?status[]='.urlencode($payload).'&date_field='.urlencode($payload))->assertOk();
        }
        // An injection that "worked" would list every client; it must match nothing.
        $this->get('/clients?search='.urlencode("' OR 1=1 --"))->assertOk()->assertSee('No clients found');
        $this->assertSame(1, Client::count()); // table still there
    }

    public function test_dangerous_uploads_are_rejected(): void
    {
        $this->actingAs($this->admin);
        $q = $this->acceptedQuotation();

        // Real files, so the type is detected from the CONTENT (fake test files report it from the name).
        $real = function (string $name, string $content) {
            $path = tempnam(sys_get_temp_dir(), 'up');
            file_put_contents($path, $content);

            return new UploadedFile($path, $name, null, null, true);
        };
        $bad = [
            $real('shell.php', '<?php system($_GET["c"]); ?>'),
            $real('page.html', '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>'),
            $real('fake.pdf', '<?php echo "pretending to be a pdf"; ?>'), // right extension, wrong content
            $real('photo.jpg.php', "\xFF\xD8\xFF\xE0<?php system('id'); ?>"),
        ];
        foreach ($bad as $file) {
            $this->post('/payments', ['quotation_id' => $q->id, 'amount' => 10, 'paid_at' => today()->toDateString(), 'method' => 'cash', 'proof' => $file])
                ->assertSessionHasErrors('proof', null, 'payment');
        }
        $this->assertSame(0, Payment::count());

        // SVG (can carry script) is not accepted as a profile photo.
        $svg = $real('a.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>');
        $this->put('/profile', ['name' => 'A', 'email' => 'admin@example.com', 'avatar' => $svg])->assertSessionHasErrors('avatar', null, 'profile');
    }

    public function test_files_of_another_booking_are_not_reachable(): void
    {
        $this->actingAs($this->admin);
        $a = $this->acceptedQuotation();
        $b = $this->acceptedQuotation();
        $file = QuotationAttachment::store($a, UploadedFile::fake()->create('po.pdf', 10, 'application/pdf'), 'po', $this->admin->id);

        $this->get("/quotations/{$a->id}/attachments/{$file->id}")->assertOk();
        $this->get("/quotations/{$b->id}/attachments/{$file->id}")->assertNotFound();   // IDOR via mismatched parent
        $this->delete("/quotations/{$b->id}/attachments/{$file->id}")->assertNotFound();
        $this->assertNotNull($file->fresh());

        $this->post('/logout');
        $this->get("/quotations/{$a->id}/attachments/{$file->id}")->assertRedirect('/login'); // private files need login
    }

    public function test_totals_and_status_cannot_be_forced_from_the_form(): void
    {
        $this->actingAs($this->admin);
        $q = $this->acceptedQuotation();

        // Extra fields are ignored; payment is capped at the real balance.
        $this->post('/payments', [
            'quotation_id' => $q->id, 'amount' => 999999, 'paid_at' => today()->toDateString(), 'method' => 'cash',
            'client_id' => 999, 'recorded_by' => 999,
        ])->assertSessionHasErrors('amount', null, 'payment');

        $this->post('/payments', ['quotation_id' => $q->id, 'amount' => 100, 'paid_at' => today()->toDateString(), 'method' => 'cash', 'client_id' => 999, 'recorded_by' => 999]);
        $payment = Payment::firstOrFail();
        $this->assertSame($q->client_id, $payment->client_id);
        $this->assertSame($this->admin->id, $payment->recorded_by);

        // Editing a locked (accepted) booking is refused server-side.
        $this->put("/quotations/{$q->id}", ['client_id' => $q->client_id, 'start_date' => today()->toDateString(), 'end_date' => today()->toDateString(), 'items' => []])
            ->assertForbidden();
        $this->post("/quotations/{$q->id}/status", ['action' => 'hacked'])->assertSessionHasErrors('action');
        $this->assertSame('accepted', $q->fresh()->status);
    }

    private function acceptedQuotation(): Quotation
    {
        $client = Client::firstOrCreate(['name' => 'Grand Bay'], ['is_active' => true]);
        $q = (new Quotation)->forceFill([
            'quote_no' => 'QT-S-'.uniqid(), 'status' => 'accepted', 'client_id' => $client->id,
            'start_date' => today(), 'end_date' => today()->addDay(), 'days' => 2, 'total' => 500, 'items_total' => 500,
            'due_date' => today()->addDays(30), 'term_days' => 30,
        ]);
        $q->save();

        return $q;
    }
}
