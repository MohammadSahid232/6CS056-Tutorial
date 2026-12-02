<?php

namespace App\Http\Controllers;

use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TaskController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): View|JsonResponse
    {
        $user = $request->user();
        $query = $user->isAdmin()
            ? Task::with('user')
            : $user->tasks();

        if ($request->filled('search')) {
            $query->where('title', 'like', '%'.$request->search.'%');
        }

        $tasks = $query->latest()->get();

        if ($request->ajax()) {
            return response()->json($tasks, 200);
        }

        return view('tasks.index', compact('tasks'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): View
    {
        return view('tasks.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'status' => 'required|in:pending,in_progress,completed',
            'due_date' => 'nullable|date',
        ]);

        $request->user()->tasks()->create($validated);

        return redirect()
            ->route('tasks.index')
            ->with('success', 'Task created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(Task $task): View|RedirectResponse
    {
        if ($redirect = $this->denyUnlessAuthorized($task, 'view')) {
            return $redirect;
        }

        return view('tasks.show', compact('task'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Task $task): View|RedirectResponse
    {
        if ($redirect = $this->denyUnlessAuthorized($task, 'edit')) {
            return $redirect;
        }

        return view('tasks.edit', compact('task'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Task $task): RedirectResponse
    {
        if ($redirect = $this->denyUnlessAuthorized($task, 'update')) {
            return $redirect;
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'status' => 'required|in:pending,in_progress,completed',
            'due_date' => 'nullable|date',
        ]);

        $task->update($validated);

        return redirect()
            ->route('tasks.index')
            ->with('success', 'Task updated successfully.');
    }

    /**
     * Show the delete confirmation modal partial.
     */
    public function delete(Task $task): View
    {
        Gate::authorize('manage-task', $task);

        return view('tasks.partials.delete-confirmation', compact('task'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Task $task): RedirectResponse|Response
    {
        if ($request->ajax()) {
            Gate::authorize('manage-task', $task);
            $task->delete();

            return response()->noContent();
        }

        if ($redirect = $this->denyUnlessAuthorized($task, 'delete')) {
            return $redirect;
        }

        $task->delete();

        return redirect()
            ->route('tasks.index')
            ->with('success', 'Task deleted successfully.');
    }

    private function denyUnlessAuthorized(Task $task, string $action): ?RedirectResponse
    {
        if (Gate::denies('manage-task', $task)) {
            return redirect()
                ->route('tasks.index')
                ->with('error', "You are not authorized to {$action} this task.");
        }

        return null;
    }
}
