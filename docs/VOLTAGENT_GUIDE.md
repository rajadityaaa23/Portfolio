# VoltAgent Universal Guide — Antigravity & Portfolio

Practical steps for using the globally installed VoltAgent toolchain inside **Antigravity** across any project, and for integrating VoltAgent cleanly alongside this static Next.js portfolio (`rajadityaaa23.dev`) without breaking cPanel deployment.

---

## 1. Installed Global Tools & Configuration

All VoltAgent CLI executables are installed globally under `~/.local/lib` with binaries linked in `~/.local/bin` (on `PATH` via `~/.zshrc` and `~/.zprofile`):

| Package | Version | Command(s) | Purpose |
| :--- | :--- | :--- | :--- |
| `@voltagent/cli` | `0.1.21` | `volt` | Integrate VoltAgent into projects (`init`, `add`, `eval`, `prompts`, `deploy`, `tunnel`, `mcp`) |
| `create-voltagent-app` | `0.2.19` | `create-voltagent-app`, `create-voltagent` | Scaffold new TypeScript VoltAgent apps (`--example <name>`) |
| `@voltagent/docs-mcp` | `2.0.3` | `voltagent-docs-mcp` | Official stdio MCP server exposing VoltAgent docs, examples, and changelogs |

Antigravity global MCP registration (`~/.gemini/config/mcp_config.json`):

```json
"voltagent-docs": {
  "command": "/Users/rajadityaaa23/.local/bin/voltagent-docs-mcp",
  "args": []
}
```

Available `voltagent-docs` MCP tools:
`list_voltagent_docs`, `search_voltagent_docs`, `get_voltagent_doc`, `list_voltagent_examples`, `search_voltagent_examples`, `get_voltagent_example`, `list_voltagent_changelogs`, `search_voltagent_changelogs`, `get_voltagent_changelog`.

---

## 2. How to Use VoltAgent in Antigravity (Any Project)

### Step A — Confirm MCP Is Connected
1. In Antigravity, open **Additional Options (`...`) -> MCP Servers** and verify **`voltagent-docs`** is enabled (reload MCP servers once if starting from an older window).
2. Whenever you ask Antigravity to design or implement an agent, workflow, tool, memory adapter, or guardrail, it can query `voltagent-docs` directly for current VoltAgent APIs and examples.

### Step B — Scaffold a New VoltAgent Project Anywhere
Run from any folder:

```bash
create-voltagent-app my-agent-app
# or from an official example template:
create-voltagent-app my-agent-app --example <name>
```

Add your model provider API key (e.g., `OPENAI_API_KEY` or `GOOGLE_GENERATIVE_AI_API_KEY`) to `.env`, then start development:

```bash
cd my-agent-app
npm run dev
```

### Step C — Use VoltAgent CLI in Existing TypeScript Projects
Inside any Node/TypeScript repo (not pure static/PHP sites):

```bash
volt init                 # Integrate VoltAgent CLI into the project
volt add <agent-slug>     # Add a marketplace agent
volt eval                 # Run dataset evaluations
volt prompts              # Manage prompts
volt tunnel 3141          # Expose a local VoltAgent port via tunnel
volt update               # Update VoltAgent packages interactively
```

### Step D — Example Antigravity Prompts

- *"Use `voltagent-docs` MCP to look up `Memory` with LibSQL + Gemini and scaffold it in a new folder."*
- *"Search `voltagent-docs` examples for Hono streaming and supervisor sub-agents."*
- *"Use `volt` to set up deployment config for my standalone agent service."*

---

## 3. How to Use VoltAgent With `Portfolio-main` (`rajadityaaa23.dev`)

### Architecture Constraint (`output: "export"`)

Keep this repo's deployment boundary intact:

- [next.config.mjs](../next.config.mjs) sets **`output: "export"`** (pure static HTML/assets).
- [build-cpanel.yml](../.github/workflows/build-cpanel.yml) compiles `out/` and publishes static files to `cpanel-deploy` for Apache + PHP 8 hosting on Netigo cPanel.
- Shared cPanel hosting does **not** run a persistent Node.js server (`npm ci` previously hit shared RAM limits).

Because of this, **keep `@voltagent/core` out of `Portfolio-main`'s runtime build (`out/`)** and run live AI agents in a separate companion Node/TypeScript service.

---

### Pattern 1 — Ready-to-Run Companion AI Portfolio Assistant (`agent/`)

