{{-- Botão que abre um campo de arquivo; os atributos vão para o campo, que fica escondido --}}
<label class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-md bg-fab-blue px-4 py-2 text-sm font-semibold text-white hover:bg-fab-blue-hover">
    {{ $slot }}
    <input type="file" {{ $attributes->class('sr-only') }} />
</label>
