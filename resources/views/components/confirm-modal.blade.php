@props([
    'id' => 'confirm-modal',
    'title' => 'Confirmar Ação',
    'message' => 'Tem certeza que deseja continuar?',
    'confirmText' => 'Confirmar',
    'cancelText' => 'Cancelar',
    'confirmColor' => 'red', // red, green, blue
])

@php
$confirmColors = [
    'red' => 'bg-red-600 hover:bg-red-700 focus:ring-red-600',
    'green' => 'bg-green-700 hover:bg-green-800 focus:ring-green-700',
    'blue' => 'bg-fab-blue hover:bg-fab-blue-hover focus:ring-fab-blue',
];
$confirmClass = $confirmColors[$confirmColor] ?? $confirmColors['red'];
@endphp

<div
    x-data="{ open: false }"
    x-on:open-confirm-{{ $id }}.window="open = true"
    x-on:close-confirm-{{ $id }}.window="open = false"
    x-on:keydown.escape.window="open = false"
    x-trap.noscroll="open"
    x-effect="mostraAntesDoFoco($el, open)"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-50 overflow-y-auto"
    aria-labelledby="{{ $id }}-title"
    aria-describedby="{{ $id }}-message"
    role="dialog"
    aria-modal="true"
>
    <!-- Backdrop -->
    <div
        x-show="open"
        x-transition:enter="ease-out duration-300"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="ease-in duration-200"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity"
        @click="open = false"
    ></div>

    <!-- Modal -->
    <div class="fixed inset-0 z-10 overflow-y-auto">
        <div class="flex min-h-full items-end justify-center p-4 text-center sm:items-center sm:p-0">
            <div
                x-show="open"
                x-effect="mostraAntesDoFoco($el, open)"
                x-transition:enter="ease-out duration-300"
                x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                x-transition:leave="ease-in duration-200"
                x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                class="relative flex max-h-[calc(100dvh-2rem)] flex-col sm:max-h-[calc(100dvh-4rem)] transform overflow-hidden rounded-lg bg-white text-left shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-lg"
                {{-- Fechando, não aceita mais clique: o segundo, depois da resposta, desfaria a ação --}}
                x-bind:class="open || 'pointer-events-none'"
                @click.stop
            >
                {{-- Só o corpo rola: os botões ficam sempre à vista --}}
                <div class="min-h-0 overflow-y-auto bg-white px-4 pb-4 pt-5 sm:p-6 sm:pb-4">
                    <div class="sm:flex sm:items-start">
                        <!-- Icon -->
                        <div class="mx-auto flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-full {{ $confirmColor === 'green' ? 'bg-green-100' : 'bg-red-100' }} sm:mx-0 sm:h-10 sm:w-10">
                            @if($confirmColor === 'green')
                                <svg class="h-6 w-6 text-green-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            @else
                                <svg class="h-6 w-6 text-red-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                                </svg>
                            @endif
                        </div>
                        <!-- Content -->
                        <div class="mt-3 min-w-0 flex-1 text-center sm:ml-4 sm:mt-0 sm:text-left">
                            <h2 class="text-base font-semibold leading-6 text-gray-900" id="{{ $id }}-title">
                                {{ $title }}
                            </h2>
                            <div class="mt-2">
                                <p id="{{ $id }}-message" class="text-sm text-gray-500">
                                    {{ $message }}
                                </p>
                            </div>
                            {{-- Campos ou resumo que acompanham a confirmação --}}
                            @isset($body)
                                <div class="mt-4 text-left" data-corpo>{{ $body }}</div>
                            @endisset
                        </div>
                    </div>
                </div>
                <!-- Actions -->
                {{-- Cancelar vem primeiro no HTML: sem campo no corpo, é nele que o foco começa e Enter não confirma sem querer --}}
                <div class="shrink-0 bg-gray-50 px-4 py-3 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end sm:px-6">
                    <button
                        type="button"
                        @click="open = false"
                        class="inline-flex w-full max-md:min-h-11 items-center justify-center rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50 sm:w-auto"
                    >
                        {{ $cancelText }}
                    </button>
                    {{ $slot }}
                </div>
            </div>
        </div>
    </div>
</div>
