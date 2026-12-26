<?php

namespace App\Livewire\Notifications;

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

class Dropdown extends Component
{
    // A lista muda o que está lido sem sair da tela: o sino precisa se redesenhar.
    #[On('notifications-changed')]
    public function refreshUnread(): void {}

    public function getUnreadNotificationsProperty()
    {
        return Auth::user()->unreadNotifications()->take(5)->get();
    }

    public function getUnreadCountProperty()
    {
        return Auth::user()->unreadNotifications()->count();
    }

    public function markAsRead($notificationId)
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
    }

    public function render()
    {
        return view('livewire.notifications.dropdown');
    }
}
