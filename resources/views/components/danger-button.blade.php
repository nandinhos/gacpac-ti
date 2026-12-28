@props(['href' => null])

@php($tag = $href ? 'a' : 'button')

<{{ $tag }} {{ $attributes->merge(($href ? ['href' => $href] : ['type' => 'submit']) + ['class' => 'inline-flex items-center max-md:min-h-11 px-4 py-2 bg-red-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-red-700 active:bg-red-800 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2 transition ease-in-out duration-150'] + ($href ? [] : ['data-botao' => 'texto'])) }}>
    {{ $slot }}
</{{ $tag }}>
