@props(['disabled' => false])

<select @disabled($disabled) {{ $attributes->merge(['class' => 'border-gray-300 focus:border-fab-blue focus:ring-fab-blue rounded-md shadow-sm']) }}>
    {{ $slot }}
</select>