An isolated VoltAgent service already lives at [`agent/`](../agent/) inside `Portfolio-main` without altering `output: "export"` or cPanel static builds (`agent/` is excluded from root ESLint, `tsconfig.json`, and `out/`):

- **Entry & Server:** [`agent/src/index.ts`](../agent/src/index.ts) runs `VoltAgent` (`id: "portfolio"`) with LibSQL memory/observability and `honoServer` on port `3141` (`/api/health`, `/ui`, `/doc`, `POST /agents/portfolio/text`, `POST /agents/portfolio/stream`) and CORS configured for `https://rajadityaaa23.dev`.
- **Portfolio Tools:** [`agent/src/tools/portfolio.ts`](../agent/src/tools/portfolio.ts) registers `getPortfolioProfile`, `getPortfolioProjects`, `getPortfolioCertifications`, and `getCodingActivityStats`, reading `https://rajadityaaa23.dev/api/*.php` with automatic fallback to `../public/data/*.json`.

**Run & Test Your `Portfolio-main` Agent Locally (No API Key Needed with Ollama):**

1. `agent/.env` is preconfigured for **local Ollama** (`VOLTAGENT_MODEL=ollama/qwen3:14b-q4_K_M` on port `11434`, no paid API key required). Make sure Ollama is running (`ollama serve` or the Ollama desktop app). You can switch `VOLTAGENT_MODEL` to any local tool-capable model (`ollama/qwen3.5:9b`, `ollama/qwen3.5:27b`, `ollama/qwen3:8b-q4_K_M`) or optionally add `GOOGLE_GENERATIVE_AI_API_KEY` / `OPENAI_API_KEY` if deploying to a cloud host without Ollama.
2. Start the agent server from `Portfolio-main/agent`:
   ```bash
   cd agent
   npm run dev
   ```
3. Inspect Swagger UI at `http://localhost:3141/ui` or test endpoints:
   ```bash
   curl http://localhost:3141/api/health
   curl -X POST http://localhost:3141/agents/portfolio/text \
     -H "Content-Type: application/json" \
     -d '{"input": "Summarize Aditya Raj coding activity and projects"}'
   ```
4. Expose locally to VoltOps / teammates with `volt tunnel 3141` or prepare deployment config inside `agent/` with `npm run volt -- deploy --help`.
5. **(Optional Frontend Wiring)** Call `POST https://<your-agent-host>/agents/portfolio/text` from [kage.html](../public/landing-pages/kage.html) once `agent/` is deployed to a Node/serverless host — keeping `Portfolio-main`'s cPanel site 100% static.

---

### Pattern 2 — Scheduled Intelligence Beside `sync-archive-mirror`

[.github/workflows/sync-archive-mirror.yml](../.github/workflows/sync-archive-mirror.yml) already runs [sync-archive-mirror.mjs](../scripts/sync-archive-mirror.mjs) every 6 hours to mirror GitHub/LeetCode/Codeforces/CodeChef/HackerRank stats into `/api/heatmap.php` and `/api/projects.php`. Any companion VoltAgent digest or evaluation job can read those JSON feeds directly without touching Apache/cPanel load.

---

### Pattern 3 — Daily Antigravity Prompts for `Portfolio-main`

- Always target `Portfolio-main` for live `rajadityaaa23.dev` updates (never the older `Portfolio-main 2` folder).
- Example prompt:
  > *"Create a standalone VoltAgent backend at `~/Downloads/portfolio-agent` without changing `output: 'export'` in `Portfolio-main`. Query `voltagent-docs` MCP first, wire tools reading `rajadityaaa23.dev/data/projects-fallback.json`, `certifications-fallback.json`, and `heatmap-fallback.json`, test `/agents/portfolio/text`, and only add the frontend drawer in `public/landing-pages/kage.html` once the API is verified."*

---

## 4. What to Avoid in `Portfolio-main`

- Do **not** run `volt init` or add `@voltagent/core` into [package.json](../package.json) while deploying statically to Netigo cPanel.
- Do **not** remove `output: "export"` from [next.config.mjs](../next.config.mjs).
- Keep all live portfolio page edits in [kage.html](../public/landing-pages/kage.html) (served by [app/route.ts](../app/route.ts) and copied to `out/index.html` by `npm run build`).

---

## 5. Quick Health Checks

```bash
which volt create-voltagent-app voltagent-docs-mcp
volt --version && create-voltagent-app --version
python3 -m json.tool ~/.gemini/config/mcp_config.json >/dev/null && echo "OK"
```
