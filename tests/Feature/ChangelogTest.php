<?php

namespace Tests\Feature;

use App\Http\Controllers\ChangelogController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChangelogTest extends TestCase
{
    use RefreshDatabase;

    public function test_whats_new_lists_releases_and_the_version_shows_in_the_footer(): void
    {
        $this->actingAs(User::factory()->create());
        $latest = config('changelog.0');

        $this->get('/whats-new')->assertOk()
            ->assertSee("What's New")
            ->assertSee('v'.$latest['version'])
            ->assertSee($latest['title'])
            ->assertSeeInOrder(['All', 'New', 'Improved', 'Fixed']);

        $this->get('/dashboard')->assertOk()->assertSee('Version '.ChangelogController::version());
    }

    public function test_changelog_entries_are_well_formed_and_newest_first(): void
    {
        $releases = config('changelog');
        $this->assertNotEmpty($releases);

        $versions = array_column($releases, 'version');
        $sorted = $versions;
        usort($sorted, fn ($a, $b) => version_compare($b, $a));
        $this->assertSame($sorted, $versions, 'Releases must be listed newest first.');
        $this->assertSame(count($versions), count(array_unique($versions)));

        foreach ($releases as $release) {
            $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $release['version']);
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $release['date']);
            foreach ($release['changes'] as [$type, $text]) {
                $this->assertArrayHasKey($type, ChangelogController::TYPES);
                $this->assertNotSame('', trim($text));
            }
        }
    }

    public function test_whats_new_filters_by_type_searches_and_paginates(): void
    {
        $this->actingAs(User::factory()->create());

        $fixedOnly = $this->get('/whats-new?type=fixed')->assertOk()->viewData('releases');
        foreach ($fixedOnly as $release) {
            $this->assertSame(['fixed'], array_values(array_unique(array_column($release['changes'], 0))));
        }

        $found = $this->get('/whats-new?search=receivables+aging')->assertOk()->viewData('releases');
        $this->assertSame(['1.5.0'], collect($found->items())->pluck('version')->all());

        $this->get('/whats-new?search=zzzz-nothing')->assertOk()->assertSee('No updates match');
        $this->get('/whats-new?type=<script>')->assertOk(); // unknown type ignored

        config(['changelog' => collect(range(1, 12))->map(fn ($i) => ['version' => "1.{$i}.0", 'date' => '2026-12-01', 'title' => "R{$i}", 'changes' => [['new', "Change {$i}"]]])->reverse()->values()->all()]);
        $page2 = $this->get('/whats-new?page=2')->assertOk()->viewData('releases');
        $this->assertSame(12, $page2->total());
        $this->assertSame(['1.2.0', '1.1.0'], collect($page2->items())->pluck('version')->all());
    }

    public function test_guests_cannot_see_whats_new(): void
    {
        $this->get('/whats-new')->assertRedirect('/login');
    }
}
