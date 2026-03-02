# Job Task Workspace

This repository contains two connected projects:
- `taskflow-api`: Laravel REST API for tasks/projects/auth/search
- `search_ui`: Vanilla JavaScript live-search frontend that consumes the API

## Project Structure
- `taskflow-api/` -> backend API (Laravel 12 + Sanctum + Queue + Cache)
- `search_ui/` -> no-framework frontend for live search

## How They Work Together
1. `taskflow-api` exposes authenticated search endpoints:
   - `GET /api/search`
   - `GET /api/search/tasks`
   - `GET /api/search/projects`
2. `search_ui` calls those endpoints in real time as users type.
3. UI sends `Authorization: Bearer <token>` for protected API access.

## Quick Start (End-to-End)
1. Start backend API
```bash
cd taskflow-api
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

2. Create a user and get token (example)
```bash
curl -X POST http://127.0.0.1:8000/api/register \
  -H "Content-Type: application/json" \
  -d '{"name":"Demo User","email":"demo@example.com","password":"secret123","password_confirmation":"secret123"}'
```
Use returned `token` for frontend.

3. Open frontend
- Open `search_ui/index.html` in browser.
- Paste token into `Bearer Token` field.
- Type a query (2+ characters).

## Per-Project Documentation
- API docs: [taskflow-api/README.md](taskflow-api/README.md)
- Search UI docs: [search_ui/README.md](search_ui/README.md)

## Notes
- Current API routes are protected by Sanctum; unauthenticated search requests return authorization errors.
- Ensure backend is reachable at `http://127.0.0.1:8000` (default used by `search_ui/app.js`).
