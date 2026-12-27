<?php

namespace App\Http\Controllers;

use App\Http\Resources\NotificationResource;
use App\Support\InputRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    /**
     * Get user's notifications
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = Auth::user();

        $filters = InputRules::listFilters($request, [
            'read' => ['sometimes', 'bail', 'nullable', 'in:true,false'],
            'type' => ['sometimes', 'bail', 'nullable', 'string', 'max:255'],
        ]);

        $query = $user->notifications();

        // Filter by read status
        if (isset($filters['read'])) {
            $filters['read'] === 'true' ? $query->whereNotNull('read_at') : $query->whereNull('read_at');
        }

        // Filter by type
        if (isset($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        $notifications = $query->orderBy('created_at', 'desc')
            ->paginate($filters['per_page'] ?? 20);

        return NotificationResource::collection($notifications);
    }

    /**
     * Mark notification as read
     */
    public function markAsRead(string $id): JsonResponse
    {
        $user = Auth::user();
        $notification = $user->notifications()->findOrFail($id);

        $notification->markAsRead();

        return response()->json(['message' => 'Notificação marcada como lida']);
    }

    /**
     * Mark all notifications as read
     */
    public function markAllAsRead(): JsonResponse
    {
        $user = Auth::user();
        $user->unreadNotifications->markAsRead();

        return response()->json(['message' => 'Todas as notificações foram marcadas como lidas']);
    }

    /**
     * Get unread count
     */
    public function unreadCount(): JsonResponse
    {
        $user = Auth::user();
        $count = $user->unreadNotifications->count();

        return response()->json(['count' => $count]);
    }
}
