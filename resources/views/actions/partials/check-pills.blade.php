{{-- Voortgang van de 30/90-dagenchecks van een actiepunt ($item) --}}
<div class="flex items-center gap-1.5">
    @foreach(\App\Models\ActionItem::CHECK_DAYS as $day)
        @php $check = $item->checks->firstWhere('check_day', $day); @endphp
        @if(!$check)
            <span class="inline-flex text-xs px-2 py-0.5 rounded-full border border-dashed border-gray-300 text-gray-400" title="Nog niet live">{{ $day }}d</span>
        @elseif($check->reviewed_at)
            <span class="inline-flex text-xs font-medium px-2 py-0.5 rounded-full
                {{ $check->verdict === 'improved' ? 'bg-green-100 text-green-700' : ($check->verdict === 'worse' ? 'bg-red-100 text-red-600' : 'bg-gray-100 text-gray-600') }}"
                title="{{ $check->verdict_label }}">
                {{ $day }}d {{ $check->verdict === 'improved' ? '▲' : ($check->verdict === 'worse' ? '▼' : '=') }}
            </span>
        @elseif($check->isDue())
            <span class="inline-flex text-xs font-medium px-2 py-0.5 rounded-full bg-orange-100 text-orange-700" title="Check is aan de beurt">{{ $day }}d · te doen</span>
        @else
            <span class="inline-flex text-xs px-2 py-0.5 rounded-full bg-gray-50 border border-gray-200 text-gray-500" title="Gepland">{{ $day }}d · {{ $check->due_date->format('d-m') }}</span>
        @endif
    @endforeach
</div>
