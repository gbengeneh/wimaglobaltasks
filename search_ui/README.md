# Search UI (Vanilla JS)

This folder contains a no-framework live-search UI for TaskFlow API.

## Files
- `index.html`: structure and controls
- `styles.css`: visual design and responsive behavior
- `app.js`: debouncing, API calls, highlighting, keyboard navigation, states

## Run
1. Start API (`taskflow-api`):
   - `php artisan serve`
2. Open this folder's `index.html` in a browser.
3. Paste a Sanctum bearer token in the token field.
4. Type at least 2 characters.

## API Endpoints Used
- `GET /api/search?q={query}&type=all`
- `GET /api/search/tasks?q={query}`
- `GET /api/search/projects?q={query}`

## Included Behaviors
- Debounced input (`320ms`)
- Highlight matched terms (`<mark>`)
- Keyboard navigation (`ArrowUp`, `ArrowDown`, `Enter`, `Escape`)
- Empty/loading/error states
- Dynamic list rendering from API responses
