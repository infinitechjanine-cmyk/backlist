<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class TaskController extends Controller
{
    /**
     * Get all tasks for the authenticated user
     * Admins can see all tasks, employees see only their tasks
     */
    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->role === 'admin') {
            $tasks = Task::with('user:id,name,email,department')
                ->orderBy('created_at', 'desc')
                ->get();
        } else {
            $tasks = Task::where('user_id', $user->id)
                ->orderBy('created_at', 'desc')
                ->get();
        }

        return response()->json([
            'success' => true,
            'tasks' => $tasks
        ]);
    }

    /**
     * Create a new task (Admin or Employee)
     */
   // In TaskController@store
public function store(Request $request)
{
    $user = $request->user();

    $validator = Validator::make($request->all(), [
        'title' => 'required|string|max:255',
        'description' => 'nullable|string',
        'priority' => 'nullable|in:low,medium,high',
        'due_date' => 'nullable|date',
        'due_time' => 'required',
        'user_id' => 'nullable|exists:users,id',
    ]);

    if ($validator->fails()) {
        return response()->json([
            'success' => false,
            'message' => 'Validation error',
            'errors' => $validator->errors()
        ], 422);
    }

    // Support both frontend naming conventions
    $userId = $request->input('user_id') ?? $request->input('userId');

    $assignedUserId = ($user->role === 'admin' && !empty($userId))
        ? $userId
        : $user->id;

    $dueDate = $request->input('due_date');
    $dueTime = $request->input('due_time');
    $dueDateTime = $dueDate && $dueTime ? "$dueDate $dueTime" : $dueDate;

    $task = Task::create([
        'title' => $request->title,
        'description' => $request->description,
        'priority' => $request->priority ?? 'medium',
        'due_date' => $dueDateTime,
        'status' => 'pending',
        'user_id' => $assignedUserId,
        'created_by' => $user->id,
    ]);

    if ($user->role === 'admin' && $assignedUserId !== $user->id) {
        Notification::create([
            'sender_id' => $user->id,
            'receiver_id' => $assignedUserId,
            'message' => "You have been assigned a new task: {$task->title}",
            'type' => 'task_assigned',
            'is_read' => false,
        ]);
    }

    $task->load('user:id,name,email,department');

    return response()->json([
        'success' => true,
        'message' => 'Task created successfully',
        'task' => $task
    ], 201);
}

    /**
     * Show a specific task
     */
    public function show(Request $request, $id)
    {
        $user = $request->user();

        $task = Task::with('user:id,name,email,department')->find($id);
        if (!$task) {
            return response()->json(['success' => false, 'message' => 'Task not found'], 404);
        }

        if ($user->role !== 'admin' && $task->user_id !== $user->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        return response()->json(['success' => true, 'task' => $task]);
    }

    /**
     * Update a task
     */
    public function update(Request $request, $id)
    {
        $user = $request->user();
        $task = Task::find($id);

        if (!$task) {
            return response()->json(['success' => false, 'message' => 'Task not found'], 404);
        }

        if ($user->role !== 'admin' && $task->user_id !== $user->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'title' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'priority' => 'sometimes|required|in:low,medium,high',
            'due_date' => 'nullable|date',
            'due_time' => 'nullable',
            'status' => 'sometimes|required|in:pending,in-progress,completed',
            'user_id' => 'nullable|exists:users,id'
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation error', 'errors' => $validator->errors()], 422);
        }

        // Update fields
        $task->fill($request->only([
            'title', 'description', 'priority', 'status'
        ]));

        if ($request->filled('due_date') && $request->filled('due_time')) {
            $task->due_date = "{$request->due_date} {$request->due_time}";
        }

        if ($user->role === 'admin' && $request->has('user_id')) {
            $task->user_id = $request->user_id;
        }

        $task->save();
        $task->load('user:id,name,email,department');

        return response()->json([
            'success' => true,
            'message' => 'Task updated successfully',
            'task' => $task
        ]);
    }

    /**
     * Delete a task
     */
    public function destroy(Request $request, $id)
    {
        $user = $request->user();
        $task = Task::find($id);

        if (!$task) {
            return response()->json(['success' => false, 'message' => 'Task not found'], 404);
        }

        if ($user->role !== 'admin' && $task->user_id !== $user->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $task->delete();

        return response()->json(['success' => true, 'message' => 'Task deleted successfully']);
    }

    /**
     * Mark a task as completed
     */
    public function complete(Request $request, $id)
{
    $user = $request->user();
    $task = Task::findOrFail($id);

    // Update task completion info
    $task->update([
        'status' => 'completed',
        'completed' => true,
        'completed_at' => $request->completed_at ?? now(),
    ]);

    // 🔔 Notify all admins
    $admins = \App\Models\User::where('role', 'admin')->get();

    foreach ($admins as $admin) {
        \App\Models\Notification::create([
            'sender_id' => $user->id,
            'receiver_id' => $admin->id,
            'message' => "{$user->name} has completed the task: {$task->title}",
            'type' => 'task_completion',
            'is_read' => false,
        ]);
    }

    return response()->json([
        'success' => true,
        'message' => 'Task marked as complete and admins notified',
        'task' => $task
    ]);
}

    /**
     * Get statistics
     */
    public function statistics(Request $request)
    {
        $user = $request->user();

        if ($user->role === 'admin') {
            $total = Task::count();
            $completed = Task::where('status', 'completed')->count();
            $pending = Task::where('status', 'pending')->count();
            $inProgress = Task::where('status', 'in-progress')->count();
        } else {
            $total = Task::where('user_id', $user->id)->count();
            $completed = Task::where('user_id', $user->id)->where('status', 'completed')->count();
            $pending = Task::where('user_id', $user->id)->where('status', 'pending')->count();
            $inProgress = Task::where('user_id', $user->id)->where('status', 'in-progress')->count();
        }

        return response()->json([
            'success' => true,
            'statistics' => [
                'total' => $total,
                'completed' => $completed,
                'pending' => $pending,
                'in_progress' => $inProgress
            ]
        ]);
    }

    /**
     * Get all tasks for a specific user (Admin only)
     */
    public function userTasks(Request $request, $userId)
    {
        $user = $request->user();

        if ($user->role !== 'admin') {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Admin access required.'
            ], 403);
        }

        $tasks = Task::where('user_id', $userId)
            ->with('user:id,name,email,department')
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'tasks' => $tasks
        ]);
    }
}
