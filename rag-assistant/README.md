# Travela RAG Assistant (`rag-assistant/`)

[![PHP Laravel CI](https://github.com/DoDucDat642004/travela-platform/actions/workflows/ci.yml/badge.svg)](https://github.com/DoDucDat642004/travela-platform/actions/workflows/ci.yml)

Local retrieval-augmented generation (RAG) travel microservice bundled inside **[travela-platform](../README.md)**, built with **FastAPI**, **Ollama**, **LangChain**, **ChromaDB**, **SentenceTransformers**, versioned TTL caching, and schema-verified **MySQL** (`tbl_tours`) catalog synchronization.

## Architecture & Runtime Design

- **`main.py` — Thread-Safe Lazy Runtime & Schema-Verified `tbl_tours` Sync**:
  - Defers heavy HuggingFace embedding (`sentence-transformers/all-MiniLM-L6-v2`), ChromaDB, and Ollama (`llama3.2`) initialization behind a thread-locked `get_runtime()` singleton so imports and unit tests stay fast and offline-safe.
  - Queries the exact 14-column `tbl_tours` catalog defined in Travela (`TRAVELA_TOUR_COLUMNS`, filtering active listings via `WHERE availability = 1 AND endDate >= CURDATE()`), upserts into Chroma using deterministic IDs (`mysql-tour-<tourId>`), and increments `sync_generation` so cached answers invalidate automatically when catalog data changes.
- **`app.py` — Versioned API v1 & Non-Blocking FastAPI Service**:
  - Exposes `GET /health` and `POST /chat` (`api_version: "1"`), offloads synchronous vector search and Ollama generation via `asyncio.to_thread`, enforces `1..2000` character query bounds (`HTTP 422` on empty/whitespace/oversized payloads), and caches responses under `v1:<model>:<threshold>:<sync_gen>:<query>` with configurable `CACHE_TTL_SECONDS` (`3600`s default).
- **`index.html` / `chatbot.html` / `chatbot.js` — Embeddable Web Widget**:
  - Resolves API origins dynamically from `window.CHATBOT_API_BASE` or `window.location.origin` (zero hardcoded tunnel URLs) and renders both user and LLM messages strictly via `textContent` (`white-space: pre-line`) to prevent DOM XSS.

## Environment Variables (`.env.example`)

| Variable | Default | Description |
| --- | --- | --- |
| `OLLAMA_MODEL` | `llama3.2` | Local Ollama model tag used for answer generation |
| `EMBEDDING_MODEL` | `sentence-transformers/all-MiniLM-L6-v2` | SentenceTransformers embedding model for Chroma |
| `DATA_PATH` / `DB_DIR` | `data.txt` / `db` | Seed knowledge text file and gitignored Chroma persistence directory |
| `SIMILARITY_THRESHOLD` | `0.8` | Maximum L2 distance threshold for retrieved context chunks |
| `CACHE_TTL_SECONDS` | `3600` | Response cache expiration window in seconds |
| `CORS_ALLOW_ORIGINS` | *(localhost:8000)* | Comma-separated explicit allowed origins (such as the Travela web origin) |
| `MYSQL_HOST` / `MYSQL_PORT` / `MYSQL_USER` / `MYSQL_PASSWORD` / `MYSQL_DATABASE` | `localhost:3306` / `travela` | Travela MySQL `tbl_tours` synchronization settings |

## HTTP API Contract (v1)

- `GET /health` — Returns `{"status": "ok", "api_version": "1", "ollama_model": "llama3.2", "sync_generation": 0}`.
- `GET /` — Demo travel page embedding the floating chatbot widget (`chatbot.html`, `chatbot.js`, `style.css`).
- `POST /chat` — Request body: `{"query": "Gợi ý tour Đà Nẵng 3 ngày"}` (`1..2000` non-whitespace chars). Returns `{"api_version": "1", "response": "...", "cached": false, "elapsed_seconds": 0.42}`.

## Travela Platform Integration

1. Point `MYSQL_HOST`, `MYSQL_PORT`, `MYSQL_DATABASE` (`travela`), `MYSQL_USER`, and `MYSQL_PASSWORD` at the Travela MySQL instance (`tbl_tours`) and invoke `update_vector_db_from_mysql()` on startup or schedule to index active tours (`mysql-tour-<tourId>`).
2. Add the Laravel web origin (`localhost:8000` or your HTTPS domain) to `CORS_ALLOW_ORIGINS` and run this service on a dedicated port (`uvicorn app:app --host 127.0.0.1 --port 8001`).
3. Set `window.CHATBOT_API_BASE` to the RAG service base origin before loading `chatbot.js` inside Travela Blade templates so widget requests route to the RAG microservice.

## Setup, Run & Automated Tests

Use Python 3.11 and a fresh virtual environment. The assistant now imports the LangChain 1.x integration packages directly. Back up any existing Chroma directory before opening it with a newer client. For a clean trial, point DB_DIR to a separate empty directory. The catalog test uses a temporary store and deterministic embeddings, so it needs neither a model download nor a running Ollama server.

```bash
git clone https://github.com/DoDucDat642004/travela-platform.git
cd travela-platform/rag-assistant
python3 -m venv .venv
source .venv/bin/activate
pip install -r requirements.txt
cp .env.example .env

# Run the 9-test offline security, API v1, tbl_tours schema, Chroma sync, and DOM XSS suite
pytest -q

# Pull your local Ollama model and launch the API
ollama pull llama3.2
uvicorn app:app --host 127.0.0.1 --port 8001
```

Automated linting and the **9/9** test suite run in the `rag-assistant-tests` job of [`../.github/workflows/ci.yml`](../.github/workflows/ci.yml).
