<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\AuthController;
use Illuminate\Http\Request;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group.
|
*/

// Auth routes (public)
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Protected routes (require authentication)
Route::middleware('auth:sanctum')->group(function () {
    // Auth
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    // Project Routes - only accessible to authenticated users
    Route::apiResource('projects', ProjectController::class);

    // Task Routes - only accessible to authenticated users
    Route::apiResource('tasks', TaskController::class);

    // Task assignment routes
    Route::post('tasks/{task}/assignees', [TaskController::class, 'assignUsers']);
    Route::delete('tasks/{task}/assignees/{user}', [TaskController::class, 'removeUser']);

    // Task tags routes
    Route::post('tasks/{task}/tags', [TaskController::class, 'addTags']);
    Route::delete('tasks/{task}/tags/{tag}', [TaskController::class, 'removeTag']);

    // Search Routes - only accessible to authenticated users
    Route::get('search', [SearchController::class, 'search']);
    Route::get('search/tasks', [SearchController::class, 'searchTasks']);
    Route::get('search/projects', [SearchController::class, 'searchProjects']);
});
