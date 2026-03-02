<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\Project;
use App\Models\User;
use App\Models\Tag;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class SearchController extends Controller
{
    /**
     * Cache TTL for search results.
     */
    const CACHE_TTL = 1800; // 30 minutes

    /**
     * General search across tasks and projects.
     * Only shows results the authenticated user has access to.
     */
    public function search(Request $request): JsonResponse
    {
        $request->validate([
            'q' => 'required|string|min:2|max:100',
            'type' => 'nullable|in:tasks,projects,all',
        ]);

        $userId = $request->user()?->id;
        $query = $request->get('q', '');
        $type = $request->get('type', 'all');

        $results = [];

        if ($type === 'all' || $type === 'tasks') {
            $cacheKey = 'search:tasks:' . md5($query) . ':user:' . ($userId ?? 'guest');
            $results['tasks'] = Cache::remember($cacheKey, self::CACHE_TTL, function () use ($query, $userId) {
                $taskQuery = Task::where(function ($q) use ($query) {
                    $q->where('title', 'like', "%{$query}%")
                        ->orWhere('description', 'like', "%{$query}%");
                });

                // Filter by user access
                if ($userId) {
                    $taskQuery->where(function ($q) use ($userId) {
                        $q->where('created_by', $userId)
                            ->orWhereHas('assignees', function ($subQ) use ($userId) {
                                $subQ->where('users.id', $userId);
                            })
                            ->orWhereHas('project', function ($subQ) use ($userId) {
                                $subQ->where('owner_id', $userId);
                            });
                    });
                }

                return $taskQuery->with(['project', 'assignees', 'tags'])
                    ->limit(10)
                    ->get();
            });
        }

        if ($type === 'all' || $type === 'projects') {
            $cacheKey = 'search:projects:' . md5($query) . ':user:' . ($userId ?? 'guest');
            $results['projects'] = Cache::remember($cacheKey, self::CACHE_TTL, function () use ($query, $userId) {
                $projectQuery = Project::where('name', 'like', "%{$query}%");

                // Filter to only show projects the user owns
                if ($userId) {
                    $projectQuery->where('owner_id', $userId);
                }

                return $projectQuery->with(['owner', 'tasks'])
                    ->limit(10)
                    ->get();
            });
        }

        return response()->json([
            'query' => $query,
            'results' => $results
        ]);
    }

    /**
     * Advanced search for tasks with multiple filters.
     * Only shows results the authenticated user has access to.
     */
    public function searchTasks(Request $request): JsonResponse
    {
        $request->validate([
            'q' => 'nullable|string|max:100',
            'status' => 'nullable|in:pending,in_progress,completed,cancelled',
            'project_id' => 'nullable|exists:projects,id',
            'assignee_id' => 'nullable|exists:users,id',
            'tag_id' => 'nullable|exists:tags,id',
            'due_date_from' => 'nullable|date',
            'due_date_to' => 'nullable|date',
            'created_by' => 'nullable|exists:users,id',
            'sort_by' => 'nullable|in:title,created_at,due_date,status',
            'sort_order' => 'nullable|in:asc,desc',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $userId = $request->user()?->id;

        // Build cache key based on all filter parameters
        $cacheKey = 'search:tasks:advanced:' . md5(serialize($request->all())) . ':user:' . ($userId ?? 'guest');

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($request, $userId) {
            $query = Task::with(['project', 'creator', 'assignees', 'tags', 'comments']);

            // Filter by user access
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

            // Text search
            if ($request->has('q')) {
                $query->where(function ($q) use ($request) {
                    $q->where('title', 'like', "%{$request->q}%")
                        ->orWhere('description', 'like', "%{$request->q}%");
                });
            }

            // Filter by status
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            // Filter by project
            if ($request->has('project_id')) {
                $query->where('project_id', $request->project_id);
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

            // Filter by creator
            if ($request->has('created_by')) {
                $query->where('created_by', $request->created_by);
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'created_at');
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            // Pagination
            $perPage = $request->get('per_page', 15);
            $results = $query->paginate($perPage);

            return response()->json($results);
        });
    }

    /**
     * Advanced search for projects with multiple filters.
     * Only shows results the authenticated user owns.
     */
    public function searchProjects(Request $request): JsonResponse
    {
        $request->validate([
            'q' => 'nullable|string|max:100',
            'owner_id' => 'nullable|exists:users,id',
            'sort_by' => 'nullable|in:name,created_at',
            'sort_order' => 'nullable|in:asc,desc',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $userId = $request->user()?->id;

        // Build cache key based on all filter parameters
        $cacheKey = 'search:projects:advanced:' . md5(serialize($request->all())) . ':user:' . ($userId ?? 'guest');

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($request, $userId) {
            $query = Project::with(['owner', 'tasks']);

            // Filter to only show projects the user owns
            if ($userId) {
                $query->where('owner_id', $userId);
            }

            // Text search
            if ($request->has('q')) {
                $query->where('name', 'like', "%{$request->q}%");
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'created_at');
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            // Pagination
            $perPage = $request->get('per_page', 15);
            $results = $query->paginate($perPage);

            return response()->json($results);
        });
    }
}
