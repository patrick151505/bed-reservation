<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\PricingTier;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PricingTierTest extends TestCase
{
    use RefreshDatabase;

    public function test_tier_rules(): void
    {
        $fixed = new PricingTier(['adjustment_type' => 'fixed', 'direction' => 'discount', 'value' => 10]);
        $percent = new PricingTier(['adjustment_type' => 'percent', 'direction' => 'discount', 'value' => 10]);
        $markup = new PricingTier(['adjustment_type' => 'percent', 'direction' => 'markup', 'value' => 5]);
        $tooMuch = new PricingTier(['adjustment_type' => 'fixed', 'direction' => 'discount', 'value' => 500]);

        $this->assertSame(140.0, $fixed->apply(150));
        $this->assertSame(135.0, $percent->apply(150));
        $this->assertSame(157.5, $markup->apply(150));
        $this->assertSame(0.0, $tooMuch->apply(150)); // never negative
    }

    public function test_price_order_special_then_tier_then_base(): void
    {
        $admin = User::factory()->create();
        $single = Product::create(['sku' => 'SGL', 'name' => 'Single', 'base_price' => 150, 'buffer_days' => 0, 'is_active' => true]);
        $double = Product::create(['sku' => 'DBL', 'name' => 'Double', 'base_price' => 250, 'buffer_days' => 0, 'is_active' => true]);

        $this->actingAs($admin)->post('/pricing-tiers', [
            'name' => 'Silver', 'adjustment_type' => 'fixed', 'direction' => 'discount', 'value' => 10, 'color' => 'gray', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $silver = PricingTier::firstWhere('name', 'Silver');

        $this->post('/clients', ['name' => 'Grand Bay', 'is_active' => 1, 'pricing_tier_id' => $silver->id])->assertSessionHasNoErrors();
        $client = Client::firstWhere('name', 'Grand Bay');
        $this->put("/clients/{$client->id}/prices", ['prices' => [$double->id => '200']]);

        $client = $client->fresh(['pricingTier', 'productPrices']);
        $this->assertSame(['price' => 140.0, 'source' => 'tier', 'tier_price' => 140.0], $client->priceBreakdown($single));
        $this->assertSame(['price' => 200.0, 'source' => 'special', 'tier_price' => 240.0], $client->priceBreakdown($double));

        // Inactive tier → base price.
        $silver->update(['is_active' => false]);
        $this->assertSame(150.0, $client->fresh(['pricingTier', 'productPrices'])->priceFor($single));

        // Deleting the tier untags the client.
        $this->delete("/pricing-tiers/{$silver->id}")->assertRedirect('/pricing-tiers');
        $this->assertNull($client->fresh()->pricing_tier_id);
    }

    public function test_validation_and_pages(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post('/pricing-tiers', ['name' => 'Bad', 'adjustment_type' => 'percent', 'direction' => 'discount', 'value' => 120, 'color' => 'gray'])
            ->assertSessionHasErrors('value');

        $tier = PricingTier::create(['name' => 'Gold', 'adjustment_type' => 'percent', 'direction' => 'discount', 'value' => 10, 'color' => 'amber']);
        $client = Client::create(['name' => 'Hotel A', 'is_active' => true, 'pricing_tier_id' => $tier->id]);

        $this->get('/pricing-tiers')->assertOk()->assertSee('Gold')->assertSee('10% off');
        $this->get('/pricing-tiers/create')->assertOk();
        $this->get("/pricing-tiers/{$tier->id}")->assertOk()->assertSee('Hotel A');
        $this->get("/pricing-tiers/{$tier->id}/edit")->assertOk();
        $this->get("/clients?tier={$tier->id}")->assertOk()->assertSee('Hotel A');
        $this->get("/clients/{$client->id}")->assertOk()->assertSee('Gold');
    }

    public function test_custom_tag_colour(): void
    {
        $this->actingAs(User::factory()->create());
        $base = ['adjustment_type' => 'percent', 'direction' => 'discount', 'value' => 5, 'is_active' => 1];

        $this->post('/pricing-tiers', $base + ['name' => 'VIP', 'color' => 'custom', 'custom_color' => '#E11D48'])->assertSessionHasNoErrors();
        $vip = PricingTier::where('name', 'VIP')->firstOrFail();
        $this->assertSame('#e11d48', $vip->color);
        $this->assertSame('#e11d48', $vip->colorHex());

        $this->post('/pricing-tiers', $base + ['name' => 'Bad', 'color' => 'custom', 'custom_color' => 'red'])->assertSessionHasErrors('custom_color');
        $this->post('/pricing-tiers', $base + ['name' => 'Preset', 'color' => 'green'])->assertSessionHasNoErrors();
        $this->assertSame('#10b981', PricingTier::where('name', 'Preset')->first()->colorHex());

        $this->get('/pricing-tiers')->assertOk()->assertSee('color-mix(in srgb, #e11d48 16%', false);
        $this->get("/pricing-tiers/{$vip->id}/edit")->assertOk()->assertSee('value="#e11d48"', false);
    }
}
