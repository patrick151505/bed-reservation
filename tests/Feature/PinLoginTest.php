<?php

namespace Tests\Feature;

use App\Models\LoginLog;
use App\Models\TrustedDevice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** "Keep me logged in" sets a 6-digit PIN for the device; the next login needs only that PIN. */
class PinLoginTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['name' => 'Ana Reyes', 'email' => 'ana@example.com', 'password' => Hash::make('secret123')]);
    }

    /** Log in with "Keep me logged in", set the PIN, and return the device cookie value. */
    private function rememberDevice(string $pin = '482915'): string
    {
        $this->post('/login', ['email' => 'ana@example.com', 'password' => 'secret123', 'remember' => '1'])
            ->assertRedirect(route('pin.setup'));

        $response = $this->post('/pin/setup', ['pin' => $pin, 'pin_confirmation' => $pin])->assertSessionHasNoErrors()->assertRedirect('/dashboard');
        $cookie = $response->getCookie(TrustedDevice::COOKIE)->getValue();

        $this->post('/logout');
        $this->flushSession();
        auth()->forgetGuards();

        return $cookie;
    }

    public function test_keep_me_logged_in_asks_for_a_pin_and_other_pages_wait(): void
    {
        $this->post('/login', ['email' => 'ana@example.com', 'password' => 'secret123', 'remember' => '1'])->assertRedirect(route('pin.setup'));
        $this->get('/dashboard')->assertRedirect(route('pin.setup'));
        $this->get('/pin/setup')->assertOk()->assertSee('Set a 6-digit PIN');

        // Skipping goes on without remembering the device.
        $this->post('/pin/skip')->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk();
        $this->assertSame(0, TrustedDevice::count());
    }

    public function test_login_without_keep_me_logged_in_skips_the_pin(): void
    {
        $this->post('/login', ['email' => 'ana@example.com', 'password' => 'secret123'])->assertRedirect('/dashboard');
        $this->get('/pin/setup')->assertRedirect('/dashboard');
    }

    public function test_pin_rules(): void
    {
        $this->post('/login', ['email' => 'ana@example.com', 'password' => 'secret123', 'remember' => '1']);

        // Setup allows 5 tries per 10 minutes, so 4 weak PINs + 1 mismatch.
        foreach (['12a456', '111111', '123456', '987654'] as $bad) {
            $this->post('/pin/setup', ['pin' => $bad, 'pin_confirmation' => $bad])->assertSessionHasErrors('pin');
        }
        $this->post('/pin/setup', ['pin' => '482915', 'pin_confirmation' => '482916'])->assertSessionHasErrors('pin');
        $this->assertSame(0, TrustedDevice::count());
    }

    public function test_remembered_device_logs_in_with_pin_only(): void
    {
        $cookie = $this->rememberDevice();
        $device = TrustedDevice::sole();
        $this->assertNotSame('482915', $device->pin_hash);       // only hashes are stored
        $this->assertStringNotContainsString(explode('|', $cookie)[1], $device->token_hash);

        $this->withCookie(TrustedDevice::COOKIE, $cookie)->get('/login')
            ->assertOk()->assertSee('Welcome back, Ana')->assertSee('Enter your 6-digit PIN');

        $this->withCookie(TrustedDevice::COOKIE, $cookie)->post('/login/pin', ['pin' => '482915'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($this->user);
        $this->assertSame(1, LoginLog::where('event', 'pin')->count());
        $this->assertNotNull($device->fresh()->last_used_at);
    }

    public function test_use_password_instead_shows_the_password_form(): void
    {
        $cookie = $this->rememberDevice();
        $this->withCookie(TrustedDevice::COOKIE, $cookie)->get('/login?password=1')->assertOk()->assertSee('Enter your password');
    }

    public function test_five_wrong_pins_forget_the_device(): void
    {
        $cookie = $this->rememberDevice();

        for ($i = 1; $i <= 4; $i++) {
            $this->withCookie(TrustedDevice::COOKIE, $cookie)->post('/login/pin', ['pin' => '000001'])
                ->assertSessionHasErrors(['pin' => 'Wrong PIN. '.(5 - $i).' '.(5 - $i === 1 ? 'try' : 'tries').' left.']);
        }
        $this->withCookie(TrustedDevice::COOKIE, $cookie)->post('/login/pin', ['pin' => '000001'])->assertRedirect(route('login'));

        $this->assertSame(0, TrustedDevice::count());
        $this->assertGuest();
        // Even the right PIN no longer works: the password is needed.
        $this->withCookie(TrustedDevice::COOKIE, $cookie)->post('/login/pin', ['pin' => '482915'])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame(1, LoginLog::where('event', 'pin_locked')->count());
    }

    public function test_forged_or_expired_cookie_is_refused(): void
    {
        $cookie = $this->rememberDevice();
        [$id] = explode('|', $cookie);

        $this->withCookie(TrustedDevice::COOKIE, $id.'|'.str_repeat('a', 64))->post('/login/pin', ['pin' => '482915'])->assertRedirect(route('login'));
        $this->assertGuest();

        TrustedDevice::query()->update(['expires_at' => now()->subMinute()]);
        $this->withCookie(TrustedDevice::COOKIE, $cookie)->get('/login')->assertSee('Enter your password');
        $this->assertSame(0, TrustedDevice::count());
    }

    public function test_deactivated_user_cannot_use_pin(): void
    {
        $cookie = $this->rememberDevice();
        $this->user->forceFill(['is_active' => false])->save();

        $this->withCookie(TrustedDevice::COOKIE, $cookie)->post('/login/pin', ['pin' => '482915'])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_password_change_removes_other_devices_and_profile_can_remove_one(): void
    {
        $this->rememberDevice();
        $other = TrustedDevice::sole();

        $this->actingAs($this->user)->get('/profile')->assertOk()->assertSee('Devices with PIN');
        $this->put('/profile/password', ['current_password' => 'secret123', 'password' => 'newpass456', 'password_confirmation' => 'newpass456'])
            ->assertSessionHasNoErrors();
        $this->assertModelMissing($other);

        // Removing one of your own devices; someone else's is not found.
        $mine = TrustedDevice::create(['user_id' => $this->user->id, 'token_hash' => str_repeat('b', 64), 'pin_hash' => 'x', 'expires_at' => now()->addDay()]);
        $stranger = User::factory()->create();
        $theirs = TrustedDevice::create(['user_id' => $stranger->id, 'token_hash' => str_repeat('c', 64), 'pin_hash' => 'x', 'expires_at' => now()->addDay()]);

        $this->delete("/profile/devices/{$theirs->id}")->assertNotFound();
        $this->delete("/profile/devices/{$mine->id}")->assertSessionHas('success');
        $this->assertModelMissing($mine);
        $this->assertModelExists($theirs);
    }
}
