<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\LockController;
use App\Models\Setting;
use App\Models\TrustedDevice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** The screen locks after the idle minutes set on the Settings page; PIN (or password) unlocks it. */
class AutoLockTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::flushCache(); // values are cached per request in a static array
        $this->user = User::factory()->create(['name' => 'Ana Reyes', 'email' => 'ana@example.com', 'password' => Hash::make('secret123')]);
    }

    public function test_default_is_five_minutes_and_settings_change_it(): void
    {
        $this->assertSame(5, LockController::minutes());

        $this->actingAs($this->user)->get('/settings')->assertOk()->assertSee('Auto-lock the screen');
        $this->put('/settings', ['auto_lock_minutes' => 15])->assertSessionHasNoErrors();
        Setting::flushCache();
        $this->assertSame(15, LockController::minutes());

        $this->put('/settings', ['auto_lock_minutes' => 999])->assertSessionHasErrors('auto_lock_minutes');
        $this->put('/settings', ['auto_lock_minutes' => 0])->assertSessionHasNoErrors();
        Setting::flushCache();
        $this->assertSame(0, LockController::minutes());
    }

    public function test_page_includes_the_lock_overlay_only_when_enabled(): void
    {
        $this->actingAs($this->user)->get('/dashboard')->assertSee('data-auto-lock', false)->assertSee('data-minutes="5"', false);

        Setting::put('auto_lock_minutes', 0);
        $this->get('/dashboard')->assertDontSee('data-auto-lock', false);
    }

    public function test_idle_time_locks_and_password_unlocks(): void
    {
        $this->actingAs($this->user)->get('/dashboard')->assertOk();

        $this->travel(6)->minutes();
        $this->get('/quotations')->assertRedirect(route('lock.show'));
        $this->get('/clients')->assertRedirect(route('lock.show'));                 // stays locked
        $this->getJson('/quotations/availability')->assertStatus(423);
        $this->get('/lock')->assertOk()->assertSee('Screen locked')->assertSee('Enter your password');

        $this->post('/lock/unlock', ['password' => 'wrong'])->assertSessionHasErrors(['password' => 'Wrong password. 4 tries left.']);
        $this->post('/lock/unlock', ['password' => 'secret123'])->assertRedirect('/quotations'); // back where they were
        $this->get('/clients')->assertOk();
    }

    public function test_activity_within_the_limit_keeps_it_open(): void
    {
        $this->actingAs($this->user)->get('/dashboard');
        foreach (range(1, 4) as $i) {
            $this->travel(4)->minutes();
            $this->post('/activity')->assertNoContent();
        }
        $this->get('/quotations')->assertOk();
    }

    public function test_page_tells_server_to_lock_and_json_unlock_with_pin(): void
    {
        // Log in with "Keep me logged in" and set a PIN, so this browser unlocks with it.
        $this->post('/login', ['email' => 'ana@example.com', 'password' => 'secret123', 'remember' => '1']);
        $cookie = $this->post('/pin/setup', ['pin' => '482915', 'pin_confirmation' => '482915'])->getCookie(TrustedDevice::COOKIE)->getValue();

        $this->withCookie(TrustedDevice::COOKIE, $cookie)->withCredentials(); // send the cookie with JSON calls too, like the browser
        $this->postJson('/lock')->assertNoContent();
        $this->get('/dashboard')->assertRedirect(route('lock.show'));
        $this->get('/lock')->assertSee('Enter your 6-digit PIN');

        $this->postJson('/lock/unlock', ['pin' => '000001'])->assertStatus(422)->assertJson(['message' => 'Wrong PIN. 4 tries left.']);
        $this->postJson('/lock/unlock', ['pin' => '482915'])->assertOk()->assertJson(['ok' => true]);
        $this->get('/dashboard')->assertOk();
    }

    public function test_five_wrong_tries_log_out(): void
    {
        $this->actingAs($this->user)->get('/dashboard');
        $this->postJson('/lock');

        foreach (range(1, 4) as $i) {
            $this->postJson('/lock/unlock', ['password' => 'nope'])->assertStatus(422);
        }
        $this->postJson('/lock/unlock', ['password' => 'nope'])->assertStatus(423)->assertJson(['redirect' => route('login')]);
        $this->assertGuest();
    }

    public function test_turned_off_never_locks(): void
    {
        Setting::put('auto_lock_minutes', 0);
        $this->actingAs($this->user)->get('/dashboard');
        $this->travel(3)->hours();
        $this->get('/quotations')->assertOk();
    }
}
