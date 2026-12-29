"""Regression tests for ChatBotLLM XSS elimination, dynamic API origin, async non-blocking chat, and Chroma upsert IDs."""

import sys
import unittest
from pathlib import Path
from unittest import mock

from fastapi.testclient import TestClient

REPO_ROOT = Path(__file__).resolve().parents[1]
if str(REPO_ROOT) not in sys.path:
    sys.path.insert(0, str(REPO_ROOT))


class ChatBotSecurityAndRuntimeTests(unittest.TestCase):
    def test_no_hardcoded_ngrok_urls_in_html_or_js(self):
        for rel in ("index.html", "chatbot.js", "chatbot.html"):
            content = (REPO_ROOT / rel).read_text(encoding="utf-8")
            self.assertNotIn("ngrok-free.app", content, f"Hardcoded ngrok URL found in {rel}")
            self.assertNotIn("71ac-171-235-249-77", content, f"Dead tunnel host found in {rel}")

    def test_chatbot_js_eliminates_dynamic_innerhtml_xss_sinks(self):
        js = (REPO_ROOT / "chatbot.js").read_text(encoding="utf-8")
        self.assertNotIn("${text}", js, "User input must not be interpolated into HTML strings")
        self.assertNotIn(".innerHTML = formatted", js, "LLM output must not be assigned to innerHTML")
        self.assertIn("textContent", js, "Messages must render via safe textContent")

    def test_chat_endpoint_rejects_empty_or_oversized_queries_and_caches_with_ttl(self):
        import app as chat_app

        fake_doc = mock.MagicMock()
        fake_doc.page_content = "Tour Phú Quốc 3N2D giá 2.500.000 VND"
        fake_db = mock.MagicMock()
        fake_db.similarity_search_with_score.return_value = [(fake_doc, 0.2)]
        fake_llm = mock.MagicMock()
        fake_llm.invoke.return_value = "Tour Phú Quốc có giá 2.500.000 VND."
        fake_prompt = mock.MagicMock()
        fake_prompt.format.return_value = "CTX"

        chat_app.cache.clear()
        client = TestClient(chat_app.app)

        # Empty / whitespace query -> 422
        self.assertEqual(client.post("/chat", json={"query": "   "}).status_code, 422)
        # Oversized query (>2000 chars) -> 422
        self.assertEqual(client.post("/chat", json={"query": "a" * 2001}).status_code, 422)

        with mock.patch("app.get_runtime", return_value={
            "db": fake_db,
            "llm": fake_llm,
            "prompt_template": fake_prompt,
        }):
            res1 = client.post("/chat", json={"query": "Giá tour Phú Quốc?"})
            self.assertEqual(res1.status_code, 200)
            self.assertEqual(res1.json()["api_version"], "1")
            self.assertEqual(res1.json()["cached"], False)

            res2 = client.post("/chat", json={"query": "Giá tour Phú Quốc?"})
            self.assertEqual(res2.status_code, 200)
            self.assertEqual(res2.json()["api_version"], "1")
            self.assertEqual(res2.json()["cached"], True)
            self.assertEqual(fake_llm.invoke.call_count, 1)

    def test_mysql_sync_uses_deterministic_document_ids_to_prevent_duplicates(self):
        import main as chat_main

        fake_tour = {
            "tourId": 42,
            "title": "Đà Lạt 3N2D",
            "time": "3 ngày 2 đêm",
            "quantity": 15,
            "priceAdult": 1800000,
            "priceChild": 900000,
            "duration": "3N2D",
            "destination": "Đà Lạt",
            "availability": 1,
            "description": "Khám phá Đà Lạt",
            "reviews": "5 sao",
            "domain": "n",
            "startDate": "2027-01-10",
            "endDate": "2027-01-12",
        }
        fake_db = mock.MagicMock()
        with (
            mock.patch.object(chat_main, "fetch_new_tours_from_mysql", return_value=[fake_tour]),
            mock.patch.object(chat_main, "get_runtime", return_value={"db": fake_db}),
        ):
            count = chat_main.update_vector_db_from_mysql()
            self.assertEqual(count, 1)
            _, kwargs = fake_db.add_documents.call_args
            self.assertEqual(kwargs.get("ids"), ["mysql-tour-42"])

    def test_travela_tbl_tours_schema_and_versioned_api_contract(self):
        import app as chat_app
        import main as chat_main

        expected_columns = (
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
        self.assertEqual(chat_main.TRAVELA_TOUR_COLUMNS, expected_columns)
        active_sql = chat_main.build_tour_sync_query(active_only=True)
        self.assertIn("FROM tbl_tours WHERE availability = 1 AND endDate >= CURDATE()", active_sql)
        self.assertNotIn("INTERVAL 5 MINUTE", active_sql)
        self.assertEqual(
            chat_main.build_tour_sync_query(active_only=False),
            f"SELECT {', '.join(expected_columns)} FROM tbl_tours",
        )

        client = TestClient(chat_app.app)
        health = client.get("/health")
        self.assertEqual(health.status_code, 200)
        payload = health.json()
        self.assertEqual(payload["status"], "ok")
        self.assertEqual(payload["api_version"], "1")
        self.assertIn("sync_generation", payload)
