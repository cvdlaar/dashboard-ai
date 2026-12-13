<?php

namespace Tests\Feature;

use App\Models\ActionItem;
use App\Models\ActionItemCheck;
use App\Models\Page;
use App\Models\PageMetricGa4;
use App\Models\PageMetricGsc;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ActionItemTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $specialist;
    private Site $site;
    private Page $page;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        Role::create(['name' => 'admin']);
        Role::create(['name' => 'specialist']);

        $this->admin      = User::factory()->create()->assignRole('admin');
        $this->specialist = User::factory()->create()->assignRole('specialist');

        $this->site = Site::create(['name' => 'LC', 'domain' => 'example.test', 'is_active' => true]);
        $this->page = Page::create([
            'site_id' => $this->site->id, 'url' => 'https://example.test/a', 'path' => '/a',
            'type' => 'category', 'title' => 'Palletwagens',
        ]);
    }

    private function gsc(string $date, int $clicks, int $impressions, float $position): void
    {
        foreach (['q1' => 0.6, 'q2' => 0.4] as $query => $share) {
            PageMetricGsc::create([
                'page_id' => $this->page->id, 'date' => $date, 'query' => $query,
                'clicks' => (int) round($clicks * $share), 'impressions' => (int) round($impressions * $share),
                'ctr' => 0, 'position' => $position,
            ]);
        }
    }

    public function test_full_cycle_optimization_with_30_and_90_day_checks(): void
    {
        Carbon::setTestNow('2026-09-01 09:00');

        // Nulmeting: GSC-periode die eindigt op 31-08 en GA4-sessies in augustus
        $this->gsc('2026-08-31', 100, 4000, 8.0);
        PageMetricGa4::create(['page_id' => $this->page->id, 'date' => '2026-08-20', 'sessions' => 200, 'conversions' => 2, 'revenue' => 500]);

        $this->actingAs($this->admin)->post(route('actions.store'), [
            'site_id' => $this->site->id, 'page_id' => $this->page->id, 'type' => 'optimization',
            'title' => 'Meta title herschrijven', 'source' => 'seo', 'primary_kpi' => 'clicks',
            'status' => 'done', 'implemented_at' => '2026-09-01', 'owner_id' => $this->specialist->id,
        ])->assertRedirect();

        $item = ActionItem::firstOrFail();
        $this->assertSame(100, $item->baseline['values']['clicks']);
        $this->assertSame(200, $item->baseline['values']['sessions']);
        $this->assertEqualsWithDelta(8.0, $item->baseline['values']['position'], 0.01);
        $this->assertSame(['2026-10-01', '2026-11-30'], $item->checks->map(fn ($c) => $c->due_date->toDateString())->all());

        // Nog niets te doen
        $this->artisan('actions:measure')->expectsOutputToContain('0 check(s) gemeten')->assertSuccessful();

        // Na 30 dagen: klikken gestegen
        Carbon::setTestNow('2026-10-01 08:00');
        $this->gsc('2026-09-30', 150, 5000, 6.0);
        $this->artisan('actions:measure')->expectsOutputToContain('1 check(s) gemeten')->assertSuccessful();

        $check30 = ActionItemCheck::where('check_day', 30)->first();
        $this->assertSame(150, $check30->metrics['values']['clicks']);
        $this->assertSame('improved', $check30->auto_verdict);

        // De eigenaar ziet de check en legt hem vast
        $this->actingAs($this->specialist)->get(route('actions.index'))
            ->assertOk()->assertSee('Check na 30 dagen')->assertSee('Meta title herschrijven');

        $this->actingAs($this->specialist)->get(route('actions.show', $item))->assertOk()->assertSee('+50%');

        $this->actingAs($this->specialist)->post(route('actions.checks.review', $check30), ['verdict' => 'improved'])
            ->assertSessionHasErrors('notes');

        $this->actingAs($this->specialist)->post(route('actions.checks.review', $check30), [
            'verdict' => 'improved', 'notes' => 'CTR omhoog na nieuwe title.',
        ])->assertRedirect();
        $this->assertNotNull($check30->fresh()->reviewed_at);

        // Na 90 dagen: gedaald
        Carbon::setTestNow('2026-11-30 08:00');
        $this->gsc('2026-11-29', 80, 3800, 9.0);
        $this->artisan('actions:measure')->assertSuccessful();
        $this->assertSame('worse', ActionItemCheck::where('check_day', 90)->first()->auto_verdict);
    }

    public function test_new_assortment_compares_90_day_check_with_30_day_check(): void
    {
        Carbon::setTestNow('2026-09-01 09:00');

        $this->actingAs($this->admin)->post(route('actions.store'), [
            'site_id' => $this->site->id, 'page_id' => $this->page->id, 'type' => 'new_assortment',
            'title' => 'Nieuwe lijn RVS palletwagens', 'source' => 'manual', 'primary_kpi' => 'sessions',
            'status' => 'done', 'implemented_at' => '2026-09-01',
        ])->assertRedirect();

        $item = ActionItem::firstOrFail();
        $this->assertNull($item->baseline['values']['sessions']);

        Carbon::setTestNow('2026-10-01 08:00');
        PageMetricGa4::create(['page_id' => $this->page->id, 'date' => '2026-09-20', 'sessions' => 50, 'conversions' => 1, 'revenue' => 300]);
        $this->artisan('actions:measure')->assertSuccessful();
        $this->assertSame(50, ActionItemCheck::where('check_day', 30)->first()->metrics['values']['sessions']);

        Carbon::setTestNow('2026-11-30 08:00');
        PageMetricGa4::create(['page_id' => $this->page->id, 'date' => '2026-11-20', 'sessions' => 120, 'conversions' => 3, 'revenue' => 900]);
        $this->artisan('actions:measure')->assertSuccessful();
        $this->assertSame('improved', ActionItemCheck::where('check_day', 90)->first()->auto_verdict);

        $this->actingAs($this->admin)->get(route('actions.show', $item))->assertOk()->assertSee('Voortgang nieuw assortiment');
    }

    public function test_open_action_can_be_set_live_later(): void
    {
        Carbon::setTestNow('2026-09-01 09:00');

        $this->actingAs($this->admin)->get(route('actions.create', ['page' => $this->page->id, 'source' => 'priorities']))
            ->assertOk()->assertSee('Palletwagens');

        $this->actingAs($this->admin)->post(route('actions.store'), [
            'site_id' => $this->site->id, 'page_id' => $this->page->id, 'type' => 'optimization',
            'title' => 'FAQ toevoegen', 'source' => 'geo', 'primary_kpi' => 'geo', 'status' => 'open',
        ])->assertRedirect();

        $item = ActionItem::firstOrFail();
        $this->assertCount(0, $item->checks);

        $this->actingAs($this->admin)->get(route('actions.show', $item))->assertOk()->assertSee('Live zetten');
        $this->actingAs($this->admin)->get(route('pages.show', $this->page))->assertOk()->assertSee('FAQ toevoegen');
        $this->actingAs($this->admin)->get(route('priorities.index'))->assertOk()->assertSee('+ Actie');

        $this->actingAs($this->admin)->post(route('actions.implement', $item), ['implemented_at' => '2026-08-25'])->assertRedirect();
        $item->refresh();
        $this->assertSame('done', $item->status);
        $this->assertSame('2026-09-24', $item->checks->firstWhere('check_day', 30)->due_date->toDateString());
    }

    public function test_specialist_cannot_see_others_actions(): void
    {
        $item = ActionItem::create([
            'site_id' => $this->site->id, 'type' => 'optimization', 'title' => 'Geheim',
            'source' => 'manual', 'primary_kpi' => 'clicks', 'status' => 'open', 'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->specialist)->get(route('actions.show', $item))->assertForbidden();
        $this->actingAs($this->specialist)->get(route('actions.index', ['tab' => 'open']))->assertOk()->assertDontSee('Geheim');
    }
}
