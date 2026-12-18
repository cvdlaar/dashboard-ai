<?php

namespace App\Services;

use App\Models\ActionItem;
use App\Models\ActionItemCheck;
use App\Models\Page;
use App\Models\PageMetricAds;
use App\Models\PageMetricCwv;
use App\Models\PageMetricGa4;
use App\Models\PageMetricGeo;
use App\Models\PageMetricGsc;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Meet de KPI's van een actiepunt over een venster van 28 dagen vóór een peildatum.
 * Gebruikt voor de nulmeting (peildatum = livegang) en de checks na 30 en 90 dagen.
 */
class ActionMetrics
{
    public const WINDOW_DAYS = 28;

    /**
     * label, richting (higher = hoger is beter, lower = lager is beter, none = geen oordeel),
     * format en drempel waaronder een verschil als "geen duidelijk effect" telt.
     */
    public const KPIS = [
        'clicks'          => ['label' => 'Organische klikken (GSC)',  'better' => 'higher', 'format' => 'int',     'threshold' => ['pct' => 5]],
        'impressions'     => ['label' => 'Vertoningen (GSC)',         'better' => 'higher', 'format' => 'int',     'threshold' => ['pct' => 5]],
        'ctr'             => ['label' => 'CTR (GSC)',                 'better' => 'higher', 'format' => 'percent', 'threshold' => ['pct' => 5]],
        'position'        => ['label' => 'Gem. positie (GSC)',        'better' => 'lower',  'format' => 'decimal', 'threshold' => ['abs' => 0.5]],
        'sessions'        => ['label' => 'Sessies (GA4)',             'better' => 'higher', 'format' => 'int',     'threshold' => ['pct' => 5]],
        'conversions'     => ['label' => 'Conversies (GA4)',          'better' => 'higher', 'format' => 'decimal', 'threshold' => ['pct' => 5]],
        'revenue'         => ['label' => 'Omzet (GA4)',               'better' => 'higher', 'format' => 'money',   'threshold' => ['pct' => 5]],
        'ads_clicks'      => ['label' => 'Klikken (Ads)',             'better' => 'higher', 'format' => 'int',     'threshold' => ['pct' => 5]],
        'ads_cost'        => ['label' => 'Kosten (Ads)',              'better' => 'none',   'format' => 'money',   'threshold' => ['pct' => 5]],
        'ads_conversions' => ['label' => 'Conversies (Ads)',          'better' => 'higher', 'format' => 'decimal', 'threshold' => ['pct' => 5]],
        'roas'            => ['label' => 'ROAS (Ads)',                'better' => 'higher', 'format' => 'decimal', 'threshold' => ['pct' => 5]],
        'cwv'             => ['label' => 'CWV performance (mobiel)',  'better' => 'higher', 'format' => 'int',     'threshold' => ['abs' => 3]],
        'geo'             => ['label' => 'GEO-score',                 'better' => 'higher', 'format' => 'int',     'threshold' => ['abs' => 3]],
    ];

    /** Standaard-KPI per bron van het inzicht. */
    public const DEFAULT_KPI_BY_SOURCE = [
        'priorities' => 'clicks',
        'seo'        => 'clicks',
        'cwv'        => 'cwv',
        'geo'        => 'geo',
        'ads'        => 'roas',
        'manual'     => 'clicks',
    ];

    public function snapshot(ActionItem $item, Carbon $at): array
    {
        $to      = $at->copy()->startOfDay()->subDay();
        $from    = $to->copy()->subDays(self::WINDOW_DAYS - 1);
        $pageIds = $this->pageIds($item);

        $values = array_fill_keys(array_keys(self::KPIS), null);

        if ($pageIds->isNotEmpty()) {
            $values = array_merge($values, $this->gsc($pageIds, $to));
            $values = array_merge($values, $this->ga4($pageIds, $from, $to));
            $values = array_merge($values, $this->ads($pageIds, $from, $to));
            // CWV en GEO worden per pagina gescand: alleen zinvol (en snel) voor een beperkte set
            if ($pageIds->count() <= 200) {
                $values['cwv'] = $this->cwv($pageIds, $to);
                $values['geo'] = $this->geo($pageIds, $to);
            }
        }

        return [
            'from'   => $from->toDateString(),
            'to'     => $to->toDateString(),
            'pages'  => $pageIds->count(),
            'values' => $values,
        ];
    }

