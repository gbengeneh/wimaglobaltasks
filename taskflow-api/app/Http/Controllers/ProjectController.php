<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ProjectController extends Controller
{
    /**
     * Cache keys for project operations.
     */
    const CACHE_KEY = 'projects';
    const CACHE_TTL = 3600; // 1 hour

    /**
     * Display a listing of the resource.
     * Only shows projects the authenticated user owns.
     */
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()?->id;
        $cacheKey = self::CACHE_KEY . ':index:' . md5($request->getQueryString()) . ':user:' . ($userId ?? 'guest');

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($request, $userId) {
            $query = Project::with(['owner', 'tasks']);

            // Filter to show only projects the user owns
            if ($userId) {
                $query->where('owner_id', $userId);
            }

            // Filter by owner (if explicitly provided)
            if ($request->has('owner_id') && $userId) {
                $query->where('owner_id', $request->owner_id);
            }

            // Sort by
            $sortBy = $request->get('sort_by', 'created_at');
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            // Pagination
            $perPage = $request->get('per_page', 15);
            $projects = $query->paginate($perPage);

            return response()->json($projects);
        });
    }

    /**
     * Store a newly created resource in storage using transaction.
     * Automatically assigns the authenticated user as the project owner.
     */
    public function store(StoreProjectRequest $request): JsonResponse
    {
        $user = $request->user();

        // Require authentication to create a project
        if (!$user) {
            return response()->json([
                'message' => 'Authentication required to create a project'
            ], 401);
        }

        try {
            $project = DB::transaction(function () use ($request, $user) {
                return Project::create([
                    'name' => $request->name,
                    'owner_id' => $user->id, // Always use authenticated user as owner
                ]);
            });

            // Clear cache
            $this->clearProjectCache();

            return response()->json([
                'message' => 'Project created successfully',
                'data' => $project->load(['owner', 'tasks'])
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to create project',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     * Only shows projects the authenticated user owns.
     */
    public function show(Request $request, Project $project): JsonResponse
    {
        // Check if user owns this project
        if (!$this->userCanAccessProject($request->user(), $project)) {
            return response()->json([
                'message' => 'You do not have permission to view this project'
            ], 403);
        }

        $cacheKey = self::CACHE_KEY . ':show:' . $project->id;

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($project) {
            return response()->json(
                $project->load(['owner', 'tasks.assignees', 'tasks.tags'])
            );
        });
    }

    /**
     * Update the specified resource in storage using transaction.
     * Only allows updating projects the authenticated user owns.
     */
    public function update(UpdateProjectRequest $request, Project $project): JsonResponse
    {
        // Check if user owns this project
        if (!$this->userCanAccessProject($request->user(), $project)) {
            return response()->json([
                'message' => 'You do not have permission to update this project'
            ], 403);
        }

        try {
            $project = DB::transaction(function () use ($request, $project) {
                // Only allow updating name, not owner_id (security)
                $project->update([
                    'name' => $request->name,
                ]);
                return $project;
            });

            // Clear cache
            $this->clearProjectCache();
            Cache::forget(self::CACHE_KEY . ':show:' . $project->id);

            return response()->json([
                'message' => 'Project updated successfully',
                'data' => $project->load(['owner', 'tasks'])
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update project',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     * Only allows deleting projects the authenticated user owns.
     */
    public function destroy(Request $request, Project $project): JsonResponse
    {
        // Check if user owns this project
        if (!$this->userCanAccessProject($request->user(), $project)) {
            return response()->json([
                'message' => 'You do not have permission to delete this project'
            ], 403);
        }

        try {
            DB::transaction(function () use ($project) {
                // Delete all tasks in the project first
                foreach ($project->tasks as $task) {
                    $task->assignees()->detach();
                    $task->tags()->detach();
                    $task->comments()->delete();
                    $task->delete();
                }

                // Delete the project
                $project->delete();
            });

            // Clear cache
            $this->clearProjectCache();
            Cache::forget(self::CACHE_KEY . ':show:' . $project->id);

            return response()->json([
                'message' => 'Project deleted successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to delete project',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Check if user can access the project.
     * User can access if they own the project.
     */
    private function userCanAccessProject($user, Project $project): bool
    {
        // If no user is authenticated, deny access
        if (!$user) {
            return false;
        }

        // User must be the project owner
        return $project->owner_id === $user->id;
    }

    /**
     * Clear project-related cache.
     */
    private function clearProjectCache(): void
    {
        Cache::forget(self::CACHE_KEY . ':index:');
        Cache::flush();
    }
}
