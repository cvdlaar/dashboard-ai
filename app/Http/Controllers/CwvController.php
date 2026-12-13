<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class CwvController extends Controller
{
    public function index(Request $request)
    {
        $sites = \App\Models\Site::where('is_active', true)->get();
        $strategy = $request->get('strategy', 'mobile');

        $metrics = \App\Models\PageMetricCwv::with('page.site')
            ->where('strategy', $strategy)
            ->when($request->site, fn($q) => $q->whereHas('page', fn($q2) => $q2->where('site_id', $request->site)))
            ->when($request->filter === 'poor', fn($q) => $q->where(function($q2) {
                $q2->where('lcp_rating', 'poor')->orWhere('cls_rating', 'poor')->orWhere('inp_rating', 'poor');
            }))
            ->orderBy('performance_score')
            ->paginate(50)
            ->withQueryString();

        $avgScores = \App\Models\PageMetricCwv::where('strategy', $strategy)
            ->selectRaw('AVG(performance_score) as perf, AVG(lcp) as lcp, AVG(cls) as cls, AVG(inp) as inp')
            ->first();

        $revenueAtRisk = $this->revenueAtRisk($request, $strategy);

        return view('cwv.index', compact('sites', 'metrics', 'strategy', 'avgScores', 'revenueAtRisk'));
    }

    /**
     * Pagina's met de meeste omzet (GA4, laatste 90 dagen) waarvan de laatste CWV-meting slecht is.
     * Met ?risk=all ook de pagina's met een matige score.
     */
    private function revenueAtRisk(Request $request, string $strategy)
    {
        $latestIds = \App\Models\PageMetricCwv::where('strategy', $strategy)
            ->selectRaw('MAX(id)')
            ->groupBy('page_id');

        $revenue = \App\Models\PageMetricGa4::query()
            ->whereDate('date', '>=', now()->subDays(90)->toDateString())
            ->selectRaw('page_id, SUM(revenue) as revenue_90d, SUM(sessions) as sessions_90d, SUM(conversions) as conversions_90d')
            ->groupBy('page_id');

        $includeModerate = $request->risk === 'all';

        return \App\Models\PageMetricCwv::query()
            ->whereIn('page_metrics_cwv.id', $latestIds)
            ->joinSub($revenue, 'r', 'r.page_id', '=', 'page_metrics_cwv.page_id')
            ->where('r.revenue_90d', '>', 0)
            ->when($request->site, fn ($q) => $q->whereHas('page', fn ($q2) => $q2->where('site_id', $request->site)))
            ->where(function ($q) use ($includeModerate) {
                if ($includeModerate) {
                    $q->where('performance_score', '<', 90)
                      ->orWhereIn('lcp_rating', ['poor', 'needs-improvement'])
                      ->orWhereIn('cls_rating', ['poor', 'needs-improvement'])
                      ->orWhereIn('inp_rating', ['poor', 'needs-improvement']);
                } else {
                    $q->where('performance_score', '<', 50)
                      ->orWhere('lcp_rating', 'poor')
                      ->orWhere('cls_rating', 'poor')
                      ->orWhere('inp_rating', 'poor');
                }
            })
            ->with(['page.site', 'page.channableData'])
            ->orderByDesc('r.revenue_90d')
            ->limit(20)
            ->get(['page_metrics_cwv.*', 'r.revenue_90d', 'r.sessions_90d', 'r.conversions_90d']);
    }
}
