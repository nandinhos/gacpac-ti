<?php

namespace App\Livewire\Notifications;

use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public function markAsRead($notificationId)
    {
        $this->authorize('system.access');

        Auth::user()->notifications()->findOrFail($notificationId)->markAsRead();
        $this->dispatch('notifications-changed');
    }

    // "Ver Detalhes": marca como lida e abre o registro.
    public function open($notificationId)
    {
        $this->authorize('system.access');

        $notification = Auth::user()->notifications()->findOrFail($notificationId);
        $notification->markAsRead();

        if (isset($notification->data['action_url'])) {
            return $this->redirect($notification->data['action_url'], navigate: true);
        }
    }

    public function markAllAsRead()
    {
        $this->authorize('system.access');

        Auth::user()->unreadNotifications->markAsRead();
        $this->dispatch('notifications-changed');
    }

    public function deleteNotification($notificationId)
    {
        $this->authorize('system.access');

        $this->dispatch('close-confirm-delete-notification');
        Auth::user()->notifications()->findOrFail($notificationId)->delete();
        $this->dispatch('notifications-changed');
    }

    public function mount()
    {
        $this->authorize('system.access');
    }

    public function render()
    {
        return view('livewire.notifications.index', [
            'notifications' => Auth::user()->notifications()->orderByDesc('id')->paginate(15),
        ])->layout('layouts.sgaiti');
    }
}