    /** Meet een check (peildatum = de checkdatum) en bepaalt een voorstel-oordeel. */
    public function measureCheck(ActionItemCheck $check): ActionItemCheck
    {
        $item = $check->actionItem;

        $check->metrics      = $this->snapshot($item, $check->due_date);
        $check->measured_at  = now();
        $check->auto_verdict = $this->autoVerdict($item, $check);
        $check->save();

        return $check;
    }

    /**
     * Voorstel-oordeel op de primaire KPI. Optimalisaties vergelijken met de nulmeting.
     * Nieuw assortiment heeft meestal geen nulmeting: de 90-dagencheck vergelijkt dan met de 30-dagencheck.
     */
    public function autoVerdict(ActionItem $item, ActionItemCheck $check): ?string
    {
        $kpi = $item->primary_kpi;
        if (!$kpi || !isset(self::KPIS[$kpi])) {
            return null;
        }

        $current   = $check->metrics['values'][$kpi] ?? null;
        $reference = $item->baseline['values'][$kpi] ?? null;

        if ($item->type === 'new_assortment' && empty($reference)) {
            $previous  = $item->checks->first(fn ($c) => $c->check_day < $check->check_day && $c->metrics);
            $reference = $previous?->metrics['values'][$kpi] ?? null;
        }

        return $this->compare($kpi, $reference, $current)['status'];
    }

    /**
     * @return array{delta: ?float, pct: ?float, status: ?string}
     */
    public function compare(string $kpi, $reference, $current): array
    {
        $def = self::KPIS[$kpi] ?? null;
        if (!$def || $reference === null || $current === null) {
            return ['delta' => null, 'pct' => null, 'status' => null];
        }

        $delta = (float) $current - (float) $reference;
        $pct   = (float) $reference != 0.0 ? $delta / abs((float) $reference) * 100 : null;

        if ($def['better'] === 'none') {
            return ['delta' => $delta, 'pct' => $pct, 'status' => null];
        }

        $threshold = $def['threshold'];
        if (isset($threshold['abs'])) {
            $significant = abs($delta) >= $threshold['abs'];
        } else {
            // Vanaf nul is elke toename relevant
            $significant = $pct === null ? $delta != 0.0 : abs($pct) >= $threshold['pct'];
        }

        if (!$significant) {
            return ['delta' => $delta, 'pct' => $pct, 'status' => 'neutral'];
        }

        $better = $def['better'] === 'higher' ? $delta > 0 : $delta < 0;

        return ['delta' => $delta, 'pct' => $pct, 'status' => $better ? 'improved' : 'worse'];
    }

    public static function format(string $kpi, $value): string
    {
        if ($value === null) {
            return '–';
        }

        return match (self::KPIS[$kpi]['format'] ?? 'decimal') {
            'int'     => number_format((float) $value, 0, ',', '.'),
            'percent' => number_format((float) $value * 100, 2, ',', '.') . '%',
            'money'   => '€ ' . number_format((float) $value, 0, ',', '.'),
            default   => number_format((float) $value, 1, ',', '.'),
        };
    }

    private function pageIds(ActionItem $item): Collection
    {
        if ($item->page_id) {
            return collect([$item->page_id]);
        }

        if ($item->product_group_id) {
            return Page::where('product_group_id', $item->product_group_id)->pluck('id');
        }

        return Page::where('site_id', $item->site_id)->pluck('id');
    }

