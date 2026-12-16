<?php

namespace Tests\Feature;

use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['role' => 'admin'])->save();
    }

    public function test_too_many_requests_get_a_friendly_429_and_are_logged_once(): void
    {
        config(['security.limits.requests_per_minute' => 3]);
        $this->refreshLimiters();
        $this->actingAs($this->admin);

        for ($i = 0; $i < 3; $i++) {
            $this->get('/dashboard')->assertOk();
        }
        $this->get('/dashboard')->assertStatus(429)->assertSee('Slow down a little')->assertHeader('Retry-After');
        $this->get('/quotations')->assertStatus(429);
        $this->getJson('/quotations/availability')->assertStatus(429)->assertJsonStructure(['message']);

        $this->assertSame(1, LoginLog::where('event', 'throttled')->count()); // logged once, not per request

        // Limits are per user: someone else is not affected.
        $other = User::factory()->create();
        $other->forceFill(['role' => 'admin'])->save();
        $this->actingAs($other->fresh())->get('/dashboard')->assertOk();
    }

    public function test_saves_have_a_lower_limit_than_page_views(): void
    {
        config(['security.limits.writes_per_minute' => 2]);
        $this->refreshLimiters();
        $this->actingAs($this->admin);

        $this->post('/notifications/read-all')->assertRedirect();
        $this->post('/notifications/read-all')->assertRedirect();
        $this->post('/notifications/read-all')->assertStatus(429);
        $this->get('/dashboard')->assertOk(); // reading still works
    }

    public function test_csv_exports_are_limited(): void
    {
        config(['security.limits.exports_per_minute' => 2]);
        $this->refreshLimiters();
        $this->actingAs($this->admin);

        $this->get('/reports/sales?export=csv')->assertOk();
        $this->get('/reports/sales?export=csv')->assertOk();
        $this->get('/reports/sales?export=csv')->assertStatus(429);
        $this->get('/reports/sales')->assertOk(); // viewing the report is not an export
    }

    public function test_password_changes_are_limited(): void
    {
        config(['security.limits.password_changes' => 2]);
        $this->refreshLimiters();
        $this->actingAs($this->admin);

        $guess = fn ($n) => $this->put('/profile/password', ['current_password' => "guess{$n}", 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123']);
        $guess(1)->assertSessionHasErrors('current_password', null, 'password');
        $guess(2)->assertSessionHasErrors('current_password', null, 'password');
        $guess(3)->assertStatus(429);
    }

    public function test_login_limits_come_from_config(): void
    {
        config(['security.login.per_account' => 2]);
        $this->post('/login', ['email' => $this->admin->email, 'password' => 'x1']);
        $this->post('/login', ['email' => $this->admin->email, 'password' => 'x2']);
        $this->post('/login', ['email' => $this->admin->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame('locked', LoginLog::latest('id')->value('event'));
    }

    /** Limiters read config when defined, so re-register them after changing it. */
    private function refreshLimiters(): void
    {
        (new \App\Providers\AppServiceProvider($this->app))->boot();
    }
}
