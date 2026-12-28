<div>
    <x-ui.page-header :title="__('Notificações')">
        @if(Auth::user()->unreadNotifications->count() > 0)
            <x-slot name="actions">
                <x-secondary-button wire:click="markAllAsRead">{{ __('Marcar todas como lidas') }}</x-secondary-button>
            </x-slot>
        @endif
    </x-ui.page-header>

    <x-ui.card>
        <x-ui.table>
            <x-slot name="head">
                <x-ui.th>Notificação</x-ui.th>
                <x-ui.th>Data</x-ui.th>
                <x-ui.th align="right">Ações</x-ui.th>
            </x-slot>

            @forelse($notifications as $notification)
                <tr wire:key="notification-{{ $notification->id }}" @class(['!bg-blue-50' => ! $notification->read_at])>
                    <x-ui.td label="Notificação">
                        <p class="text-sm font-bold text-gray-900">{{ $notification->data['title'] ?? 'Notificação' }}</p>
                        <p class="mt-1 text-gray-600">{{ $notification->data['message'] ?? '' }}</p>
                    </x-ui.td>
                    <x-ui.td label="Data">{{ $notification->created_at->format('d/m/Y H:i') }}</x-ui.td>
                    <x-ui.td actions>
                        @if(isset($notification->data['action_url']))
                            <x-secondary-button wire:click="open('{{ $notification->id }}')">Ver Detalhes</x-secondary-button>
                        @endif
                        @if(! $notification->read_at)
                            <x-secondary-button wire:click="markAsRead('{{ $notification->id }}')">Marcar como lida</x-secondary-button>
                        @endif
                        <x-danger-button type="button" x-data x-on:click="$dispatch('open-confirm-delete-notification', { id: '{{ $notification->id }}' })">
                            Excluir
                        </x-danger-button>
                    </x-ui.td>
                </tr>
            @empty
                <x-ui.empty-row :colspan="3" message="Você não possui notificações no momento." />
            @endforelse
        </x-ui.table>

        <div class="mt-4">
            {{ $notifications->links() }}
        </div>
    </x-ui.card>

    <div x-data="{ notificationId: null }" x-on:open-confirm-delete-notification.window="notificationId = $event.detail.id">
        <x-confirm-modal
            id="delete-notification"
            title="Excluir Notificação"
            message="Excluir esta notificação?"
            confirmText="Excluir"
        >
            <x-danger-button type="button" class="justify-center" x-bind:data-id="notificationId" wire:click="deleteNotification($event.currentTarget.dataset.id)">
                Excluir
            </x-danger-button>
        </x-confirm-modal>
    </div>
</div>
