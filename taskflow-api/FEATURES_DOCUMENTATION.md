# TaskFlow API - Features Documentation

This document explains all implemented features in the TaskFlow API.

## Overview

The TaskFlow API is a Laravel-based RESTful API for managing tasks and projects with the following features:

- FormRequest Validation
- Transaction Controller
- Queue Jobs
- Search Endpoints
- Caching
- User Authentication & Authorization

---

## Authentication

### Endpoints

| Method | Endpoint | Description | Auth Required |
|--------|----------|-------------|---------------|
| POST | `/api/register` | Register a new user | No |
| POST | `/api/login` | Login and get token | No |
| POST | `/api/logout` | Logout (revoke token) | Yes |
| GET | `/api/user` | Get current user info | Yes |

### Authentication Flow

1. **Register**: POST to `/api/register` with `name`, `email`, `password`, `password_confirmation`
2. **Login**: POST to `/api/login` with `email`, `password`
3. **Use Token**: Include `Authorization: Bearer {token}` header in subsequent requests
4. **Logout**: POST to `/api/logout` to revoke the current token

---

## Projects

### Endpoints

All project endpoints require authentication (`auth:sanctum` middleware).

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/projects` | List all projects (only user's projects) |
| POST | `/api/projects` | Create a new project |
| GET | `/api/projects/{id}` | Get a specific project |
| PUT/PATCH | `/api/projects/{id}` | Update a project |
| DELETE | `/api/projects/{id}` | Delete a project |

### Access Control

- Users can only see projects they own
- Users can only create projects (they become the owner)
- Users can only update/delete their own projects

### Example Request

```
bash
# Create a project
curl -X POST http://localhost:8000/api/projects \
  -H "Authorization: Bearer {token}" \
  -H "Content-Type: application/json" \
  -d '{"name": "My Project"}'
```

---

## Tasks

### Endpoints

All task endpoints require authentication (`auth:sanctum` middleware).

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/tasks` | List all accessible tasks |
| POST | `/api/tasks` | Create a new task |
| GET | `/api/tasks/{id}` | Get a specific task |
| PUT/PATCH | `/api/tasks/{id}` | Update a task |
| DELETE | `/api/tasks/{id}` | Delete a task |
| POST | `/api/tasks/{task}/assignees` | Assign users to task |
| DELETE | `/api/tasks/{task}/assignees/{user}` | Remove user from task |
| POST | `/api/tasks/{task}/tags` | Add tags to task |
| DELETE | `/api/tasks/{task}/tags/{tag}` | Remove tag from task |

### Access Control

Users can access tasks where they are:
- The task creator
- Assigned to the task
- The owner of the project containing the task

### Task Creation

When creating a task, the user must be the owner of the project:

```
bash
curl -X POST http://localhost:8000/api/tasks \
  -H "Authorization: Bearer {token}" \
  -H "Content-Type: application/json" \
  -d '{
    "project_id": 1,
    "title": "Task Title",
    "description": "Task Description",
    "status": "pending",
    "due_date": "2024-12-31"
  }'
```

### Available Task Statuses

- `pending`
- `in_progress`
- `completed`
- `cancelled`

---

## Search

### Endpoints

All search endpoints require authentication (`auth:sanctum` middleware).

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/search` | General search |
| GET | `/api/search/tasks` | Advanced task search |
| GET | `/api/search/projects` | Advanced project search |

### General Search

Search across tasks and projects:

```
GET /api/search?q=keyword&type=all|tasks|projects
```

### Advanced Task Search

```
GET /api/search/tasks?status=pending&project_id=1
```

**Parameters:**
- `q` - Text search in title/description
- `status` - Filter by status
- `project_id` - Filter by project
- `assignee_id` - Filter by assignee
- `tag_id` - Filter by tag
- `due_date_from` - Filter by due date (from)
- `due_date_to` - Filter by due date (to)
- `sort_by` - Sort field (title, created_at, due_date, status)
- `sort_order` - Sort order (asc, desc)
- `per_page` - Results per page

### Advanced Project Search

```
GET /api/search/projects?q=projectname
```

**Parameters:**
- `q` - Text search in name
- `sort_by` - Sort field (name, created_at)
- `sort_order` - Sort order (asc, desc)
- `per_page` - Results per page

---

## Queue Jobs

### ProcessTaskJob

Handles background processing of tasks.

```
php
ProcessTaskJob::dispatch($task);
```

**Configuration:**
- Retry: 3 times
- Backoff: Exponential (60 seconds)

### SendTaskNotificationJob

Sends notifications for task events.

```
php
SendTaskNotificationJob::dispatch($task, 'created');
// or
SendTaskNotificationJob::dispatch($task, 'status_changed');
SendTaskNotificationJob::dispatch($task, 'assigned');
```

**Configuration:**
- Retry: 5 times
- Backoff: Linear (30 seconds)

---

## Caching

### Cache Configuration

- **Default Store**: Database
- **Task Cache TTL**: 1 hour (3600 seconds)
- **Search Cache TTL**: 30 minutes (1800 seconds)

### Cached Operations

1. **Task List**: Cached with user-specific key
2. **Project List**: Cached with user-specific key
3. **Task Show**: Individual task details
4. **Project Show**: Individual project details
5. **Search Results**: Cached with user-specific key

### Cache Invalidation

Cache is automatically cleared when:
- A task is created, updated, or deleted
- A project is created, updated, or deleted

---

## FormRequest Validation

### Task Requests

**StoreTaskRequest**
```
php
- project_id: required|exists:projects,id
- title: required|string|max:255
- description: nullable|string
- status: required|in:pending,in_progress,completed,cancelled
- due_date: nullable|date
- assigned_users: nullable|array
- tags: nullable|array
```

**UpdateTaskRequest**
```
php
- title: sometimes|string|max:255
- description: nullable|string
- status: sometimes|in:pending,in_progress,completed,cancelled
- due_date: nullable|date
- assigned_users: nullable|array
- tags: nullable|array
```

### Project Requests

**StoreProjectRequest**
```
php
- name: required|string|max:255
```

**UpdateProjectRequest**
```
php
- name: sometimes|string|max:255
```

---

## Transaction Controller

All create, update, and delete operations use database transactions:

```
php
try {
    $task = DB::transaction(function () use ($request) {
        // Perform multiple operations
        $task = Task::create([...]);
        $task->assignees()->attach([...]);
        $task->tags()->attach([...]);
        
        return $task;
    });
    
    // Clear cache on success
    $this->clearTaskCache();
    
    return response()->json([...]);
} catch (\Exception $e) {
    // Transaction automatically rolls back
    return response()->json([...], 500);
}
```

---

## Model Relationships

### User
- `projects()` - Projects owned by user
- `tasks()` - Tasks assigned to user
- `createdTasks()` - Tasks created by user
- `comments()` - Comments made by user

### Project
- `owner()` - User who owns the project
- `tasks()` - Tasks in the project

### Task
- `project()` - Project containing the task
- `creator()` - User who created the task
- `assignees()` - Users assigned to the task
- `tags()` - Tags on the task
- `comments()` - Comments on the task

### Tag
- `tasks()` - Tasks with this tag

### Comment
- `task()` - Task this comment belongs to
- `user()` - User who made the comment

---

## Error Responses

### 401 Unauthorized
```
json
{
  "message": "Authentication required to create a project"
}
```

### 403 Forbidden
```
json
{
  "message": "You do not have permission to view this task"
}
```

### 404 Not Found
```
json
{
  "message": "Project not found"
}
```

### 500 Server Error
```
json
{
  "message": "Failed to create task",
  "error": "Error message here"
}
