@props(['disabled' => false])

<textarea @disabled($disabled) {{ $attributes->merge(['rows' => 3, 'class' => 'border-gray-300 focus:border-fab-blue focus:ring-fab-blue rounded-md shadow-sm']) }}>{{ $slot }}</textarea>
