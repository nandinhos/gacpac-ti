@props(['colspan', 'message'])

<tr>
    <td colspan="{{ $colspan }}" class="px-6 py-4 text-sm text-gray-500 text-center italic">
        {{ $message }}
    </td>
</tr>
