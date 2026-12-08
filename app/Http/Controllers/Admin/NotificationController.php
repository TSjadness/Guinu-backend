<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class NotificationController extends Controller
{
    /** Listar notificações do painel. */
    public function index(Request $request): JsonResponse
    {
        $q = AdminNotification::orderByDesc('created_at');

        if ($request->boolean('unreadOnly')) {
            $q->where('read', false);
        }

        if ($request->filled('kind')) {
            $q->where('kind', $request->query('kind'));
        }

        $limit = min((int) $request->query('limit', 50), 200);

        $notifications = $q->limit($limit)->get();

        return response()->json(['data' => $notifications->map(fn ($n) => [
            'id' => $n->id,
            'kind' => $n->kind->value,
            'title' => $n->title,
            'message' => $n->message,
            'link' => $n->link,
            'read' => $n->read,
            'createdAt' => $n->created_at->toISOString(),
        ])->all()]);
    }

    /** Retornar contagem de notificações não lidas. */
    public function unreadCount(): JsonResponse
    {
        return response()->json(['data' => ['count' => AdminNotification::where('read', false)->count()]]);
    }

    /** Marcar uma notificação como lida. */
    public function markRead(string $id): JsonResponse
    {
        $notification = AdminNotification::find($id);
        if (! $notification) {
            abort(404, 'Notificação não encontrada.');
        }

        $notification->update(['read' => true]);

        return response()->json(['data' => ['id' => $notification->id, 'read' => true]]);
    }

    /** Marcar todas as notificações como lidas. */
    public function markAllRead(): Response
    {
        AdminNotification::where('read', false)->update(['read' => true]);

        return response()->noContent();
    }
}