    /**
     * GSC wordt per periode van 28 dagen opgeslagen met de einddatum als datum (pagina × zoekterm).
     * Per pagina nemen we de laatste periode die eindigt op of vóór de peildatum.
     */
    private function gsc(Collection $pageIds, Carbon $to): array
    {
        $latest = PageMetricGsc::query()
            ->whereIn('page_id', $pageIds)
            ->whereDate('date', '>=', $to->copy()->subDays(10)->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->selectRaw('page_id, MAX(date) as max_date')
            ->groupBy('page_id')
            ->pluck('max_date', 'page_id');

        $clicks = $impressions = 0;
        $weightedPosition = 0.0;

        foreach ($latest as $pageId => $date) {
            $rows = PageMetricGsc::where('page_id', $pageId)->whereDate('date', Carbon::parse($date)->toDateString())->get();

            // Als er een totaalregel (zonder zoekterm) is, gebruik die; anders tellen we de zoektermen op
            $totals = $rows->whereNull('query');
            $rows   = $totals->isNotEmpty() ? $totals : $rows;

            foreach ($rows as $row) {
                $clicks           += $row->clicks;
                $impressions      += $row->impressions;
                $weightedPosition += (float) $row->position * $row->impressions;
            }
        }

        if ($latest->isEmpty()) {
            return ['clicks' => null, 'impressions' => null, 'ctr' => null, 'position' => null];
        }

        return [
            'clicks'      => $clicks,
            'impressions' => $impressions,
            'ctr'         => $impressions > 0 ? round($clicks / $impressions, 6) : null,
            'position'    => $impressions > 0 ? round($weightedPosition / $impressions, 2) : null,
        ];
    }

    private function ga4(Collection $pageIds, Carbon $from, Carbon $to): array
    {
        $row = PageMetricGa4::query()
            ->whereIn('page_id', $pageIds)
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->selectRaw('COUNT(*) as n, SUM(sessions) as sessions, SUM(conversions) as conversions, SUM(revenue) as revenue')
            ->first();

        if (!$row || !$row->n) {
            return ['sessions' => null, 'conversions' => null, 'revenue' => null];
        }

        return [
            'sessions'    => (int) $row->sessions,
            'conversions' => round((float) $row->conversions, 2),
            'revenue'     => round((float) $row->revenue, 2),
        ];
    }

    private function ads(Collection $pageIds, Carbon $from, Carbon $to): array
    {
        $row = PageMetricAds::query()
            ->whereIn('page_id', $pageIds)
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->selectRaw('COUNT(*) as n, SUM(clicks) as clicks, SUM(cost) as cost, SUM(conversions) as conversions, SUM(conversion_value) as value')
            ->first();

        if (!$row || !$row->n) {
            return ['ads_clicks' => null, 'ads_cost' => null, 'ads_conversions' => null, 'roas' => null];
        }

        $cost = (float) $row->cost;

        return [
            'ads_clicks'      => (int) $row->clicks,
            'ads_cost'        => round($cost, 2),
            'ads_conversions' => round((float) $row->conversions, 2),
            'roas'            => $cost > 0 ? round((float) $row->value / $cost, 2) : null,
        ];
    }

    private function cwv(Collection $pageIds, Carbon $to): ?float
    {
        $scores = $pageIds->map(fn ($id) => PageMetricCwv::where('page_id', $id)
            ->where('strategy', 'mobile')
            ->whereNotNull('performance_score')
            ->where('created_at', '<=', $to->copy()->endOfDay())
            ->latest()
            ->value('performance_score'))
            ->filter(fn ($v) => $v !== null);

        return $scores->isEmpty() ? null : round($scores->avg(), 1);
    }

    private function geo(Collection $pageIds, Carbon $to): ?float
    {
        $scores = $pageIds->map(fn ($id) => PageMetricGeo::where('page_id', $id)
            ->where('scored_at', '<=', $to->copy()->endOfDay())
            ->orderByDesc('scored_at')
            ->value('geo_score'))
            ->filter(fn ($v) => $v !== null);

        return $scores->isEmpty() ? null : round($scores->avg(), 1);
    }
}
