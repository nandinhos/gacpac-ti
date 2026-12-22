@props(['record'])

@if(data_get($record, 'is_demo'))
    <x-ui.badge color="yellow" {{ $attributes }}>Exemplo</x-ui.badge>
@endif
