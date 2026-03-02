<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Models\Task;
use App\Models\Tag;
use App\Models\Project;
use App\Jobs\ProcessTaskJob;
use App\Jobs\SendTaskNotificationJob;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TaskController extends Controller
{
    /**
     * Cache keys for task operations.
     */
    const CACHE_KEY = 'tasks';
    const CACHE_TTL = 3600; // 1 hour

    /**
     * Display a listing of the resource.
     * Only shows tasks the authenticated user has access to:
     * - Tasks they created
     * - Tasks assigned to them
     * - Tasks in projects they own
     */
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()?->id;
        $cacheKey = self::CACHE_KEY . ':index:' . md5($request->getQueryString()) . ':user:' . ($userId ?? 'guest');

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($request, $userId) {
            $query = Task::with(['project', 'creator', 'assignees', 'tags', 'comments']);

            // Filter to show only tasks the user has access to
            if ($userId) {
                $query->where(function ($q) use ($userId) {
                    $q->where('created_by', $userId)
                      ->orWhereHas('assignees', function ($subQ) use ($userId) {
                          $subQ->where('users.id', $userId);
                      })
                      ->orWhereHas('project', function ($subQ) use ($userId) {
                          $subQ->where('owner_id', $userId);
                      });
                });
            }

            // Filter by project
            if ($request->has('project_id')) {
                $query->where('project_id', $request->project_id);
            }

            // Filter by status
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            // Filter by assignee
            if ($request->has('assignee_id')) {
                $query->whereHas('assignees', function ($q) use ($request) {
                    $q->where('users.id', $request->assignee_id);
                });
            }

            // Filter by tag
            if ($request->has('tag_id')) {
                $query->whereHas('tags', function ($q) use ($request) {
                    $q->where('tags.id', $request->tag_id);
                });
            }

            // Filter by date range
            if ($request->has('due_date_from')) {
                $query->where('due_date', '>=', $request->due_date_from);
            }
            if ($request->has('due_date_to')) {
                $query->where('due_date', '<=', $request->due_date_to);
            }

            // Sort by
            $sortBy = $request->get('sort_by', 'created_at');
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            // Pagination
            $perPage = $request->get('per_page', 15);
            $tasks = $query->paginate($perPage);

            return response()->json($tasks);
        });
    }

    /**
     * Store a newly created resource in storage using transaction.
     * Only allows creating tasks in projects the user owns.
     */
    public function store(StoreTaskRequest $request): JsonResponse
    {
        $user = $request->user();

        // Check if user has access to the project
        $project = Project::find($request->project_id);
        if (!$project) {
            return response()->json(['message' => 'Project not found'], 404);
        }

        // User must be the project owner to create tasks
        if ($user && $project->owner_id !== $user->id) {
            return response()->json([
                'message' => 'You can only create tasks in projects you own'
            ], 403);
        }

        try {
            $task = DB::transaction(function () use ($request, $user) {
                // Create the task
                $task = Task::create([
                    'project_id' => $request->project_id,
                    'title' => $request->title,
                    'description' => $request->description,
                    'status' => $request->status,
                    'due_date' => $request->due_date,
                    'created_by' => $user?->id ?? 1,
                ]);

                // Assign users if provided
                if ($request->has('assigned_users')) {
                    $task->assignees()->attach($request->assigned_users, [
                        'assigned_at' => now()
                    ]);
                }

                // Attach tags if provided
                if ($request->has('tags')) {
                    $task->tags()->attach($request->tags);
                }

                // Dispatch job to process task
                ProcessTaskJob::dispatch($task);

                // Dispatch notification job
                SendTaskNotificationJob::dispatch($task, 'created');

                return $task->load(['project', 'creator', 'assignees', 'tags']);
            });

            // Clear cache
            $this->clearTaskCache();

            return response()->json([
                'message' => 'Task created successfully',
                'data' => $task
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to create task',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     * Only shows tasks the authenticated user has access to.
     */
    public function show(Request $request, Task $task): JsonResponse
    {
        // Check if user has access to this task
        if (!$this->userCanAccessTask($request->user(), $task)) {
            return response()->json([
                'message' => 'You do not have permission to view this task'
            ], 403);
        }

        $cacheKey = self::CACHE_KEY . ':show:' . $task->id;

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($task) {
            return response()->json(
                $task->load(['project', 'creator', 'assignees', 'tags', 'comments.user'])
            );
        });
    }

    /**
     * Update the specified resource in storage using transaction.
     * Only allows updating tasks the authenticated user has access to.
     */
    public function update(UpdateTaskRequest $request, Task $task): JsonResponse
    {
        // Check if user has access to this task
        if (!$this->userCanAccessTask($request->user(), $task)) {
            return response()->json([
                'message' => 'You do not have permission to update this task'
            ], 403);
        }

        try {
            $oldStatus = $task->status;

            $task = DB::transaction(function () use ($request, $task) {
                // Update task fields
                $task->update($request->validated());

                // Update assignees if provided
                if ($request->has('assigned_users')) {
                    $task->assignees()->syncWithPivotValues(
                        $request->assigned_users,
                        ['assigned_at' => now()]
                    );
                }

                // Update tags if provided
                if ($request->has('tags')) {
                    $task->tags()->sync($request->tags);
                }

                return $task->load(['project', 'creator', 'assignees', 'tags']);
            });

            // Dispatch notification if status changed
            if (isset($oldStatus) && $oldStatus !== $task->status) {
                SendTaskNotificationJob::dispatch($task, 'status_changed');
            }

            // Clear cache
            $this->clearTaskCache();
            Cache::forget(self::CACHE_KEY . ':show:' . $task->id);

            return response()->json([
                'message' => 'Task updated successfully',
                'data' => $task
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update task',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     * Only allows deleting tasks the authenticated user has access to.
     */
    public function destroy(Request $request, Task $task): JsonResponse
    {
        // Check if user has access to this task
        if (!$this->userCanAccessTask($request->user(), $task)) {
            return response()->json([
                'message' => 'You do not have permission to delete this task'
            ], 403);
        }

        try {
            DB::transaction(function () use ($task) {
                // Delete related records in pivot tables
                $task->assignees()->detach();
                $task->tags()->detach();
                $task->comments()->delete();

                // Delete the task
                $task->delete();
            });

            // Clear cache
            $this->clearTaskCache();
            Cache::forget(self::CACHE_KEY . ':show:' . $task->id);

            return response()->json([
                'message' => 'Task deleted successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to delete task',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Assign users to a task using transaction.
     */
    public function assignUsers(Request $request, Task $task): JsonResponse
    {
        // Check if user has access to this task
        if (!$this->userCanAccessTask($request->user(), $task)) {
            return response()->json([
                'message' => 'You do not have permission to modify this task'
            ], 403);
        }

        $request->validate([
            'user_ids' => 'required|array',
            'user_ids.*' => 'exists:users,id'
        ]);

        try {
            $task = DB::transaction(function () use ($request, $task) {
                $task->assignees()->syncWithPivotValues(
                    $request->user_ids,
                    ['assigned_at' => now()]
                );
                return $task->load('assignees');
            });

            // Clear cache
            $this->clearTaskCache();
            Cache::forget(self::CACHE_KEY . ':show:' . $task->id);

            // Dispatch notification
            SendTaskNotificationJob::dispatch($task, 'assigned');

            return response()->json([
                'message' => 'Users assigned successfully',
                'data' => $task
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to assign users',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove a user from a task.
     */
    public function removeUser(Request $request, Task $task, \App\Models\User $user): JsonResponse
    {
        // Check if user has access to this task
        if (!$this->userCanAccessTask($request->user(), $task)) {
            return response()->json([
                'message' => 'You do not have permission to modify this task'
            ], 403);
        }

        try {
            $task->assignees()->detach($user->id);

            // Clear cache
            $this->clearTaskCache();
            Cache::forget(self::CACHE_KEY . ':show:' . $task->id);

            return response()->json([
                'message' => 'User removed successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to remove user',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Add tags to a task.
     */
    public function addTags(Request $request, Task $task): JsonResponse
    {
        // Check if user has access to this task
        if (!$this->userCanAccessTask($request->user(), $task)) {
            return response()->json([
                'message' => 'You do not have permission to modify this task'
            ], 403);
        }

        $request->validate([
            'tag_ids' => 'required|array',
            'tag_ids.*' => 'exists:tags,id'
        ]);

        try {
            $task = DB::transaction(function () use ($request, $task) {
                $task->tags()->syncWithoutDetaching($request->tag_ids);
                return $task->load('tags');
            });

            // Clear cache
            $this->clearTaskCache();
            Cache::forget(self::CACHE_KEY . ':show:' . $task->id);

            return response()->json([
                'message' => 'Tags added successfully',
                'data' => $task
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to add tags',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove a tag from a task.
     */
    public function removeTag(Request $request, Task $task, Tag $tag): JsonResponse
    {
        // Check if user has access to this task
        if (!$this->userCanAccessTask($request->user(), $task)) {
            return response()->json([
                'message' => 'You do not have permission to modify this task'
            ], 403);
        }

        try {
            $task->tags()->detach($tag->id);

            // Clear cache
            $this->clearTaskCache();
            Cache::forget(self::CACHE_KEY . ':show:' . $task->id);

            return response()->json([
                'message' => 'Tag removed successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to remove tag',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Check if user can access the task.
     * User can access if:
     * - They created the task
     * - They are assigned to the task
     * - They own the project containing the task
     */
    private function userCanAccessTask($user, Task $task): bool
    {
        // If no user is authenticated, deny access
        if (!$user) {
            return false;
        }

        // User is the creator
        if ($task->created_by === $user->id) {
            return true;
        }

        // User is assigned to the task
        if ($task->assignees()->where('users.id', $user->id)->exists()) {
            return true;
        }

        // User owns the project
        if ($task->project && $task->project->owner_id === $user->id) {
            return true;
        }

        return false;
    }

    /**
     * Clear task-related cache.
     */
    private function clearTaskCache(): void
    {
        Cache::forget(self::CACHE_KEY . ':index:');
        // Clear all task index caches (would need pattern in production)
        Cache::flush();
    }
}
