<?php

namespace Tests\Feature;

use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginLogTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['email' => 'boss@example.com', 'password' => Hash::make('Secret123')]);
        $this->admin->forceFill(['role' => 'admin'])->save();
    }

    public function test_sign_in_events_are_recorded(): void
    {
        $agent = ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36 Edg/131.0'];

        $this->withServerVariables($agent)->post('/login', ['email' => 'boss@example.com', 'password' => 'wrong']);
        $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'whatever']);
        $this->withServerVariables($agent)->post('/login', ['email' => 'BOSS@example.com', 'password' => 'Secret123'])->assertRedirect();
        $this->post('/logout');

        $logs = LoginLog::orderBy('id')->get();
        $this->assertSame(['failed', 'failed', 'success', 'logout'], $logs->pluck('event')->all());
        $this->assertSame($this->admin->id, $logs[0]->user_id);         // known email: linked to the account
        $this->assertNull($logs[1]->user_id);                           // unknown email: just the email
        $this->assertSame('nobody@example.com', $logs[1]->email);
        $this->assertSame('Edge on Windows', $logs[2]->device());
        $this->assertSame('127.0.0.1', $logs[2]->ip);
        $this->assertStringNotContainsString('Secret123', LoginLog::pluck('email')->join(' ').LoginLog::pluck('user_agent')->join(' '));
    }

    public function test_lockout_and_deactivated_accounts_are_recorded(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->post('/login', ['email' => 'boss@example.com', 'password' => 'wrong']);
        }
        $this->assertSame(5, LoginLog::where('event', 'failed')->count());
        $this->assertSame(1, LoginLog::where('event', 'locked')->count());

        $maria = User::factory()->create(['email' => 'maria@example.com', 'password' => Hash::make('Maria1234')]);
        $maria->forceFill(['role' => 'staff', 'is_active' => false])->save();
        $this->post('/login', ['email' => 'maria@example.com', 'password' => 'Maria1234'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame('inactive', LoginLog::latest('id')->value('event'));

        // Signed in, then deactivated: the next request signs them out and logs it.
        $maria->forceFill(['is_active' => true])->save();
        $this->actingAs($maria)->get('/dashboard')->assertOk();
        $maria->forceFill(['is_active' => false])->save();
        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertSame('kicked', LoginLog::latest('id')->value('event'));
    }

    public function test_admin_sees_filters_and_exports_the_log_others_cannot(): void
    {
        LoginLog::insert([
            ['user_id' => $this->admin->id, 'email' => 'boss@example.com', 'event' => 'success', 'ip' => '10.0.0.1', 'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Safari/604.1', 'created_at' => now()],
            ['user_id' => null, 'email' => 'hacker@evil.test', 'event' => 'failed', 'ip' => '203.0.113.9', 'user_agent' => 'python-requests/2.31', 'created_at' => now()],
            ['user_id' => null, 'email' => 'root@evil.test', 'event' => 'failed', 'ip' => '203.0.113.9', 'user_agent' => 'python-requests/2.31', 'created_at' => now()],
            ['user_id' => null, 'email' => 'admin@evil.test', 'event' => 'locked', 'ip' => '203.0.113.9', 'user_agent' => null, 'created_at' => now()],
            ['user_id' => $this->admin->id, 'email' => 'boss@example.com', 'event' => 'success', 'ip' => '10.0.0.1', 'user_agent' => null, 'created_at' => now()->subDays(40)],
        ]);

        $response = $this->actingAs($this->admin)->get('/login-logs')->assertOk()
            ->assertSee('hacker@evil.test')->assertSee('iPhone')->assertSee('Script / bot');
        $this->assertSame(['signins' => 1, 'failed' => 2, 'locked' => 1, 'throttled' => 0, 'ips' => 2], $response->viewData('summary'));
        $this->assertSame('203.0.113.9', $response->viewData('suspicious')->first()->ip);

        $this->assertSame(3, $this->get('/login-logs?event=problems')->viewData('logs')->total());
        $this->assertSame(2, $this->get('/login-logs?event=failed')->viewData('logs')->total());
        $this->assertSame(3, $this->get('/login-logs?search=203.0.113')->viewData('logs')->total());
        $this->assertSame(2, $this->get("/login-logs?user={$this->admin->id}")->viewData('logs')->total());
        $this->assertSame(4, $this->get('/login-logs?from='.today()->toDateString())->viewData('logs')->total());
        $this->get('/login-logs?from=bad&to=2026-99-99&event=<x>')->assertOk();

        $csv = $this->get('/login-logs?export=csv&event=failed')->streamedContent();
        $this->assertStringContainsString('hacker@evil.test', $csv);
        $this->assertStringNotContainsString('boss@example.com', $csv);

        // Recent sign-ins show on the user page and on your own profile.
        $this->get("/users/{$this->admin->id}/edit")->assertSee('Recent sign-ins');
        $this->get('/profile')->assertSee('Your recent sign-ins')->assertSee('Safari on iPhone');

        $staff = User::factory()->create();
        $staff->forceFill(['role' => 'staff'])->save();
        $this->actingAs($staff->fresh())->get('/login-logs')->assertForbidden();
    }

    public function test_old_entries_are_pruned(): void
    {
        config(['security.login_log_days' => 30]);
        LoginLog::insert([
            ['event' => 'success', 'created_at' => now()->subDays(31)],
            ['event' => 'success', 'created_at' => now()->subDays(5)],
        ]);
        $this->artisan('model:prune', ['--model' => [LoginLog::class]])->assertSuccessful();
        $this->assertSame(1, LoginLog::count());
    }
}
