@props(['align' => 'left', 'sort' => null])

@php
$alignClass = ['left' => 'text-left', 'center' => 'text-center', 'right' => 'text-right'][$align] ?? 'text-left';

$direction = null;
if ($sort) {
    [$field, $current] = app('livewire')->current()->currentSort();
    $direction = $field === $sort ? $current : null;
}
@endphp

<th scope="col" @if ($sort) data-sort aria-sort="{{ ['asc' => 'ascending', 'desc' => 'descending'][$direction] ?? 'none' }}" @endif {{ $attributes->merge(['class' => 'px-6 py-3 text-xs font-medium text-gray-500 uppercase tracking-wider '.$alignClass]) }}>
    @if ($sort)
        <button type="button" wire:click="sortBy('{{ $sort }}')" class="inline-flex items-center gap-1 max-md:min-h-11 max-md:min-w-11 max-md:justify-center rounded-md uppercase tracking-wider hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-fab-blue">
            {{ $slot }}
            @if ($direction)
                <span aria-hidden="true">{{ $direction === 'asc' ? '↑' : '↓' }}</span>
            @endif
        </button>
    @else
        {{ $slot }}
    @endif
</th>
