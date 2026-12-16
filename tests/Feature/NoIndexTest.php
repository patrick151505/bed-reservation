<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NoIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_tell_search_engines_not_to_index(): void
    {
        $this->get('/login')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet')
            ->assertSee('<meta name="robots" content="noindex, nofollow, noarchive">', false);

        $this->actingAs(User::factory()->create())->get('/dashboard')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet')
            ->assertSee('content="noindex, nofollow, noarchive"', false);

        $this->assertStringContainsString("Disallow: /\n", file_get_contents(public_path('robots.txt')));
    }
}
