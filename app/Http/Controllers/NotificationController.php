<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Notification;

class NotificationController extends Controller
{
        public function index(Request $request)
    {
        $user = $request->user();
        $type = $request->query('type'); // e.g. ?type=task_completed

        $query = Notification::query();

        // 🧩 If admin and requesting completed-task notifications, fetch all of them
        if ($user->role === 'admin' && in_array($type, ['task_completed', 'task_completion'])) {
            $query->whereIn('type', ['task_completed', 'task_completion']);
        } 
        // 👩‍💻 Otherwise, show only the logged-in user's notifications
        else {
            $query->where('receiver_id', $user->id);
            if ($type) {
                $query->where('type', $type);
            }
        }

        $notifications = $query->orderBy('created_at', 'desc')->get();

        return response()->json($notifications);
    }

    /**
     * 🟢 Create a notification (manual use or task events)
     */
    public function store(Request $request)
    {
        $request->validate([
            'receiver_id' => 'required|integer',
            'message' => 'required|string',
            'type' => 'nullable|string',
        ]);

        $notification = Notification::create([
            'sender_id' => $request->user()->id,
            'receiver_id' => $request->receiver_id,
            'message' => $request->message,
            'type' => $request->type ?? 'info',
            'is_read' => false,
        ]);

        return response()->json($notification, 201);
    }

    /**
     * 🟢 Mark a notification as read
     */
    public function markAsRead($id)
    {
        $notification = Notification::findOrFail($id);

        $notification->update(['is_read' => true]);

        return response()->json(['message' => 'Notification marked as read']);
    }
}
