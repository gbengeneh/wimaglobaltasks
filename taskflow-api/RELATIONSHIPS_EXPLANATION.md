# TaskFlow API - Model Relationships Explanation

This document explains the Eloquent relationships between all models in the TaskFlow API.

## Overview

The TaskFlow API has 5 main models:
1. **User** - Represents application users
2. **Project** - Represents projects owned by users
3. **Task** - Represents tasks within projects
4. **Tag** - Represents tags that can be applied to tasks
5. **Comment** - Represents comments on tasks

---

## User Model Relationships

| Method | Type | Related Model | Description |
|--------|------|---------------|-------------|
| `projects()` | hasMany | Project | Returns all projects owned by the user |
| `tasks()` | belongsToMany | Task | Returns all tasks assigned to the user (via task_user pivot table) |
| `createdTasks()` | hasMany | Task | Returns all tasks created by the user |
| `comments()` | hasMany | Comment | Returns all comments made by the user |

### Usage Examples:

```
php
// Get all projects owned by a user
$user->projects;

// Get all tasks assigned to a user
$user->tasks;

// Get all tasks created by a user
$user->createdTasks;

// Get all comments made by a user
$user->comments;
```

---

## Project Model Relationships

| Method | Type | Related Model | Foreign Key | Description |
|--------|------|---------------|-------------|-------------|
| `owner()` | belongsTo | User | owner_id | Returns the user who owns the project |
| `tasks()` | hasMany | Task | project_id | Returns all tasks in the project |

### Usage Examples:

```
php
// Get the owner of a project
$project->owner;

// Get all tasks in a project
$project->tasks;
```

---

## Task Model Relationships

| Method | Type | Related Model | Foreign Key | Description |
|--------|------|---------------|-------------|-------------|
| `project()` | belongsTo | Project | project_id | Returns the project this task belongs to |
| `creator()` | belongsTo | User | created_by | Returns the user who created the task |
| `assignees()` | belongsToMany | User | task_user | Returns all users assigned to this task |
| `tags()` | belongsToMany | Tag | task_tag | Returns all tags associated with this task |
| `comments()` | hasMany | Comment | task_id | Returns all comments on this task |

### Usage Examples:

```
php
// Get the project a task belongs to
$task->project;

// Get the creator of a task
$task->creator;

// Get all assignees of a task
$task->assignees;

// Get all tags on a task
$task->tags;

// Get all comments on a task
$task->comments;
```

---

## Tag Model Relationships

| Method | Type | Related Model | Description |
|--------|------|---------------|-------------|
| `tasks()` | belongsToMany | Task | Returns all tasks that have this tag |

### Usage Examples:

```
php
// Get all tasks with a specific tag
$tag->tasks;
```

---

## Comment Model Relationships

| Method | Type | Related Model | Foreign Key | Description |
|--------|------|---------------|-------------|-------------|
| `task()` | belongsTo | Task | task_id | Returns the task this comment belongs to |
| `user()` | belongsTo | User | user_id | Returns the user who made the comment |

### Usage Examples:

```
php
// Get the task a comment belongs to
$comment->task;

// Get the user who made a comment
$comment->user;
```

---

## Pivot Tables

### task_user Table
- Used for the many-to-many relationship between **User** and **Task**
- Contains additional pivot field: `assigned_at` (timestamp when user was assigned)

### task_tag Table
- Used for the many-to-many relationship between **Task** and **Tag**
- No additional pivot fields

---

## Database Schema Summary

### Users Table
- id, name, email, password, timestamps

### Projects Table
- id, name, owner_id (FK to users), timestamps

### Tasks Table
- id, project_id (FK to projects), title, description, status, due_date, created_by (FK to users), timestamps

### Tags Table
- id, name, timestamps

### Comments Table
- id, task_id (FK to tasks), user_id (FK to users), comment, timestamps

### task_user Table (Pivot)
- id, task_id (FK), user_id (FK), assigned_at, timestamps

### task_tag Table (Pivot)
- id, task_id (FK), tag_id (FK), timestamps

---

## Example Queries

### Get all tasks for a user with their projects:
```
php
$user = User::with('tasks.project', 'projects')->find($id);
```

### Get all comments on a task with user details:
```
php
$task = Task::with('comments.user')->find($id);
```

### Get all tasks in a project with tags and assignees:
```
php
$project = Project::with('tasks.tags', 'tasks.assignees')->find($id);
```

### Get all tasks with a specific tag:
```
php
$tasks = Task::whereHas('tags', function ($query) use ($tagId) {
    $query->where('tags.id', $tagId);
})->get();
