@props(['status' => null, 'color' => 'gray'])

@php
$colors = [
    'gray' => 'bg-gray-100 text-gray-800',
    'blue' => 'bg-blue-100 text-blue-800',
    'green' => 'bg-green-100 text-green-800',
    'yellow' => 'bg-yellow-100 text-yellow-800',
    'orange' => 'bg-orange-100 text-orange-800',
    'red' => 'bg-red-100 text-red-800',
    'purple' => 'bg-purple-100 text-purple-800',
];
$colorClass = $status instanceof \App\Enums\AssetStatus ? $status->color() : ($colors[$color] ?? $colors['gray']);
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center px-2 text-xs leading-5 font-semibold rounded-full whitespace-nowrap '.$colorClass]) }}>
    {{ $status instanceof \App\Enums\AssetStatus ? $status->label() : $slot }}
</span>
