<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageMetricCwv;
use App\Models\PageMetricGa4;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CwvRevenueAtRiskTest extends TestCase
{
    use RefreshDatabase;

    public function test_shows_high_revenue_pages_with_poor_cwv_sorted_by_revenue(): void
    {
        $this->withoutVite();
        Role::create(['name' => 'admin']);
        $user = User::factory()->create()->assignRole('admin');
        $site = Site::create(['name' => 'LC', 'domain' => 'example.test', 'is_active' => true]);

        $make = function (string $title, float $revenue, int $score, string $lcpRating) use ($site) {
            $page = Page::create(['site_id' => $site->id, 'url' => "https://example.test/{$title}", 'path' => "/{$title}", 'type' => 'product', 'title' => $title]);
            PageMetricGa4::create(['page_id' => $page->id, 'date' => now()->subDays(10), 'sessions' => 100, 'conversions' => 2, 'revenue' => $revenue]);
            // Oude goede meting, daarna de actuele
            PageMetricCwv::create(['page_id' => $page->id, 'strategy' => 'mobile', 'performance_score' => 95, 'lcp' => 1.2, 'lcp_rating' => 'good']);
            PageMetricCwv::create(['page_id' => $page->id, 'strategy' => 'mobile', 'performance_score' => $score, 'lcp' => 5.1, 'lcp_rating' => $lcpRating]);
        };

        $make('palletwagen', 1500, 35, 'poor');
        $make('spanband', 4600, 42, 'poor');
        $make('dozen', 900, 70, 'needs-improvement');   // matig
        $make('cmr', 3000, 96, 'good');                  // goed

        $this->actingAs($user)->get(route('cwv.index'))
            ->assertOk()
            ->assertSeeInOrder(['Omzet in gevaar', 'spanband', 'palletwagen'])
            ->assertSee('€ 4.600')
            ->assertDontSee('/dozen')
            ->assertDontSee('/cmr');

        $this->actingAs($user)->get(route('cwv.index', ['risk' => 'all']))
            ->assertOk()
            ->assertSeeInOrder(['spanband', 'palletwagen', 'dozen']);
    }
}
