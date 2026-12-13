<?php

namespace App\Http\Controllers;

use App\Models\ActionItem;
use App\Models\ActionItemCheck;
use App\Models\Page;
use App\Models\ProductGroup;
use App\Models\Site;
use App\Models\User;
use App\Services\ActionMetrics;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class ActionItemController extends Controller
{
    public function __construct(private ActionMetrics $metrics)
    {
    }

    public function index(Request $request)
    {
        $user   = auth()->user();
        $sites  = Site::where('is_active', true)->get();
        $siteId = $request->site ?? session('current_site_id') ?? $sites->first()?->id;

        $base = ActionItem::visibleTo($user)
            ->with(['page', 'productGroup', 'owner', 'checks'])
            ->when($siteId, fn ($q) => $q->where('site_id', $siteId))
            ->when($request->type, fn ($q) => $q->where('type', $request->type));

        // Checks die aan de beurt zijn: meteen meten als dat nog niet gebeurd is
        $dueChecks = ActionItemCheck::due()
            ->whereHas('actionItem', fn ($q) => $q->whereIn('id', (clone $base)->select('id')))
            ->with(['actionItem.page', 'actionItem.productGroup', 'actionItem.owner', 'actionItem.checks'])
            ->orderBy('due_date')
            ->get();

        $dueChecks->whereNull('measured_at')->each(fn ($c) => $this->metrics->measureCheck($c));

        $open = (clone $base)->whereIn('status', ['open', 'in_progress'])
            ->orderByRaw('due_date IS NULL, due_date')->get();

        // Live, met nog minstens één openstaande check
        $monitoring = (clone $base)->where('status', 'done')
            ->whereHas('checks', fn ($q) => $q->whereNull('reviewed_at'))
            ->orderBy('implemented_at', 'desc')->get();

        $completed = (clone $base)
            ->where(fn ($q) => $q->where('status', 'cancelled')
                ->orWhere(fn ($q2) => $q2->where('status', 'done')
                    ->whereDoesntHave('checks', fn ($c) => $c->whereNull('reviewed_at'))))
            ->orderBy('updated_at', 'desc')->limit(100)->get();

        $tab = $request->tab ?? ($dueChecks->isNotEmpty() ? 'checks' : 'open');

        return view('actions.index', compact('sites', 'siteId', 'dueChecks', 'open', 'monitoring', 'completed', 'tab'));
    }

    public function create(Request $request)
    {
        $page   = $request->page ? Page::with('site')->find($request->page) : null;
        $siteId = $page?->site_id ?? session('current_site_id') ?? Site::where('is_active', true)->value('id');

        $item = new ActionItem([
            'site_id'          => $siteId,
            'page_id'          => $page?->id,
            'product_group_id' => $request->product_group ?? $page?->product_group_id,
            'type'             => in_array($request->type, array_keys(ActionItem::TYPES)) ? $request->type : 'optimization',
            'source'           => in_array($request->source, array_keys(ActionItem::SOURCES)) ? $request->source : 'manual',
            'owner_id'         => $page?->category_owner_id ?? auth()->id(),
            'status'           => 'open',
        ]);
        $item->primary_kpi = ActionMetrics::DEFAULT_KPI_BY_SOURCE[$item->source] ?? 'clicks';

        return view('actions.form', $this->formData($item));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $item = ActionItem::create($data + ['created_by' => auth()->id()]);

        if ($item->status === 'done') {
            $item->markImplemented(Carbon::parse($request->input('implemented_at', now())), $this->metrics);
        }

        return redirect()->route('actions.show', $item)->with('success', 'Actiepunt aangemaakt.');
    }

    public function show(ActionItem $action)
    {
        $this->authorizeView($action);

        $action->load(['site', 'page', 'productGroup', 'owner', 'creator', 'checks.reviewer']);

        foreach ($action->checks as $check) {
            if ($check->isDue() && !$check->measured_at) {
                $this->metrics->measureCheck($check);
            }
        }

        return view('actions.show', ['item' => $action, 'kpis' => ActionMetrics::KPIS, 'metrics' => $this->metrics]);
    }

    public function edit(ActionItem $action)
    {
        $this->authorizeEdit($action);

        return view('actions.form', $this->formData($action));
    }

    public function update(Request $request, ActionItem $action)
    {
        $this->authorizeEdit($action);

        $data       = $this->validated($request, $action);
        $wasDone    = $action->status === 'done';
        $newLiveAt  = $request->filled('implemented_at') ? Carbon::parse($request->implemented_at) : null;
        $liveMoved  = $newLiveAt && (!$action->implemented_at || !$action->implemented_at->isSameDay($newLiveAt));
        $scopeMoved = $action->page_id != ($data['page_id'] ?? null) || $action->product_group_id != ($data['product_group_id'] ?? null);

        $action->update($data);

        if ($action->status === 'done' && (!$wasDone || $liveMoved || $scopeMoved)) {
            $action->markImplemented($newLiveAt ?? $action->implemented_at ?? now(), $this->metrics);
        }

        return redirect()->route('actions.show', $action)->with('success', 'Actiepunt bijgewerkt.');
    }

    /** Zet het actiepunt live: nulmeting + checks na 30 en 90 dagen. */
    public function implement(Request $request, ActionItem $action)
    {
        $this->authorizeEdit($action);

        $request->validate(['implemented_at' => ['required', 'date', 'before_or_equal:today']]);

        $action->markImplemented(Carbon::parse($request->implemented_at), $this->metrics);

        return redirect()->route('actions.show', $action)
            ->with('success', 'Live gezet. De nulmeting is vastgelegd en de checks na 30 en 90 dagen staan gepland.');
    }

    public function measure(ActionItemCheck $check)
    {
        $this->authorizeEdit($check->actionItem);

        abort_unless($check->due_date->lte(now()->startOfDay()), 422, 'Deze check is nog niet aan de beurt.');

        $check->load('actionItem.checks');
        $this->metrics->measureCheck($check);

        return back()->with('success', "Check na {$check->check_day} dagen opnieuw gemeten.");
    }

    public function review(Request $request, ActionItemCheck $check)
    {
        $this->authorizeEdit($check->actionItem);

        $data = $request->validate([
            'verdict'    => ['required', Rule::in(array_keys(ActionItemCheck::VERDICTS))],
            'notes'      => ['required', 'string', 'max:5000'],
            'next_steps' => ['nullable', 'string', 'max:5000'],
        ], [
            'notes.required' => 'Schrijf kort de voortgang op: wat zie je na deze periode?',
        ]);

        $check->update($data + ['reviewed_by' => auth()->id(), 'reviewed_at' => now()]);

        return redirect()->route('actions.show', $check->action_item_id)
            ->with('success', "Check na {$check->check_day} dagen vastgelegd.");
    }

    public function destroy(ActionItem $action)
    {
        $this->authorizeEdit($action);
        $action->delete();

        return redirect()->route('actions.index')->with('success', 'Actiepunt verwijderd.');
    }

    private function validated(Request $request, ?ActionItem $item = null): array
    {
        $data = $request->validate([
            'site_id'          => ['required', 'exists:sites,id'],
            'page_id'          => ['nullable', 'exists:pages,id'],
            'product_group_id' => ['nullable', 'exists:product_groups,id'],
            'type'             => ['required', Rule::in(array_keys(ActionItem::TYPES))],
            'title'            => ['required', 'string', 'max:255'],
            'insight'          => ['nullable', 'string', 'max:5000'],
            'description'      => ['nullable', 'string', 'max:5000'],
            'source'           => ['required', Rule::in(array_keys(ActionItem::SOURCES))],
            'primary_kpi'      => ['required', Rule::in(array_keys(ActionMetrics::KPIS))],
            'status'           => ['required', Rule::in(array_keys(ActionItem::STATUSES))],
            'owner_id'         => ['nullable', 'exists:users,id'],
            'due_date'         => ['nullable', 'date'],
            'implemented_at'   => ['nullable', 'date', 'before_or_equal:today', 'required_if:status,done'],
        ], [
            'implemented_at.required_if' => 'Vul de live-datum in: vanaf die dag lopen de checks na 30 en 90 dagen.',
        ]);

        // implemented_at wordt via markImplemented gezet (met nulmeting)
        unset($data['implemented_at']);

        return $data;
    }

    private function formData(ActionItem $item): array
    {
        $siteId = $item->site_id;

        return [
            'item'          => $item,
            'sites'         => Site::where('is_active', true)->get(),
            'page'          => $item->page_id ? Page::find($item->page_id) : null,
            'productGroups' => ProductGroup::where('site_id', $siteId)->orderBy('name')->get(),
            'users'         => User::orderBy('name')->get(),
            'kpis'          => ActionMetrics::KPIS,
        ];
    }

    private function authorizeView(ActionItem $item): void
    {
        $user = auth()->user();
        abort_unless(ActionItem::visibleTo($user)->whereKey($item->id)->exists(), 403);
    }

    private function authorizeEdit(ActionItem $item): void
    {
        abort_unless($item->canBeEditedBy(auth()->user()), 403);
    }
}
