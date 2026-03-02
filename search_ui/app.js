const API_BASE = "http://127.0.0.1:8000/api";
const MIN_QUERY_LENGTH = 2;
const DEBOUNCE_MS = 320;

const els = {
  form: document.getElementById("search-form"),
  query: document.getElementById("query"),
  type: document.getElementById("type"),
  token: document.getElementById("token"),
  status: document.getElementById("status"),
  resultsList: document.getElementById("results-list")
};

const state = {
  timer: null,
  activeIndex: -1,
  flatResults: [],
  abortController: null,
  lastQuery: "",
  lastType: "all"
};

function debounceSearch() {
  window.clearTimeout(state.timer);
  state.timer = window.setTimeout(runSearch, DEBOUNCE_MS);
}

function setStatus(text, mode = "muted") {
  els.status.textContent = text;
  els.status.className = `status ${mode}`;
}

function escapeHtml(value = "") {
  return value
    .replaceAll("&", "&amp;")
    .replaceAll("<", "&lt;")
    .replaceAll(">", "&gt;")
    .replaceAll('"', "&quot;")
    .replaceAll("'", "&#039;");
}

function escapeRegExp(value = "") {
  return value.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
}

function highlightTerm(text, query) {
  const safeText = escapeHtml(text || "");
  if (!query || query.length < MIN_QUERY_LENGTH) {
    return safeText;
  }

  const regex = new RegExp(`(${escapeRegExp(query)})`, "ig");
  return safeText.replace(regex, "<mark>$1</mark>");
}

function flattenResults(responseResults = {}) {
  const results = [];
  const tasks = Array.isArray(responseResults.tasks) ? responseResults.tasks : [];
  const projects = Array.isArray(responseResults.projects) ? responseResults.projects : [];

  for (const task of tasks) {
    results.push({
      id: task.id,
      kind: "task",
      title: task.title || "Untitled task",
      subtitle: task.description || `Status: ${task.status || "unknown"}`,
      payload: task
    });
  }

  for (const project of projects) {
    results.push({
      id: project.id,
      kind: "project",
      title: project.name || "Untitled project",
      subtitle: `Owner ID: ${project.owner_id ?? "n/a"}`,
      payload: project
    });
  }

  return results;
}

function renderResults(query) {
  els.resultsList.innerHTML = "";

  if (!state.flatResults.length) {
    const li = document.createElement("li");
    li.className = "result-item";
    li.innerHTML = `<div class="result-btn" aria-disabled="true"><p class="result-title">No matches found</p><p class="result-meta">Try a different keyword or type filter.</p></div>`;
    els.resultsList.appendChild(li);
    state.activeIndex = -1;
    return;
  }

  state.flatResults.forEach((item, idx) => {
    const li = document.createElement("li");
    li.className = "result-item";

    const btn = document.createElement("button");
    btn.type = "button";
    btn.className = "result-btn";
    btn.setAttribute("role", "option");
    btn.setAttribute("aria-selected", idx === state.activeIndex ? "true" : "false");
    btn.dataset.index = String(idx);
    btn.innerHTML = `
      <span class="result-type">${item.kind}</span>
      <p class="result-title">${highlightTerm(item.title, query)}</p>
      <p class="result-meta">${highlightTerm(item.subtitle, query)}</p>
    `;

    if (idx === state.activeIndex) {
      btn.classList.add("active");
    }

    btn.addEventListener("mouseenter", () => setActiveIndex(idx));
    btn.addEventListener("click", () => openResult(item));

    li.appendChild(btn);
    els.resultsList.appendChild(li);
  });
}

function setActiveIndex(index) {
  if (!state.flatResults.length) {
    state.activeIndex = -1;
    return;
  }

  const max = state.flatResults.length - 1;
  const next = Math.max(0, Math.min(index, max));
  state.activeIndex = next;

  const nodes = els.resultsList.querySelectorAll(".result-btn");
  nodes.forEach((node, idx) => {
    const active = idx === next;
    node.classList.toggle("active", active);
    node.setAttribute("aria-selected", active ? "true" : "false");
  });

  const activeNode = nodes[next];
  if (activeNode) {
    activeNode.scrollIntoView({ block: "nearest" });
  }
}

function openResult(item) {
  const path = item.kind === "task" ? `/tasks/${item.id}` : `/projects/${item.id}`;
  setStatus(`Selected ${item.kind} #${item.id}. Endpoint: ${path}`, "loading");
}

async function runSearch() {
  const query = els.query.value.trim();
  const type = els.type.value;

  state.lastQuery = query;
  state.lastType = type;

  if (!query) {
    state.flatResults = [];
    renderResults(query);
    setStatus("Start typing to search.", "muted");
    return;
  }

  if (query.length < MIN_QUERY_LENGTH) {
    state.flatResults = [];
    renderResults(query);
    setStatus(`Keep typing (${MIN_QUERY_LENGTH - query.length} more character).`, "muted");
    return;
  }

  if (state.abortController) {
    state.abortController.abort();
  }
  state.abortController = new AbortController();

  setStatus("Searching...", "loading");

  try {
    const token = els.token.value.trim();

    let url = "";
    if (type === "all") {
      url = `${API_BASE}/search?q=${encodeURIComponent(query)}&type=all`;
    } else {
      url = `${API_BASE}/search/${type}?q=${encodeURIComponent(query)}`;
    }

    const response = await fetch(url, {
      method: "GET",
      headers: {
        "Accept": "application/json",
        ...(token ? { "Authorization": `Bearer ${token}` } : {})
      },
      signal: state.abortController.signal
    });

    if (!response.ok) {
      let details = "";
      try {
        const payload = await response.json();
        details = payload.message ? ` ${payload.message}` : "";
      } catch (_err) {
        details = "";
      }
      throw new Error(`HTTP ${response.status}.${details}`);
    }

    const data = await response.json();

    const normalized = type === "all"
      ? flattenResults(data.results)
      : flattenResults({ [type]: data.data || [] });

    state.flatResults = normalized;
    state.activeIndex = normalized.length ? 0 : -1;
    renderResults(query);

    const foundText = normalized.length === 1 ? "1 result" : `${normalized.length} results`;
    setStatus(`${foundText} for "${query}" (${type}).`, normalized.length ? "loading" : "muted");
  } catch (error) {
    if (error.name === "AbortError") {
      return;
    }

    state.flatResults = [];
    renderResults(query);

    if (String(error.message).includes("401")) {
      setStatus("Unauthorized. Provide a valid Sanctum token.", "error");
      return;
    }

    setStatus(`Search failed: ${error.message}`, "error");
  }
}

els.query.addEventListener("input", debounceSearch);
els.type.addEventListener("change", debounceSearch);
els.token.addEventListener("input", debounceSearch);

els.query.addEventListener("keydown", (event) => {
  if (!state.flatResults.length) {
    return;
  }

  if (event.key === "ArrowDown") {
    event.preventDefault();
    setActiveIndex(state.activeIndex + 1);
  }

  if (event.key === "ArrowUp") {
    event.preventDefault();
    setActiveIndex(state.activeIndex - 1);
  }

  if (event.key === "Enter") {
    event.preventDefault();
    if (state.activeIndex >= 0) {
      openResult(state.flatResults[state.activeIndex]);
    }
  }

  if (event.key === "Escape") {
    els.query.value = "";
    state.flatResults = [];
    renderResults("");
    setStatus("Search cleared.", "muted");
  }
});

els.form.addEventListener("submit", (event) => {
  event.preventDefault();
  runSearch();
});
