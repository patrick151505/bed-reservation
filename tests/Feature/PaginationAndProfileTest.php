<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaginationAndProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_paginate_with_jump_per_page_and_out_of_range_pages(): void
    {
        $admin = User::factory()->create();
        $client = Client::create(['name' => 'Grand Bay', 'is_active' => true]);
        $rows = [];
        for ($i = 1; $i <= 130; $i++) {
            $rows[] = ['quote_no' => sprintf('QT-2026-%04d', $i), 'number_year' => 2026, 'number_seq' => $i, 'client_id' => $client->id,
                'status' => 'draft', 'start_date' => '2027-01-01', 'end_date' => '2027-01-02', 'days' => 2,
                'created_at' => now()->subMinutes(200 - $i), 'updated_at' => now()];
        }
        DB::table('quotations')->insert($rows);
        $this->actingAs($admin);

        // Default 25 per page, newest first; component shows totals, jump box and first/last.
        $this->get('/quotations')->assertOk()
            ->assertSee('Showing')->assertSee('of <b class="text-ink">130</b>', false)
            ->assertSee('QT-2026-0130')->assertDontSee('QT-2026-0105')
            ->assertSee('name="page"', false)->assertSee('of 6');

        $this->get('/quotations?page=6')->assertOk()->assertSee('QT-2026-0001')->assertDontSee('QT-2026-0130');
        $this->get('/quotations?per_page=100&page=2')->assertOk()->assertSee('QT-2026-0030')->assertSee('of 2');
        $this->get('/quotations?page=9999')->assertOk()->assertSee('QT-2026-0001'); // clamps to the last page
        $this->get('/quotations?per_page=7')->assertOk()->assertSee('QT-2026-0106'); // not allowed → default 25

        // Filters survive paging.
        $this->get('/quotations?search=QT-2026-01&page=2&per_page=10')->assertOk()->assertSee('QT-2026-0120')->assertSee('value="QT-2026-01"', false);
        // A plain number finds the quote by its sequence.
        $this->get('/quotations?search=42')->assertOk()->assertSee('QT-2026-0042');

        // Numbering continues from the sequence, past 9999 too.
        DB::table('quotations')->where('quote_no', 'QT-2026-0130')->update(['number_seq' => 9999, 'number_year' => (int) now()->format('Y')]);
        $this->assertSame('QT-'.now()->format('Y').'-10000', Quotation::nextNumber());

        foreach (['/clients', '/products', '/pricing-tiers', '/addons', '/warehouses', '/notifications', '/locations', '/availability'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_attention_popup_after_login_and_remember_me(): void
    {
        $user = User::factory()->create(['email' => 'a@example.com', 'password' => Hash::make('secret123')]);

        $this->post('/login', ['email' => 'a@example.com', 'password' => 'secret123'])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertSee('All clear today');
        $this->get('/dashboard')->assertDontSee('All clear today'); // only once per login

        // "Remember me" login (no session, only the recaller cookie) shows it again.
        $this->post('/logout');
        $this->post('/login', ['email' => 'a@example.com', 'password' => 'secret123', 'remember' => 'on']);
        $user->refresh();
        $recaller = $user->id.'|'.$user->getRememberToken().'|'.$user->password;
        $this->flushSession();
        auth()->forgetGuards();
        $this->withCookie(auth()->guard()->getRecallerName(), $recaller)->get('/dashboard')->assertOk()->assertSee('All clear today');
    }

    public function test_profile_name_photo_and_password(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['name' => 'Old Name', 'password' => Hash::make('oldpass123')]);
        $this->actingAs($user);

        $this->get('/profile')->assertOk()->assertSee('Change Password');
        $this->put('/profile', ['name' => 'Ana Reyes', 'email' => 'ana@example.com', 'avatar' => UploadedFile::fake()->image('me.png', 200, 200)])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $user->refresh();
        $this->assertSame(['Ana Reyes', 'ana@example.com'], [$user->name, $user->email]);
        Storage::disk('local')->assertExists($user->avatar_path);
        $this->get($user->avatarUrl())->assertOk();
        $this->get('/dashboard')->assertSee($user->avatarUrl(), false);

        $this->put('/profile', ['name' => 'Ana Reyes', 'email' => 'ana@example.com', 'avatar' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrorsIn('profile', 'avatar');

        $old = $user->avatar_path;
        $this->put('/profile', ['name' => 'Ana Reyes', 'email' => 'ana@example.com', 'remove_avatar' => 1])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($old);
        $this->assertNull($user->fresh()->avatar_path);

        $this->put('/profile/password', ['current_password' => 'wrong', 'password' => 'newpass123', 'password_confirmation' => 'newpass123'])
            ->assertSessionHasErrorsIn('password', 'current_password');
        $this->put('/profile/password', ['current_password' => 'oldpass123', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrorsIn('password', 'password');
        $this->put('/profile/password', ['current_password' => 'oldpass123', 'password' => 'newpass123', 'password_confirmation' => 'newpass123'])
            ->assertSessionHas('success');
        $this->assertTrue(Hash::check('newpass123', $user->fresh()->password));
    }
}
