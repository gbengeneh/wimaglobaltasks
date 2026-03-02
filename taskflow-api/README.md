# TaskFlow API

TaskFlow API is a Laravel 12 REST API for project and task management with token auth, filtering/search, caching, and queued task jobs.

## Tech Stack
- PHP 8.2+
- Laravel 12
- Laravel Sanctum (API tokens)
- MySQL (configured in current `.env`)
- Redis (configured in current `.env` for cache, session, queue)
- Node.js + npm (for Vite assets if needed)

## Implemented Features
- Authentication: register, login, logout, current user
- Project CRUD with owner-based authorization
- Task CRUD with access control (creator, assignee, or project owner)
- Task assignee and tag management endpoints
- Search endpoints for tasks/projects with filters
- Queue jobs:
  - `ProcessTaskJob`
  - `SendTaskNotificationJob`
- Caching on index/show/search operations with invalidation on writes
- Validation via FormRequest classes for tasks/projects
- Transaction-wrapped create/update/delete logic in controllers

## Setup
1. Install dependencies:
```bash
composer install
npm install
```
2. Create environment file and app key:
```bash
cp .env.example .env
php artisan key:generate
```
3. Configure database and redis in `.env`.
4. Run migrations:
```bash
php artisan migrate
```
5. Start development services:
```bash
composer run dev
```

If you want API only (without Vite/log watcher), use:
```bash
php artisan serve
php artisan queue:work
```

## Authentication
All protected routes require:
```http
Authorization: Bearer <token>
```

### Public routes
- `POST /api/register`
- `POST /api/login`

### Protected routes (`auth:sanctum`)
- `POST /api/logout`
- `GET /api/user`
- `apiResource /api/projects`
- `apiResource /api/tasks`
- `POST /api/tasks/{task}/assignees`
- `DELETE /api/tasks/{task}/assignees/{user}`
- `POST /api/tasks/{task}/tags`
- `DELETE /api/tasks/{task}/tags/{tag}`
- `GET /api/search`
- `GET /api/search/tasks`
- `GET /api/search/projects`

## Key Request Shapes
### Register
```json
{
  "name": "Jane Doe",
  "email": "jane@example.com",
  "password": "secret123",
  "password_confirmation": "secret123"
}
```

### Create Project
```json
{
  "name": "Q1 Product Roadmap",
  "owner_id": 1
}
```
Note: `owner_id` is currently required by validation, but controller logic always sets owner to the authenticated user.

### Create Task
```json
{
  "project_id": 1,
  "title": "Draft sprint plan",
  "description": "Prepare backlog and milestones",
  "status": "pending",
  "due_date": "2026-03-10",
  "assigned_users": [2, 3],
  "tags": [1, 4]
}
```

Valid task statuses:
- `pending`
- `in_progress`
- `completed`
- `cancelled`

## Search Filters
### `GET /api/search`
- `q` (required)
- `type`: `tasks`, `projects`, or `all`

### `GET /api/search/tasks`
- `q`, `status`, `project_id`, `assignee_id`, `tag_id`
- `due_date_from`, `due_date_to`, `created_by`
- `sort_by`, `sort_order`, `per_page`

### `GET /api/search/projects`
- `q`, `owner_id`
- `sort_by`, `sort_order`, `per_page`

## Task Access Algorithm
The API decides task visibility/permission with this logic:

```mermaid
flowchart TD
    A[Request Task Operation] --> B{Authenticated?}
    B -- No --> X[Reject 403/401]
    B -- Yes --> C{User is task creator?}
    C -- Yes --> ALLOW[Allow]
    C -- No --> D{User assigned to task?}
    D -- Yes --> ALLOW
    D -- No --> E{User owns the task project?}
    E -- Yes --> ALLOW
    E -- No --> DENY[Reject 403]
```

## Database Relationship Diagram

```mermaid
erDiagram
    USERS ||--o{ PROJECTS : owns
    USERS ||--o{ TASKS : creates
    USERS ||--o{ COMMENTS : writes

    PROJECTS ||--o{ TASKS : contains
    TASKS ||--o{ COMMENTS : has

    TASKS ||--o{ TASK_USER : assigned_to
    USERS ||--o{ TASK_USER : receives

    TASKS ||--o{ TASK_TAG : labeled_with
    TAGS ||--o{ TASK_TAG : maps
```

## Notes About Current Schema Files
- The model/controller logic expects fields like `projects.name`, `projects.owner_id`, `tasks.title`, `tasks.project_id`, `tasks.created_by`, etc.
- Some migration files currently contain scaffold-only columns (`id`, `timestamps`).
- Keep migrations aligned with model fillables/relationships before deploying to production.

## Running Tests
```bash
php artisan test
```

## Useful Commands
```bash
php artisan route:list
php artisan queue:work
php artisan optimize:clear
```
