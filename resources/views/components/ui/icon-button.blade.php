@props(['label' => null, 'href' => null, 'danger' => false])

@php
throw_if(blank($label), InvalidArgumentException::class, 'x-ui.icon-button exige o atributo label.');

$tag = $href ? 'a' : 'button';
$color = $danger
    ? 'text-red-600 hover:text-red-800 hover:bg-red-50'
    : 'text-fab-blue hover:text-fab-blue-hover hover:bg-gray-100';
@endphp

<{{ $tag }} {{ $attributes->merge(($href ? ['href' => $href] : ['type' => 'button']) + [
    'aria-label' => $label,
    'title' => $label,
    'class' => 'inline-flex shrink-0 items-center justify-center h-10 w-10 max-md:h-11 max-md:w-11 rounded-md focus:outline-none focus:ring-2 focus:ring-fab-blue disabled:opacity-25 transition ease-in-out duration-150 '.$color,
] + ($href ? [] : ['data-botao' => 'icone'])) }}>
    {{ $slot }}
</{{ $tag }}>
