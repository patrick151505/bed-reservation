<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductAndClientTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/products')->assertRedirect('/login');
        $this->get('/clients')->assertRedirect('/login');
    }

    public function test_admin_pages_render(): void
    {
        $product = $this->makeProduct();
        $client = Client::create(['name' => 'Grand Bay Hotel', 'is_active' => true]);

        $this->actingAs($this->admin);
        foreach (['/dashboard', '/products', '/products/create', "/products/{$product->id}", "/products/{$product->id}/edit",
                  '/clients', '/clients/create', "/clients/{$client->id}", "/clients/{$client->id}/edit"] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_create_product_with_initial_stock_logs_history(): void
    {
        $this->actingAs($this->admin)->post('/products', [
            'sku' => 'bed-sgl', 'name' => 'Single Bed', 'base_price' => 150, 'buffer_days' => 1,
            'initial_quantity' => 300, 'is_active' => 1,
        ])->assertRedirect();

        $product = Product::firstWhere('sku', 'BED-SGL');
        $this->assertSame(300, $product->total_quantity);
        $this->assertSame(1, $product->stockAdjustments()->count());
    }

    public function test_stock_adjustment_rules(): void
    {
        $product = $this->makeProduct(100);
        $main = \App\Models\Warehouse::defaultId();
        $other = \App\Models\Warehouse::create(['code' => 'PSY', 'name' => 'Pasay'])->id;
        $this->actingAs($this->admin);
        $post = fn (array $data) => $this->post("/products/{$product->id}/stock", $data + ['warehouse_id' => $main]);

        $post(['type' => 'to_maintenance', 'quantity' => 10])->assertSessionHasNoErrors();
        $post(['type' => 'add', 'quantity' => 50])->assertSessionHasNoErrors();
        $product->refresh();
        $this->assertSame(150, $product->total_quantity);
        $this->assertSame(140, $product->rentableQuantity());

        // Cannot remove more than good beds in the warehouse, nor return more than in maintenance.
        $post(['type' => 'remove', 'quantity' => 141])->assertSessionHasErrors('quantity');
        $post(['type' => 'from_maintenance', 'quantity' => 11])->assertSessionHasErrors('quantity');
        $this->assertSame(150, $product->fresh()->total_quantity);

        // Move beds between warehouses: totals stay the same.
        $post(['type' => 'transfer', 'quantity' => 40, 'to_warehouse_id' => $other])->assertSessionHasNoErrors();
        $post(['type' => 'transfer', 'quantity' => 1, 'to_warehouse_id' => $main])->assertSessionHasErrors('to_warehouse_id');
        $stocks = $product->warehouseStocks()->pluck('quantity', 'warehouse_id');
        $this->assertSame([$main => 110, $other => 40], $stocks->all());
        $this->assertSame(150, $product->fresh()->total_quantity);

        // Only the 40 good beds in Pasay can be removed there.
        $this->post("/products/{$product->id}/stock", ['type' => 'remove', 'quantity' => 41, 'warehouse_id' => $other])->assertSessionHasErrors('quantity');
    }

    public function test_client_special_price_overrides_base_price(): void
    {
        $single = $this->makeProduct(10, 'SGL', 150);
        $double = $this->makeProduct(10, 'DBL', 250);
        $client = Client::create(['name' => 'Grand Bay Hotel', 'is_active' => true]);

        $this->actingAs($this->admin)->put("/clients/{$client->id}/prices", [
            'prices' => [$single->id => '120.50', $double->id => ''],
        ])->assertSessionHasNoErrors();

        $client->load('productPrices');
        $this->assertEquals(120.50, $client->priceFor($single));
        $this->assertEquals(250, $client->priceFor($double));

        // Clearing the field removes the special price.
        $this->put("/clients/{$client->id}/prices", ['prices' => [$single->id => '']]);
        $this->assertSame(0, $client->productPrices()->count());
    }

    public function test_client_with_multiple_addresses(): void
    {
        $this->actingAs($this->admin)->post('/clients', [
            'name' => 'Grand Bay Hotel',
            'is_active' => 1,
            'addresses' => [
                0 => ['label' => 'Main Hotel', 'address' => '12 Bay St, Makati'],
                1 => ['label' => 'Annex', 'address' => '45 Ocean Ave, Pasay', 'phone' => '0917'],
                2 => ['label' => '', 'address' => ''], // blank row is ignored
            ],
            'default_address' => 1,
        ])->assertSessionHasNoErrors();

        $client = Client::firstWhere('name', 'Grand Bay Hotel');
        $this->assertSame(2, $client->addresses()->count());
        $this->assertSame('Annex', $client->defaultAddress->label);

        // Edit: rename one, drop the other, add a new one. Default falls back to first row when the chosen one is removed.
        $main = $client->addresses()->firstWhere('label', 'Main Hotel');
        $this->put("/clients/{$client->id}", [
            'name' => 'Grand Bay Hotel',
            'addresses' => [
                0 => ['id' => $main->id, 'label' => 'Main Tower', 'address' => '12 Bay St, Makati'],
                'new1' => ['label' => 'Warehouse', 'address' => 'Lot 5, Taguig'],
            ],
            'default_address' => 'missing',
        ])->assertSessionHasNoErrors();

        $client->refresh();
        $this->assertEqualsCanonicalizing(['Main Tower', 'Warehouse'], $client->addresses->pluck('label')->all());
        $this->assertSame($main->id, $client->defaultAddress->id);
        $this->assertSame(1, $client->addresses()->where('is_default', true)->count());

        // Half-filled row is rejected with a clear message.
        $this->put("/clients/{$client->id}", ['name' => 'X', 'addresses' => [['label' => 'Only label']]])
            ->assertSessionHasErrors('addresses.0.address');

        $this->get('/clients?search=Taguig')->assertSee('Grand Bay Hotel');
        $this->get("/clients/{$client->id}")->assertSee('View on map')->assertSee('Warehouse');
    }

    private function makeProduct(int $stock = 0, string $sku = 'SGL', float $price = 150): Product
    {
        $product = Product::create(['sku' => $sku, 'name' => "Bed {$sku}", 'base_price' => $price, 'buffer_days' => 1, 'is_active' => true]);
        if ($stock) {
            $product->adjustStock('add', $stock);
        }

        return $product;
    }
}
