<div class="relative ms-3" x-data="{ open: false }" x-on:keydown.escape="open = false; $el.querySelector('button').focus()">
    <div>
        <x-ui.icon-button :label="'Ver notificações'.($this->unreadCount > 0 ? ' ('.$this->unreadCount.' não lidas)' : '')" class="relative !text-gray-400 hover:!text-gray-500" x-bind:aria-expanded="open" @click="open = !open">
            <svg class="h-6 w-6 transform transition-transform duration-300 hover:scale-110" 
                 :class="{{ $this->unreadCount > 0 ? "'text-fab-blue animate-pulse'" : "''" }}"
                 fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
            </svg>

            @if($this->unreadCount > 0)
                <x-ui.badge color="red" class="absolute top-0 right-0 !bg-red-600 !text-white !px-1.5 !text-[10px] border-2 border-white">
                    {{ $this->unreadCount }}
                </x-ui.badge>
            @endif
        </x-ui.icon-button>
    </div>

    <!-- Dropdown Panel -->
    <div x-show="open" role="region" aria-label="Notificações"
         @click.away="open = false"
         x-transition:enter="transition ease-out duration-100"
         x-transition:enter-start="transform opacity-0 scale-95"
         x-transition:enter-end="transform opacity-100 scale-100"
         x-transition:leave="transition ease-in duration-75"
         x-transition:leave-start="transform opacity-100 scale-100"
         x-transition:leave-end="transform opacity-0 scale-95"
         class="absolute right-0 z-50 mt-2 w-80 origin-top-right rounded-md bg-white py-1 shadow-lg ring-1 ring-black ring-opacity-5 focus:outline-none"
         style="display: none;">
        
        <div class="px-4 py-2 border-b border-gray-100 flex justify-between items-center bg-gray-50/50">
            <span class="text-xs font-semibold uppercase tracking-wider text-gray-500">Notificações</span>
            @if($this->unreadCount > 0)
                <x-secondary-button wire:click="markAllAsRead" class="!px-2 !py-1">Limpar tudo</x-secondary-button>
            @endif
        </div>

        <div class="max-h-96 overflow-y-auto">
            @forelse($this->unreadNotifications as $notification)
                <div role="button" tabindex="0" x-on:keydown.enter.self="$el.click()" x-on:keydown.space.self.prevent="$el.click()" wire:key="aviso-{{ $notification->id }}" wire:click="markAsRead('{{ $notification->id }}')" 
                     class="px-4 py-3 hover:bg-gray-50 cursor-pointer border-b border-gray-50 last:border-0 transition duration-150 ease-in-out">
                    <div class="flex items-start">
                        <div class="flex-1">
                            <p class="text-sm font-semibold text-gray-900">{{ $notification->data['title'] ?? 'Nova Notificação' }}</p>
                            <p class="text-xs text-gray-500 mt-1 line-clamp-2 leading-relaxed">{{ $notification->data['message'] ?? '' }}</p>
                            <p class="text-[10px] text-gray-400 mt-1.5 font-medium">{{ $notification->created_at->diffForHumans() }}</p>
                        </div>
                        <div class="ms-2">
                            <div class="h-2 w-2 bg-blue-500 rounded-full"></div>
                        </div>
                    </div>
                </div>
            @empty
                <x-ui.table>
                    <x-ui.empty-row :colspan="1" message="Nenhuma notificação nova." />
                </x-ui.table>
            @endforelse
        </div>

        <div class="px-4 py-2 border-t border-gray-100 bg-gray-50 text-center">
            <a href="{{ route('notifications.index') }}" wire:navigate class="text-xs font-semibold text-blue-600 hover:text-blue-800">Ver todas as notificações</a>
        </div>
    </div>
</div>
