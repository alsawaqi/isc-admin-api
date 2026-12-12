<?php

namespace App\Http\Controllers;

use App\Models\ConxDatabaseNotification;
use App\Models\User;
use App\Support\Notifications\AdminOrderNotifications;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    private const NEW_ORDER = 'App\\Notifications\\NewOrder';

    private function visibleNotifications(Request $request): Builder
    {
        $admin = $request->user();
        abort_unless($admin instanceof User, 403);

        $query = ConxDatabaseNotification::query()
            ->where('notifiable_type', 'App\\Models\\Admin')
            ->where('notifiable_id', $admin->id);

        if (! AdminOrderNotifications::allowed($admin)) {
            $query->where('type', '<>', self::NEW_ORDER);
        }

        return $query;
    }

    public function index(Request $request)
    {
        $rows = $this->visibleNotifications($request)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        $notifications = $rows->map(function ($n) {
            $data = is_array($n->data) ? $n->data : json_decode($n->data ?? '{}', true);

            return [
                'id' => $n->id,
                'is_new_order' => $n->type === self::NEW_ORDER,
                'title' => $data['title'] ?? 'Notification',
                'message' => $data['message'] ?? null,
                'order_id' => $data['order_id'] ?? null,
                'url' => $data['url'] ?? null,
                'read_at' => $n->read_at,
                'created_at' => $n->created_at?->toIso8601String(),
            ];
        });

        return response()->json([
            'data' => $notifications,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function markAllRead(Request $request)
    {
        $validated = $request->validate([
            'ids' => ['sometimes', 'array', 'list', 'max:20'],
            'ids.*' => ['required', 'uuid'],
        ]);

        $unread = $this->visibleNotifications($request)->whereNull('read_at');
        // Older clients omit ids. An explicit list covers only the displayed snapshot.
        if (isset($validated['ids'])) {
            $unread->whereIn('id', $validated['ids']);
        }
        $unread->update(['read_at' => now()]);

        return response()->json(['status' => 'ok']);
    }
}
