@props(['label' => null, 'actions' => false, 'align' => 'left'])

@php
$alignClass = ['left' => 'text-left', 'center' => 'text-center', 'right' => 'text-right'][$actions ? 'right' : $align] ?? 'text-left';
@endphp

<td @if ($label) data-label="{{ $label }}" @endif @if ($actions) data-actions @endif {{ $attributes->merge(['class' => 'px-6 py-4 text-sm text-gray-500 '.$alignClass]) }}>
    {{-- O invólucro mantém o valor num bloco só ao lado do rótulo no cartão --}}
    <div @class(['ui-cell', 'flex flex-wrap md:flex-nowrap items-center justify-end gap-1' => $actions])>{{ $slot }}</div>
</td>
