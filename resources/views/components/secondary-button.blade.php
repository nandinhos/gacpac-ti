@props(['href' => null])

@php($tag = $href ? 'a' : 'button')

<{{ $tag }} {{ $attributes->merge(($href ? ['href' => $href] : ['type' => 'button']) + ['class' => 'inline-flex items-center max-md:min-h-11 px-4 py-2 bg-white border border-gray-300 rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest shadow-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-fab-blue focus:ring-offset-2 disabled:opacity-25 transition ease-in-out duration-150'] + ($href ? [] : ['data-botao' => 'texto'])) }}>
    {{ $slot }}
</{{ $tag }}>
