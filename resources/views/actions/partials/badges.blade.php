{{-- Type- en statusbadges voor een actiepunt ($item) --}}
<span class="inline-flex text-xs font-medium px-2 py-0.5 rounded-full {{ $item->type === 'new_assortment' ? 'bg-purple-100 text-purple-700' : 'bg-blue-100 text-blue-700' }}">
    {{ $item->type_label }}
</span>
@php
    $statusClass = [
        'open'        => 'bg-gray-100 text-gray-700',
        'in_progress' => 'bg-amber-100 text-amber-700',
        'done'        => 'bg-green-100 text-green-700',
        'cancelled'   => 'bg-gray-100 text-gray-400 line-through',
    ][$item->status] ?? 'bg-gray-100 text-gray-700';
@endphp
<span class="inline-flex text-xs font-medium px-2 py-0.5 rounded-full {{ $statusClass }}">{{ $item->status_label }}</span>
