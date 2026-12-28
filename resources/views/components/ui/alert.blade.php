@props(['type' => 'info', 'dismissible' => false, 'timeout' => null])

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
] + (in_array($type, ['success', 'error']) ? [
    // Quem anuncia é o x-live-region; sem isto o leitor de tela falaria duas vezes
    'aria-live' => 'off',
    'data-aviso' => $type,
] : []) + [
    'class' => 'rounded-md border px-4 py-3 text-sm '.($types[$type] ?? $types['info']).($dismissible ? ' flex items-center justify-between gap-2' : ''),
]) }}
    @if ($dismissible || $timeout) x-data="{ show: true }" x-show="show" x-transition.duration.300ms @endif
    @if ($timeout) x-init="setTimeout(() => show = false, {{ (int) $timeout }})" @endif
>
    {{ $slot }}
    @if ($dismissible)
        <x-ui.icon-button label="Fechar aviso" class="md:!h-6 md:!w-6 !text-current hover:!bg-black/5" @click="show = false">
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" />
            </svg>
        </x-ui.icon-button>
    @endif
</div>
