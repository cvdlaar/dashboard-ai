@extends('layouts.app')
@section('title', 'Actiepunt')
@section('content')
@php
    use App\Services\ActionMetrics;
    $isNew     = $item->type === 'new_assortment';
    $canEdit   = $item->canBeEditedBy(auth()->user());
    $checks    = $item->checks->keyBy('check_day');
    $baseVals  = $item->baseline['values'] ?? [];
    // Alleen KPI's tonen waarvoor ergens een waarde is
    $shownKpis = collect($kpis)->filter(function ($def, $key) use ($baseVals, $checks, $item) {
        if ($key === $item->primary_kpi) return true;
        if (($baseVals[$key] ?? null) !== null) return true;
        return $checks->contains(fn ($c) => ($c->metrics['values'][$key] ?? null) !== null);
    });
    $verdictClass = fn ($v) => $v === 'improved' ? 'text-green-600' : ($v === 'worse' ? 'text-red-600' : 'text-gray-500');
    $input = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-brand-blue focus:border-transparent';
@endphp
<div class="space-y-6 max-w-5xl">

    <div>
        <a href="{{ route('actions.index') }}" class="text-sm text-brand-blue hover:underline flex items-center mb-3">
            <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            Terug naar taakbeheer
        </a>

        <div class="card">
            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <div class="flex flex-wrap gap-2 mb-2">@include('actions.partials.badges', ['item' => $item])</div>
                    <h2 class="font-semibold text-gray-900 text-lg">{{ $item->title }}</h2>
                    <p class="text-sm text-gray-500 mt-1">
                        @if($item->page)
                            <a href="{{ route('pages.show', $item->page) }}" class="text-brand-blue hover:underline">{{ $item->scope_label }}</a>
                        @else
                            {{ $item->scope_label }}
                        @endif
                        · {{ $item->site->name }} · {{ $item->source_label }}
                    </p>
                </div>
                @if($canEdit)
                <div class="flex items-center gap-3 flex-shrink-0">
                    <a href="{{ route('actions.edit', $item) }}" class="text-sm text-brand-blue hover:underline">Bewerken</a>
                    <form method="POST" action="{{ route('actions.destroy', $item) }}" onsubmit="return confirm('Actiepunt verwijderen?')">
                        @csrf @method('DELETE')
                        <button class="text-sm text-red-500 hover:underline">Verwijderen</button>
                    </form>
                </div>
                @endif
            </div>

            <dl class="grid grid-cols-4 gap-4 mt-5 pt-4 border-t border-gray-100 text-sm">
                <div><dt class="text-xs text-gray-500">Eigenaar</dt><dd class="text-gray-900">{{ $item->owner?->name ?? '–' }}</dd></div>
                <div><dt class="text-xs text-gray-500">Deadline</dt><dd class="text-gray-900">{{ $item->due_date?->format('d-m-Y') ?? '–' }}</dd></div>
                <div><dt class="text-xs text-gray-500">Live sinds</dt><dd class="text-gray-900">{{ $item->implemented_at?->format('d-m-Y') ?? 'nog niet live' }}</dd></div>
                <div><dt class="text-xs text-gray-500">Succes meten op</dt><dd class="text-gray-900">{{ $kpis[$item->primary_kpi]['label'] ?? '–' }}</dd></div>
            </dl>

            @if($item->insight || $item->description)
            <div class="grid grid-cols-2 gap-6 mt-4 text-sm">
                @if($item->insight)
                <div><p class="text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1">Inzicht</p><p class="text-gray-700 whitespace-pre-line">{{ $item->insight }}</p></div>
                @endif
                @if($item->description)
                <div><p class="text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1">Actie</p><p class="text-gray-700 whitespace-pre-line">{{ $item->description }}</p></div>
                @endif
            </div>
            @endif
        </div>
    </div>

    {{-- Nog niet live: live zetten --}}
    @if(!$item->implemented_at && $item->status !== 'cancelled')
        <div class="card bg-blue-50 border-blue-200">
            <h3 class="font-semibold text-gray-900 mb-1">Nog niet live</h3>
            <p class="text-sm text-gray-600 mb-4">
                Zet het actiepunt live zodra de wijziging online staat. Dan wordt de nulmeting vastgelegd (28 dagen vóór de live-datum)
                en staan de checks na 30 en 90 dagen automatisch in je takenlijst.
            </p>
            @if($canEdit)
            <form method="POST" action="{{ route('actions.implement', $item) }}" class="flex items-end gap-3">
                @csrf
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Live sinds</label>
                    <input type="date" name="implemented_at" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" class="{{ $input }}">
                </div>
                <button class="btn-primary text-sm py-2">Live zetten</button>
            </form>
            @error('implemented_at')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
            @endif
        </div>
    @endif

    {{-- Vergelijking --}}
    @if($item->implemented_at)
    <div class="card p-0 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-900">{{ $isNew ? 'Voortgang nieuw assortiment' : 'Effect van de optimalisatie' }}</h3>
            <p class="text-xs text-gray-500 mt-0.5">
                Elke kolom = 28 dagen vóór het meetmoment.
                @if($item->baseline) Nulmeting: {{ \Illuminate\Support\Carbon::parse($item->baseline['from'])->format('d-m') }} t/m {{ \Illuminate\Support\Carbon::parse($item->baseline['to'])->format('d-m-Y') }} · {{ $item->baseline['pages'] }} pagina('s). @endif
                @if($isNew) Bij nieuw assortiment is de nulmeting meestal leeg; de 90-dagencheck wordt dan vergeleken met de 30-dagencheck. @endif
            </p>
        </div>
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-100">
                <tr>
                    <th class="text-left px-6 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wider">KPI</th>
                    <th class="text-right px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wider">Nulmeting</th>
                    @foreach(\App\Models\ActionItem::CHECK_DAYS as $day)
                        <th class="text-right px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wider">Na {{ $day }} dagen</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach($shownKpis as $key => $def)
                <tr class="{{ $key === $item->primary_kpi ? 'bg-blue-50/50 font-medium' : '' }}">
                    <td class="px-6 py-2.5 text-gray-700">
                        {{ $def['label'] }}
                        @if($key === $item->primary_kpi)<span class="ml-1 text-xs text-brand-blue">primaire KPI</span>@endif
                    </td>
                    <td class="px-4 py-2.5 text-right text-gray-600">{{ ActionMetrics::format($key, $baseVals[$key] ?? null) }}</td>
                    @foreach(\App\Models\ActionItem::CHECK_DAYS as $day)
                        @php
                            $c   = $checks->get($day);
                            $val = $c?->metrics['values'][$key] ?? null;
                            $ref = $baseVals[$key] ?? null;
                            if ($isNew && empty($ref) && $day > 30) {
                                $ref = $checks->get(30)?->metrics['values'][$key] ?? null;
                            }
                            $cmp = $metrics->compare($key, $ref, $val);
                        @endphp
                        <td class="px-4 py-2.5 text-right whitespace-nowrap">
                            @if(!$c || !$c->metrics)
                                <span class="text-gray-300">{{ $c ? $c->due_date->format('d-m-Y') : '–' }}</span>
                            @else
                                <span class="text-gray-900">{{ ActionMetrics::format($key, $val) }}</span>
                                @if($cmp['pct'] !== null)
                                    <span class="ml-1 text-xs {{ $verdictClass($cmp['status']) }}">{{ $cmp['pct'] >= 0 ? '+' : '' }}{{ number_format($cmp['pct'], 0, ',', '.') }}%</span>
                                @elseif($cmp['delta'] !== null && $cmp['delta'] != 0)
                                    <span class="ml-1 text-xs {{ $verdictClass($cmp['status']) }}">{{ $cmp['delta'] > 0 ? '+' : '' }}{{ ActionMetrics::format($key, $cmp['delta']) }}</span>
                                @endif
                            @endif
                        </td>
                    @endforeach
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Checks --}}
    <div class="grid grid-cols-2 gap-4">
        @foreach(\App\Models\ActionItem::CHECK_DAYS as $day)
            @php $check = $checks->get($day); @endphp
            <div id="check-{{ $day }}" class="card {{ $check && $check->isDue() ? 'border-orange-300 ring-1 ring-orange-200' : '' }}">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-semibold text-gray-900">Check na {{ $day }} dagen</h3>
                    @if($check)<span class="text-xs text-gray-500">{{ $check->due_date->format('d-m-Y') }}</span>@endif
                </div>

                @if(!$check)
                    <p class="text-sm text-gray-400">Nog niet gepland.</p>
                @elseif($check->reviewed_at)
                    <p class="text-sm font-semibold {{ $verdictClass($check->verdict) }}">{{ $check->verdict_label }}</p>
                    <p class="text-sm text-gray-700 whitespace-pre-line mt-2">{{ $check->notes }}</p>
                    @if($check->next_steps)
                        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wider mt-3 mb-1">Vervolgstappen</p>
                        <p class="text-sm text-gray-700 whitespace-pre-line">{{ $check->next_steps }}</p>
                    @endif
                    <p class="text-xs text-gray-400 mt-3">Vastgelegd door {{ $check->reviewer?->name ?? '–' }} op {{ $check->reviewed_at->format('d-m-Y') }}</p>
                @elseif(!$check->isDue())
                    <p class="text-sm text-gray-500">Gepland over {{ (int) now()->startOfDay()->diffInDays($check->due_date) }} dagen. Op die dag wordt automatisch gemeten en verschijnt de check bij “Checks te doen”.</p>
                @else
                    @if($check->auto_verdict)
                        <p class="text-sm text-gray-600 mb-3">
                            Voorstel op basis van {{ lcfirst($kpis[$item->primary_kpi]['label'] ?? 'de primaire KPI') }}:
                            <span class="font-semibold {{ $verdictClass($check->auto_verdict) }}">{{ \App\Models\ActionItemCheck::VERDICTS[$check->auto_verdict] }}</span>
                        </p>
                    @endif
                    @if($canEdit)
                    <form method="POST" action="{{ route('actions.checks.review', $check) }}" class="space-y-3">
                        @csrf
                        <div class="flex flex-wrap gap-2">
                            @foreach(\App\Models\ActionItemCheck::VERDICTS as $key => $label)
                                <label class="flex items-center gap-1.5 text-sm px-3 py-1.5 border rounded-lg cursor-pointer has-[:checked]:border-brand-blue has-[:checked]:bg-blue-50">
                                    <input type="radio" name="verdict" value="{{ $key }}" @checked(old('verdict', $check->auto_verdict) === $key) class="text-brand-blue focus:ring-brand-blue">
                                    {{ $label }}
                                </label>
                            @endforeach
                        </div>
                        <textarea name="notes" rows="3" class="{{ $input }}" required
                                  placeholder="{{ $isNew ? 'Voortgang: hoe presteert het nieuwe assortiment? Vindbaarheid, verkeer, eerste orders…' : 'Wat zie je? Wat verklaart het effect?' }}">{{ old('notes') }}</textarea>
                        @error('notes')<p class="text-xs text-red-500">{{ $message }}</p>@enderror
                        <textarea name="next_steps" rows="2" class="{{ $input }}" placeholder="Vervolgstappen (optioneel)">{{ old('next_steps') }}</textarea>
                        <div class="flex items-center justify-between">
                            <button form="measure-{{ $day }}" class="text-xs text-brand-blue hover:underline">Opnieuw meten</button>
                            <button class="btn-primary text-sm py-2">Check vastleggen</button>
                        </div>
                    </form>
                    <form id="measure-{{ $day }}" method="POST" action="{{ route('actions.checks.measure', $check) }}">@csrf</form>
                    @endif
                    @if($check->measured_at)
                        <p class="text-xs text-gray-400 mt-2">Gemeten op {{ $check->measured_at->format('d-m-Y H:i') }}</p>
                    @endif
                @endif
            </div>
        @endforeach
    </div>
    @endif
</div>
@endsection
