@extends('layouts.app')
@section('title', $item->exists ? 'Actiepunt bewerken' : 'Nieuw actiepunt')
@section('content')
@php
    $input = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-brand-blue focus:border-transparent';
@endphp
<div class="max-w-3xl">
    <div class="mb-6">
        <a href="{{ $item->exists ? route('actions.show', $item) : route('actions.index') }}" class="text-sm text-brand-blue hover:underline flex items-center">
            <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            Terug
        </a>
    </div>

    <form method="POST" action="{{ $item->exists ? route('actions.update', $item) : route('actions.store') }}" class="card space-y-5">
        @csrf
        @if($item->exists) @method('PUT') @endif

        @if($errors->any())
            <div class="p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700">
                <ul class="list-disc list-inside">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        {{-- Type --}}
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-2">Type <span class="text-red-500">*</span></label>
            <div class="grid grid-cols-2 gap-3">
                @php $types = [
                    'optimization'   => 'Verbetering van een bestaande pagina of groep. Na 30 en 90 dagen vergelijken we met de nulmeting: is het verbeterd?',
                    'new_assortment' => 'Nieuwe producten of categorie. Na 30 en 90 dagen rapporteer je de voortgang: hoe presteert het nieuwe assortiment?',
                ]; @endphp
                @foreach($types as $key => $help)
                <label class="flex items-start gap-3 p-3 border rounded-lg cursor-pointer hover:bg-gray-50 has-[:checked]:border-brand-blue has-[:checked]:bg-blue-50">
                    <input type="radio" name="type" value="{{ $key }}" @checked(old('type', $item->type) === $key) class="mt-1 text-brand-blue focus:ring-brand-blue">
                    <span>
                        <span class="block text-sm font-medium text-gray-900">{{ \App\Models\ActionItem::TYPES[$key] }}</span>
                        <span class="block text-xs text-gray-500">{{ $help }}</span>
                    </span>
                </label>
                @endforeach
            </div>
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Titel <span class="text-red-500">*</span></label>
            <input type="text" name="title" value="{{ old('title', $item->title) }}" required class="{{ $input }}"
                   placeholder="bijv. Meta title en intro herschrijven op zoekintentie">
        </div>

        {{-- Scope --}}
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Website</label>
                <select name="site_id" class="{{ $input }}">
                    @foreach($sites as $site)
                        <option value="{{ $site->id }}" @selected(old('site_id', $item->site_id) == $site->id)>{{ $site->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                @if($page)
                    <label class="block text-sm font-medium text-gray-700 mb-1">Pagina</label>
                    <input type="hidden" name="page_id" value="{{ $page->id }}">
                    <p class="text-sm text-gray-700 px-3 py-2 bg-gray-50 rounded-lg border border-gray-200 truncate" title="{{ $page->url }}">{{ $page->title ?? $page->path }}</p>
                @else
                    <label class="block text-sm font-medium text-gray-700 mb-1">Productgroep <span class="text-gray-400 font-normal">(optioneel)</span></label>
                    <select name="product_group_id" class="{{ $input }}">
                        <option value="">Hele website</option>
                        @foreach($productGroups as $group)
                            <option value="{{ $group->id }}" @selected(old('product_group_id', $item->product_group_id) == $group->id)>{{ $group->name }}</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-gray-400 mt-1">Voor één pagina: start vanaf de paginadetails of de prioriteitenlijst.</p>
                @endif
            </div>
        </div>
        @if($page && $item->product_group_id)
            <input type="hidden" name="product_group_id" value="{{ $item->product_group_id }}">
        @endif

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Inzicht</label>
            <textarea name="insight" rows="2" class="{{ $input }}"
                      placeholder="Wat zagen we? bijv. positie 8 met 4.000 vertoningen, maar CTR van 0,9%">{{ old('insight', $item->insight) }}</textarea>
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Actie / aanpak</label>
            <textarea name="description" rows="3" class="{{ $input }}"
                      placeholder="Wat gaan we doen?">{{ old('description', $item->description) }}</textarea>
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Bron van het inzicht</label>
                <select name="source" class="{{ $input }}">
                    @foreach(\App\Models\ActionItem::SOURCES as $key => $label)
                        <option value="{{ $key }}" @selected(old('source', $item->source) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Succes meten op <span class="text-red-500">*</span></label>
                <select name="primary_kpi" class="{{ $input }}">
                    @foreach($kpis as $key => $kpi)
                        <option value="{{ $key }}" @selected(old('primary_kpi', $item->primary_kpi) === $key)>{{ $kpi['label'] }}</option>
                    @endforeach
                </select>
                <p class="text-xs text-gray-400 mt-1">Alle KPI's worden gemeten; deze bepaalt het voorstel “verbeterd / niet verbeterd”.</p>
            </div>
        </div>

        <div class="grid grid-cols-3 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Eigenaar</label>
                <select name="owner_id" class="{{ $input }}">
                    <option value="">–</option>
                    @foreach($users as $user)
                        <option value="{{ $user->id }}" @selected(old('owner_id', $item->owner_id) == $user->id)>{{ $user->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Deadline</label>
                <input type="date" name="due_date" value="{{ old('due_date', $item->due_date?->toDateString()) }}" class="{{ $input }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                <select name="status" id="status" class="{{ $input }}"
                        onchange="document.getElementById('live-field').classList.toggle('hidden', this.value !== 'done')">
                    @foreach(\App\Models\ActionItem::STATUSES as $key => $label)
                        <option value="{{ $key }}" @selected(old('status', $item->status) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div id="live-field" class="{{ old('status', $item->status) === 'done' ? '' : 'hidden' }} p-4 bg-green-50 border border-green-200 rounded-lg">
            <label class="block text-sm font-medium text-gray-700 mb-1">Live sinds</label>
            <input type="date" name="implemented_at" max="{{ now()->toDateString() }}"
                   value="{{ old('implemented_at', $item->implemented_at?->toDateString() ?? now()->toDateString()) }}" class="{{ $input }} max-w-xs">
            <p class="text-xs text-gray-600 mt-1">Bij opslaan wordt de nulmeting (28 dagen vóór deze datum) vastgelegd en worden de checks na 30 en 90 dagen gepland.</p>
        </div>

        <div class="flex items-center justify-between pt-4 border-t border-gray-100">
            <a href="{{ $item->exists ? route('actions.show', $item) : route('actions.index') }}" class="text-sm text-gray-500 hover:text-gray-700">Annuleren</a>
            <button type="submit" class="btn-primary">{{ $item->exists ? 'Opslaan' : 'Aanmaken' }}</button>
        </div>
    </form>
</div>
@endsection
