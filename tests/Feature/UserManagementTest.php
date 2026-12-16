<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('admin', 'Boss');
    }

    public function test_admin_can_list_search_and_filter_users(): void
    {
        $this->user('staff', 'Maria Santos');
        $this->user('warehouse', 'Juan Cruz', active: false);

        $this->actingAs($this->admin)->get('/users')->assertOk()
            ->assertSee('Maria Santos')->assertSee('Juan Cruz')->assertSee('(you)', false);

        $this->assertSame(['Maria Santos'], $this->get('/users?search=maria')->viewData('users')->pluck('name')->all());
        $this->assertSame(['Juan Cruz'], $this->get('/users?role=warehouse')->viewData('users')->pluck('name')->all());
        $this->assertSame(['Juan Cruz'], $this->get('/users?status=inactive')->viewData('users')->pluck('name')->all());
        $this->get('/users?role=<script>&status=x')->assertOk();
    }

    public function test_admin_creates_a_user_who_can_log_in(): void
    {
        $this->actingAs($this->admin)->get('/users/create')->assertOk()->assertSee('Generate password');

        $this->post('/users', [
            'name' => 'Maria Santos', 'email' => '  Maria@Example.COM ', 'role' => 'staff', 'is_active' => 1,
            'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertRedirect('/users')->assertSessionHas('success');

        $maria = User::where('email', 'maria@example.com')->firstOrFail();
        $this->assertSame('staff', $maria->role);
        $this->assertTrue($maria->is_active);
        $this->assertTrue(Hash::check('secret123', $maria->password));

        // Validation: duplicate email, weak password, mismatch, unknown role.
        $this->post('/users', ['name' => 'X', 'email' => 'maria@example.com', 'role' => 'staff', 'password' => 'secret123', 'password_confirmation' => 'secret123'])
            ->assertSessionHasErrors('email');
        $this->post('/users', ['name' => 'X', 'email' => 'x@example.com', 'role' => 'staff', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');
        $this->post('/users', ['name' => 'X', 'email' => 'x@example.com', 'role' => 'staff', 'password' => 'secret123', 'password_confirmation' => 'other123'])
            ->assertSessionHasErrors('password');
        $this->post('/users', ['name' => 'X', 'email' => 'x@example.com', 'role' => 'owner', 'password' => 'secret123', 'password_confirmation' => 'secret123'])
            ->assertSessionHasErrors('role');

        auth()->logout();
        $this->post('/login', ['email' => 'maria@example.com', 'password' => 'secret123'])->assertRedirect();
        $this->assertAuthenticatedAs($maria);
    }

    public function test_password_reset_and_deactivation_sign_the_user_out_everywhere(): void
    {
        $maria = $this->user('staff', 'Maria');
        $maria->forceFill(['remember_token' => 'old-token'])->save();
        DB::table('sessions')->insert(['id' => 'maria-session', 'user_id' => $maria->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($this->admin)->put("/users/{$maria->id}", $this->form($maria, [
            'password' => 'newpass99', 'password_confirmation' => 'newpass99',
        ]))->assertSessionHas('success');

        $maria->refresh();
        $this->assertTrue(Hash::check('newpass99', $maria->password));
        $this->assertNotSame('old-token', $maria->remember_token);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $maria->id)->count());

        $this->put("/users/{$maria->id}", $this->form($maria, ['is_active' => 0]))->assertSessionHas('success');
        $this->assertFalse($maria->fresh()->is_active);

        auth()->logout();
        $this->post('/login', ['email' => $maria->email, 'password' => 'newpass99']);
        $this->assertGuest();
    }

    public function test_you_cannot_lock_yourself_out_or_remove_the_last_admin(): void
    {
        $this->actingAs($this->admin);

        $this->put("/users/{$this->admin->id}", $this->form($this->admin, ['role' => 'staff']))->assertSessionHas('error');
        $this->put("/users/{$this->admin->id}", $this->form($this->admin, ['is_active' => 0]))->assertSessionHas('error');
        $this->assertSame('admin', $this->admin->fresh()->role);
        $this->assertTrue($this->admin->fresh()->is_active);

        // Another admin can be demoted while one admin remains…
        $second = $this->user('admin', 'Second Admin');
        $this->put("/users/{$second->id}", $this->form($second, ['role' => 'staff']))->assertSessionHas('success');
        $this->assertSame('staff', $second->fresh()->role);

        // …but if the current admin were somehow the other one, the last one can't go.
        $this->admin->forceFill(['is_active' => false])->save();
        $last = $this->user('admin', 'Last Admin');
        $this->actingAs($last);
        $this->put("/users/{$last->id}", $this->form($last, ['role' => 'staff']))->assertSessionHas('error');
    }

    public function test_staff_does_office_work_but_not_users_or_settings(): void
    {
        $staff = $this->user('staff', 'Staff');
        $this->actingAs($staff);

        foreach (['/dashboard', '/quotations', '/quotations/create', '/clients', '/products', '/payments', '/reports/sales', '/availability', '/locations'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/users')->assertForbidden();
        $this->get('/settings')->assertForbidden();
        $this->post('/users', [])->assertForbidden();
        $this->put("/users/{$this->admin->id}", ['role' => 'staff'])->assertForbidden();
        $this->assertSame('admin', $this->admin->fresh()->role);

        $html = $this->get('/dashboard')->getContent();
        $this->assertStringNotContainsString(route('users.index'), $html);
        $this->assertStringNotContainsString(route('settings.edit'), $html);
        $this->assertStringContainsString(route('reports.index'), $html);
    }

    public function test_warehouse_views_bookings_and_records_dispatches_only(): void
    {
        $bed = Product::create(['sku' => 'SGL', 'name' => 'Single Bed', 'base_price' => 100, 'is_active' => true]);
        $bed->adjustStock('add', 50, null, null, Warehouse::defaultId());
        $client = Client::create(['name' => 'Grand Bay', 'is_active' => true]);
        $q = (new Quotation)->forceFill([
            'quote_no' => 'QT-W-1', 'status' => 'accepted', 'client_id' => $client->id, 'start_date' => today(), 'end_date' => today()->addDays(2),
            'days' => 3, 'items_total' => 900, 'total' => 900, 'due_date' => today()->addDays(30), 'accepted_at' => now(),
        ]);
        $q->save();
        $q->items()->create(['product_id' => $bed->id, 'product_name' => 'Single Bed', 'quantity' => 5, 'unit_price' => 60, 'price_source' => 'base', 'line_total' => 900]);

        $warehouse = $this->user('warehouse', 'Juan');
        $this->actingAs($warehouse);

        foreach (['/dashboard', '/availability', '/locations', '/quotations', "/quotations/{$q->id}", '/notifications', '/profile', '/whats-new'] as $url) {
            $this->get($url)->assertOk();
        }
        foreach (['/quotations/create', "/quotations/{$q->id}/edit", '/clients', '/products', '/payments', '/reports', '/users', '/settings', '/warehouses'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post("/quotations/{$q->id}/status", ['action' => 'cancel'])->assertForbidden();
        $this->delete("/quotations/{$q->id}")->assertForbidden();
        $this->assertSame('accepted', $q->fresh()->status);

        // The booking page shows tracking but no money actions or workflow buttons.
        $page = $this->get("/quotations/{$q->id}")->assertSee('Record Dispatch')->getContent();
        $this->assertStringNotContainsString('Record Payment', $page);
        $this->assertStringNotContainsString('Cancel Booking', $page);
        $this->assertStringNotContainsString(route('quotations.edit', $q), $page);

        // Dashboard hides revenue and receivables.
        $this->get('/dashboard')->assertDontSee('Revenue this month')->assertDontSee('Receivables')->assertSee('Beds out now');

        // Recording a dispatch works.
        $this->post("/quotations/{$q->id}/movements", [
            'type' => 'delivery', 'warehouse_id' => Warehouse::defaultId(), 'items' => [$bed->id => ['quantity' => 5]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, $q->movements()->count());
    }

    private function user(string $role, string $name, bool $active = true): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->forceFill(['role' => $role, 'is_active' => $active])->save();

        return $user->fresh();
    }

    private function form(User $user, array $overrides = []): array
    {
        return $overrides + ['name' => $user->name, 'email' => $user->email, 'role' => $user->role, 'is_active' => $user->is_active ? 1 : 0];
    }
}
