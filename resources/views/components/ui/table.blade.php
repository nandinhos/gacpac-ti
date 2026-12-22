{{-- Uma só marcação: o modo cartão (abaixo de md) é CSS, em resources/css/app.css --}}
<div class="overflow-x-auto">
    <table {{ $attributes->merge(['class' => 'ui-table min-w-full md:divide-y md:divide-gray-200']) }}>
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
