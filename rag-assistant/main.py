"""Environment-driven RAG runtime and MySQL tour sync for ChatBotLLM."""

from __future__ import annotations

import os
import threading
from dataclasses import dataclass
from typing import Any, Dict

DATA_PATH = os.environ.get("DATA_PATH", "data.txt")
DB_DIR = os.environ.get("DB_DIR", "db")
SIMILARITY_THRESHOLD = float(os.environ.get("SIMILARITY_THRESHOLD", "0.8"))
EMBEDDING_MODEL = os.environ.get("EMBEDDING_MODEL", "sentence-transformers/all-MiniLM-L6-v2")
OLLAMA_MODEL = os.environ.get("OLLAMA_MODEL", "llama3.2")

PROMPT_TEMPLATE_TEXT = """
{context}

Câu hỏi: {question}
""".strip()

_RUNTIME_LOCK = threading.Lock()
_RUNTIME_INSTANCE: Dict[str, Any] | None = None
_SYNC_GENERATION = 0


@dataclass
class _FallbackDocument:
    page_content: str
    metadata: Dict[str, Any]


def get_sync_generation() -> int:
    return _SYNC_GENERATION


def get_mysql_config() -> Dict[str, Any]:
    """Read MySQL connection parameters from environment variables."""
    return {
        "host": os.environ.get("MYSQL_HOST", "localhost"),
        "port": int(os.environ.get("MYSQL_PORT", "3306")),
        "user": os.environ.get("MYSQL_USER", ""),
        "password": os.environ.get("MYSQL_PASSWORD", ""),
        "database": os.environ.get("MYSQL_DATABASE", "travela"),
    }


def get_cors_origins() -> list[str]:
    """Return comma-separated CORS origins from CORS_ALLOW_ORIGINS (default localhost)."""
    raw = os.environ.get("CORS_ALLOW_ORIGINS", "").strip()
    if raw:
        origins = [origin.strip() for origin in raw.split(",") if origin.strip() and origin.strip() != "*"]
        if origins:
            return origins
    scheme = "http"
    return [f"{scheme}://localhost:8000", f"{scheme}://127.0.0.1:8000"]


def get_runtime() -> Dict[str, Any]:
    """Thread-safely initialize embeddings, Chroma vector store, Ollama LLM, and prompt template."""
    global _RUNTIME_INSTANCE
    if _RUNTIME_INSTANCE is not None:
        return _RUNTIME_INSTANCE

    with _RUNTIME_LOCK:
        if _RUNTIME_INSTANCE is not None:
            return _RUNTIME_INSTANCE

        from langchain.prompts import PromptTemplate
        from langchain.text_splitter import RecursiveCharacterTextSplitter
        from langchain_community.document_loaders import TextLoader
        from langchain_community.vectorstores import Chroma
        from langchain_huggingface import HuggingFaceEmbeddings
        from langchain_ollama import OllamaLLM as Ollama

        embedding_model = HuggingFaceEmbeddings(model_name=EMBEDDING_MODEL)
        llm = Ollama(model=OLLAMA_MODEL)

        if os.path.exists(DB_DIR):
            db = Chroma(persist_directory=DB_DIR, embedding_function=embedding_model)
        else:
            loader = TextLoader(DATA_PATH, encoding="utf-8")
            documents = loader.load()
            text_splitter = RecursiveCharacterTextSplitter(chunk_size=500, chunk_overlap=50)
            docs = text_splitter.split_documents(documents)
            db = Chroma.from_documents(docs, embedding_model, persist_directory=DB_DIR)

        prompt_template = PromptTemplate(
            input_variables=["context", "question"],
            template=PROMPT_TEMPLATE_TEXT,
        )
        _RUNTIME_INSTANCE = {
            "embedding_model": embedding_model,
            "llm": llm,
            "db": db,
            "prompt_template": prompt_template,
        }
        return _RUNTIME_INSTANCE


TRAVELA_TOUR_COLUMNS = (
    "tourId",
    "title",
    "time",
    "quantity",
    "priceAdult",
    "priceChild",
    "duration",
    "destination",
    "availability",
    "description",
    "reviews",
    "domain",
    "startDate",
    "endDate",
)


def build_tour_sync_query(*, active_only: bool = True) -> str:
    cols = ", ".join(TRAVELA_TOUR_COLUMNS)
    if active_only:
        return f"SELECT {cols} FROM tbl_tours WHERE availability = 1 AND endDate >= CURDATE()"
    return f"SELECT {cols} FROM tbl_tours"


def fetch_new_tours_from_mysql(*, active_only: bool = True) -> list[dict]:
    import mysql.connector

    cfg = get_mysql_config()
    if not cfg["user"]:
        raise RuntimeError("MYSQL_USER must be set in the environment before querying MySQL.")

    conn = mysql.connector.connect(**cfg)
    try:
        cursor = conn.cursor(dictionary=True)
        try:
            cursor.execute(build_tour_sync_query(active_only=active_only))
            return cursor.fetchall()
        finally:
            cursor.close()
    finally:
        conn.close()


def _make_document(page_content: str, metadata: Dict[str, Any]) -> Any:
    try:
        from langchain_core.documents import Document

        return Document(page_content=page_content, metadata=metadata)
    except ModuleNotFoundError:
        return _FallbackDocument(page_content=page_content, metadata=metadata)


def update_vector_db_from_mysql() -> int:
    global _SYNC_GENERATION
    new_tours = fetch_new_tours_from_mysql()
    if not new_tours:
        return 0

    docs = []
    doc_ids = []
    for tour in new_tours:
        domain_map = {"b": "Miền Bắc", "t": "Miền Trung"}
        domain_label = domain_map.get(tour["domain"], "Miền Nam")
        status_label = "Còn chỗ" if tour["availability"] else "Hết chỗ"
        content = (
            f"Tiêu đề: {tour['title']}\n"
            f"Thời gian: {tour['time']}\n"
            f"Số lượng: {tour['quantity']}\n"
            f"Giá người lớn: {tour['priceAdult']} VND\n"
            f"Giá trẻ em: {tour['priceChild']} VND\n"
            f"Thời lượng: {tour['duration']}\n"
            f"Điểm đến: {tour['destination']}\n"
            f"Trạng thái: {status_label}\n"
            f"Mô tả: {tour['description']}\n"
            f"Đánh giá: {tour['reviews']}\n"
            f"Miền: {domain_label}\n"
            f"Khởi hành: {tour['startDate']}\n"
            f"Kết thúc: {tour['endDate']}"
        )
        tour_id = tour["tourId"]
        docs.append(_make_document(page_content=content, metadata={"tourId": tour_id}))
        doc_ids.append(f"mysql-tour-{tour_id}")

    runtime = get_runtime()
    runtime["db"].add_documents(docs, ids=doc_ids)
    _SYNC_GENERATION += 1
    return len(docs)
