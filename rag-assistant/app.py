"""FastAPI server for the local Ollama + Chroma travel chatbot."""

from __future__ import annotations

import asyncio
import os
from pathlib import Path
from time import monotonic, perf_counter

try:
    from diskcache import Cache
except ModuleNotFoundError:  # pragma: no cover - lightweight fallback when diskcache is absent
    class Cache:  # type: ignore[no-redef]
        def __init__(self, _directory: str) -> None:
            self._store: dict[str, tuple[float, object]] = {}

        def get(self, key: str, default: object = None) -> object:
            entry = self._store.get(key)
            if entry is None:
                return default
            expires_at, val = entry
            if expires_at < monotonic():
                self._store.pop(key, None)
                return default
            return val

        def set(self, key: str, value: object, expire: int = 3600) -> None:
            self._store[key] = (monotonic() + expire, value)

        def clear(self) -> None:
            self._store.clear()
from fastapi import FastAPI, HTTPException
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import FileResponse
from pydantic import BaseModel, Field

from main import (
    OLLAMA_MODEL,
    SIMILARITY_THRESHOLD,
    get_cors_origins,
    get_runtime,
    get_sync_generation,
)

BASE_DIR = Path(__file__).resolve().parent
API_VERSION = "1"
CACHE_TTL_SECONDS = int(os.environ.get("CACHE_TTL_SECONDS", "3600"))
CACHE_VERSION = "v1"
cache = Cache(str(BASE_DIR / ".llm_cache"))

app = FastAPI(title="Travela ChatBotLLM API", version="1.0.0")

app.add_middleware(
    CORSMiddleware,
    allow_origins=get_cors_origins(),
    allow_methods=["GET", "POST", "OPTIONS"],
    allow_headers=["Content-Type"],
)


@app.get("/health")
async def health():
    return {
        "status": "ok",
        "api_version": API_VERSION,
        "ollama_model": OLLAMA_MODEL,
        "sync_generation": get_sync_generation(),
    }


@app.get("/")
async def root():
    return FileResponse(BASE_DIR / "index.html")


@app.get("/style.css")
async def get_css():
    return FileResponse(BASE_DIR / "style.css")


@app.get("/chatbot.html")
async def get_html():
    return FileResponse(BASE_DIR / "chatbot.html")


@app.get("/chatbot.js")
async def get_js():
    return FileResponse(BASE_DIR / "chatbot.js")


class ChatQuery(BaseModel):
    query: str = Field(..., min_length=1, max_length=2000)


def _cache_key(question: str) -> str:
    return f"{CACHE_VERSION}:{OLLAMA_MODEL}:{SIMILARITY_THRESHOLD}:{get_sync_generation()}:{question}"


def _run_rag_inference(question: str) -> str:
    runtime = get_runtime()
    db = runtime["db"]
    llm = runtime["llm"]
    prompt_template = runtime["prompt_template"]

    relevant_docs = db.similarity_search_with_score(question, k=3)
    filtered_docs = [doc for doc, score in relevant_docs if score <= SIMILARITY_THRESHOLD]

    if filtered_docs:
        context = "\n\n".join(doc.page_content.strip() for doc in filtered_docs)
        prompt = prompt_template.format(context=context, question=question)
    else:
        prompt = question

    answer = llm.invoke(prompt)
    return str(answer)


@app.post("/chat")
async def chat(query: ChatQuery):
    t0 = perf_counter()
    q = query.query.strip()
    if not q:
        raise HTTPException(status_code=422, detail="Query must not be empty.")

    key = _cache_key(q)
    cached_value = cache.get(key)
    if cached_value is not None:
        return {"api_version": API_VERSION, "response": cached_value, "cached": True}

    result = await asyncio.to_thread(_run_rag_inference, q)
    cache.set(key, result, expire=CACHE_TTL_SECONDS)
    return {
        "api_version": API_VERSION,
        "response": result,
        "cached": False,
        "elapsed_seconds": round(perf_counter() - t0, 3),
    }
