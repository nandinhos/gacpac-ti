@props(['type' => 'info'])

@php
$types = [
    'success' => 'bg-green-50 border-green-200 text-green-800',
    'error' => 'bg-red-50 border-red-200 text-red-800',
    'warning' => 'bg-yellow-50 border-yellow-200 text-yellow-800',
    'info' => 'bg-blue-50 border-blue-200 text-blue-800',
];
@endphp

<div {{ $attributes->merge([
    'role' => in_array($type, ['error', 'warning']) ? 'alert' : 'status',
    'class' => 'rounded-md border px-4 py-3 text-sm '.($types[$type] ?? $types['info']),
]) }}>
    {{ $slot }}
</div>
