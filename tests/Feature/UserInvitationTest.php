<?php

namespace Tests\Feature;

use App\Models\LoginLog;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserInvitationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('admin', 'Boss');
    }

    public function test_admin_creates_an_invite_link_and_the_person_signs_up_with_it(): void
    {
        $this->actingAs($this->admin)->post('/invitations', [
            'email' => '  Maria@Example.com ', 'name' => 'Maria', 'role' => 'warehouse', 'days' => 3,
        ])->assertRedirect();

        $invite = UserInvitation::sole();
        $this->assertSame('maria@example.com', $invite->email);
        $this->assertTrue($invite->expires_at->between(now()->addDays(3)->subMinute(), now()->addDays(3)->addMinute()));
        $this->assertNotSame($invite->token, $invite->getRawOriginal('token'), 'token is stored encrypted');

        $link = $invite->link();
        $this->get(route('invitations.show', $invite))->assertOk()->assertSee($link)->assertSee('Copy link');
        $this->get('/users')->assertOk()->assertSee('Pending invites')->assertSee('Maria');

        // The invited person (not signed in) opens the link and sets a password.
        auth()->logout();
        $this->get($link)->assertOk()->assertSee('maria@example.com')->assertSee('Warehouse');
        $this->post($link, ['name' => 'Maria Santos', 'password' => 'secret123', 'password_confirmation' => 'secret123'])
            ->assertRedirect('/dashboard');

        $user = User::where('email', 'maria@example.com')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('warehouse', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('secret123', $user->password));
        $this->assertSame($user->id, $invite->fresh()->user_id);
        $this->assertNotNull($invite->fresh()->accepted_at);
        $this->assertTrue(LoginLog::where('event', 'invited')->where('user_id', $user->id)->exists());

        // One time only.
        auth()->logout();
        $this->get($link)->assertStatus(410)->assertSee("doesn't work", false);
        $this->post($link, ['name' => 'X', 'password' => 'secret123', 'password_confirmation' => 'secret123'])->assertStatus(410);
        $this->assertSame(1, User::where('email', 'maria@example.com')->count());
    }

    public function test_expired_unknown_and_renewed_links(): void
    {
        $invite = $this->invite('juan@example.com');
        $oldLink = $invite->link();

        $this->get('/invite/'.str_repeat('a', 48))->assertStatus(410);
        $this->get('/invite/short')->assertStatus(410);

        $this->travel(8)->days();
        $this->get($oldLink)->assertStatus(410);
        $this->post($oldLink, ['name' => 'Juan', 'password' => 'secret123', 'password_confirmation' => 'secret123'])->assertStatus(410);
        $this->assertGuest();

        // Admin makes a new link: the old one stays dead, the new one works.
        $this->actingAs($this->admin)->post(route('invitations.renew', $invite))->assertRedirect();
        $newLink = $invite->fresh()->link();
        $this->assertNotSame($oldLink, $newLink);
        auth()->logout();
        $this->get($oldLink)->assertStatus(410);
        $this->get($newLink)->assertOk();
    }

    public function test_cancelled_invite_stops_working_and_one_open_invite_per_email(): void
    {
        $this->actingAs($this->admin);
        $first = $this->invite('ana@example.com');
        $firstLink = $first->link();

        // A second invite for the same email replaces the first.
        $this->post('/invitations', ['email' => 'ana@example.com', 'role' => 'staff', 'days' => 7])->assertRedirect();
        $this->assertSame(1, UserInvitation::count());
        $second = UserInvitation::sole();

        $this->delete(route('invitations.destroy', $second))->assertRedirect('/users');
        $this->assertSame(0, UserInvitation::count());

        auth()->logout();
        $this->get($firstLink)->assertStatus(410);
        $this->get(route('invite.show', 'x'))->assertStatus(410);
    }

    public function test_validation_and_access_rules(): void
    {
        $existing = $this->user('staff', 'Existing');

        $this->actingAs($this->admin)->post('/invitations', ['email' => $existing->email, 'role' => 'staff', 'days' => 7])
            ->assertSessionHasErrors('email');
        $this->post('/invitations', ['email' => 'a@example.com', 'role' => 'owner', 'days' => 7])->assertSessionHasErrors('role');
        $this->post('/invitations', ['email' => 'a@example.com', 'role' => 'staff', 'days' => 365])->assertSessionHasErrors('days');

        // Only admins manage invites.
        $invite = $this->invite('b@example.com');
        $this->actingAs($existing)->get('/invitations/create')->assertForbidden();
        $this->post('/invitations', ['email' => 'c@example.com', 'role' => 'admin', 'days' => 7])->assertForbidden();
        $this->get(route('invitations.show', $invite))->assertForbidden();
        $this->post(route('invitations.renew', $invite))->assertForbidden();
        $this->delete(route('invitations.destroy', $invite))->assertForbidden();

        // A signed-in person opening someone's link is told to log out, and cannot use it.
        $link = $invite->link();
        $this->get($link)->assertOk()->assertSee("You're signed in", false);
        $this->post($link, ['name' => 'B', 'password' => 'secret123', 'password_confirmation' => 'secret123'])->assertRedirect($link);
        $this->assertFalse(User::where('email', 'b@example.com')->exists());

        // Weak password and mismatch are refused.
        auth()->logout();
        $this->post($link, ['name' => 'B', 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post($link, ['name' => 'B', 'password' => 'secret123', 'password_confirmation' => 'secret124'])->assertSessionHasErrors('password');
        $this->assertNull($invite->fresh()->accepted_at);

        // Someone got an account with that email meanwhile: the link no longer creates one.
        $this->user('staff', 'Taken')->forceFill(['email' => 'b@example.com'])->save();
        $this->post($link, ['name' => 'B', 'password' => 'secret123', 'password_confirmation' => 'secret123'])->assertStatus(410);
    }

    private function invite(string $email, string $role = 'staff'): UserInvitation
    {
        $invite = new UserInvitation(['email' => $email, 'role' => $role, 'invited_by' => $this->admin->id]);
        $invite->issueToken()->save();

        return $invite;
    }

    private function user(string $role, string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->forceFill(['role' => $role, 'is_active' => true])->save();

        return $user->fresh();
    }
}
