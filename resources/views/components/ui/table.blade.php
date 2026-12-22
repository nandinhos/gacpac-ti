{{-- Uma só marcação: o modo cartão (abaixo de md) é CSS, em resources/css/app.css --}}
@props(['scroll' => null])

{{-- scroll limita a altura (ex.: max-h-96); o cabeçalho fica fixo na rolagem --}}
<div class="{{ trim('overflow-x-auto '.$scroll) }}">
    <table {{ $attributes->merge(['class' => 'ui-table min-w-full md:divide-y md:divide-gray-200'.($scroll ? ' [&_thead]:sticky [&_thead]:top-0' : '')]) }}>
        @isset($head)
            <thead class="bg-gray-50/50">
                <tr>{{ $head }}</tr>
            </thead>
        @endisset
        <tbody class="bg-white md:divide-y md:divide-gray-200">
            {{ $slot }}
        </tbody>
    </table>
</div>
