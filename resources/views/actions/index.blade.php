@extends('layouts.app')
@section('title', 'Taakbeheer')
@section('header-actions')
    <a href="{{ route('actions.create') }}" class="btn-primary text-sm py-2">+ Actiepunt</a>
@endsection
@section('content')
@php
    $tabs = [
        'checks'     => ['Checks te doen', $dueChecks->count()],
        'open'       => ['Open actiepunten', $open->count()],
        'monitoring' => ['Live · in monitoring', $monitoring->count()],
        'completed'  => ['Afgerond', $completed->count()],
    ];
@endphp
<div class="space-y-4">

    {{-- Filters --}}
    <div class="card py-4">
        <form method="GET" class="flex flex-wrap gap-3 items-end">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Website</label>
                <select name="site" class="text-sm border-gray-300 rounded-lg focus:ring-brand-blue focus:border-brand-blue">
                    @foreach($sites as $site)
                        <option value="{{ $site->id }}" @selected($siteId == $site->id)>{{ $site->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Type</label>
                <select name="type" class="text-sm border-gray-300 rounded-lg focus:ring-brand-blue focus:border-brand-blue">
                    <option value="">Alle typen</option>
                    @foreach(\App\Models\ActionItem::TYPES as $key => $label)
                        <option value="{{ $key }}" @selected(request('type') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn-primary text-sm py-2">Filteren</button>
        </form>
    </div>

    {{-- Tabs --}}
    <div class="border-b border-gray-200 flex gap-6">
        @foreach($tabs as $key => [$label, $count])
            <a href="{{ request()->fullUrlWithQuery(['tab' => $key]) }}"
               class="pb-3 text-sm font-medium border-b-2 -mb-px {{ $tab === $key ? 'border-brand-blue text-brand-blue' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                {{ $label }}
                <span class="ml-1 inline-flex items-center justify-center min-w-[1.25rem] px-1.5 text-xs rounded-full
                    {{ $key === 'checks' && $count > 0 ? 'bg-brand-orange text-white' : 'bg-gray-100 text-gray-600' }}">{{ $count }}</span>
            </a>
        @endforeach
    </div>

    @if($tab === 'checks')
        <p class="text-xs text-gray-500">
            Actiepunten die 30 of 90 dagen live staan. De cijfers zijn automatisch gemeten; beoordeel per check of het verbeterd is en schrijf de voortgang op.
        </p>
        @forelse($dueChecks as $check)
            @php
                $item = $check->actionItem;
                $kpi  = $item->primary_kpi;
                $cmp  = $kpi ? app(\App\Services\ActionMetrics::class)->compare($kpi, $item->baseline['values'][$kpi] ?? null, $check->metrics['values'][$kpi] ?? null) : null;
            @endphp
            <div class="card py-4 flex items-center justify-between gap-4">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 mb-1">
                        <span class="inline-flex text-xs font-semibold px-2 py-0.5 rounded-full bg-orange-100 text-orange-700">Check na {{ $check->check_day }} dagen</span>
                        @include('actions.partials.badges', ['item' => $item])
                    </div>
                    <a href="{{ route('actions.show', $item) }}#check-{{ $check->check_day }}" class="font-medium text-gray-900 hover:text-brand-blue">{{ $item->title }}</a>
                    <p class="text-xs text-gray-400">{{ $item->scope_label }} · {{ $item->owner?->name ?? 'geen eigenaar' }} · live sinds {{ $item->implemented_at->format('d-m-Y') }}</p>
                </div>
                @if($kpi)
                <div class="text-right flex-shrink-0">
                    <p class="text-xs text-gray-500">{{ \App\Services\ActionMetrics::KPIS[$kpi]['label'] }}</p>
                    <p class="text-sm font-semibold text-gray-900">
                        {{ \App\Services\ActionMetrics::format($kpi, $item->baseline['values'][$kpi] ?? null) }}
                        → {{ \App\Services\ActionMetrics::format($kpi, $check->metrics['values'][$kpi] ?? null) }}
                    </p>
                    @if($cmp && $cmp['pct'] !== null)
                        <p class="text-xs font-medium {{ $cmp['status'] === 'improved' ? 'text-green-600' : ($cmp['status'] === 'worse' ? 'text-red-600' : 'text-gray-500') }}">
                            {{ $cmp['pct'] >= 0 ? '+' : '' }}{{ number_format($cmp['pct'], 1, ',', '.') }}%
                        </p>
                    @endif
                </div>
                @endif
                <a href="{{ route('actions.show', $item) }}#check-{{ $check->check_day }}" class="btn-secondary text-sm py-2 flex-shrink-0">Beoordelen</a>
            </div>
        @empty
            <div class="card py-16 text-center"><p class="text-gray-400 text-sm">Geen checks te doen. 🎉</p></div>
        @endforelse
    @else
        @php $list = ['open' => $open, 'monitoring' => $monitoring, 'completed' => $completed][$tab] ?? $open; @endphp
        @if($list->isEmpty())
            <div class="card py-16 text-center">
                <p class="text-gray-400 text-sm">Geen actiepunten in deze lijst.</p>
                @if($tab === 'open')
                    <p class="text-gray-400 text-xs mt-1">Maak een actiepunt vanaf een pagina of de prioriteitenlijst, of via “+ Actiepunt”.</p>
                @endif
            </div>
        @else
        <div class="card p-0 overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-100">
                    <tr>
                        <th class="text-left px-6 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wider">Actiepunt</th>
                        <th class="text-left px-3 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wider">Type / status</th>
                        <th class="text-left px-3 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wider">Eigenaar</th>
                        <th class="text-left px-3 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ $tab === 'open' ? 'Deadline' : 'Live' }}</th>
                        <th class="text-left px-3 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wider">Checks</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($list as $item)
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-3">
                            <a href="{{ route('actions.show', $item) }}" class="font-medium text-gray-900 hover:text-brand-blue">{{ $item->title }}</a>
                            <p class="text-xs text-gray-400 truncate max-w-md">{{ $item->scope_label }} · {{ $item->source_label }}</p>
                        </td>
                        <td class="px-3 py-3"><div class="flex flex-wrap gap-1">@include('actions.partials.badges', ['item' => $item])</div></td>
                        <td class="px-3 py-3 text-gray-600">{{ $item->owner?->name ?? '–' }}</td>
                        <td class="px-3 py-3 text-gray-600 whitespace-nowrap">
                            @if($tab === 'open')
                                @if($item->due_date)
                                    <span class="{{ $item->due_date->isPast() ? 'text-red-600 font-medium' : '' }}">{{ $item->due_date->format('d-m-Y') }}</span>
                                @else – @endif
                            @else
                                {{ $item->implemented_at?->format('d-m-Y') ?? '–' }}
                            @endif
                        </td>
                        <td class="px-3 py-3">@include('actions.partials.check-pills', ['item' => $item])</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    @endif
</div>
@endsection
