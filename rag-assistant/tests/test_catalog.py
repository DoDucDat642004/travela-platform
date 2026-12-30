"""Offline check of the production Chroma adapter with a deterministic embedding."""
import os
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch
from importlib.util import find_spec


@unittest.skipUnless(find_spec("langchain_chroma"), "requires the full RAG environment")
class CatalogTest(unittest.TestCase):
    def test_index_and_reopen_without_reembedding(self):
        from langchain_core.embeddings import Embeddings
        import main

        class FixedEmbeddings(Embeddings):
            def embed_query(self, text):
                return [1.0, 0.0] if "Huế" in text else [0.0, 1.0]

            def embed_documents(self, texts):
                return [self.embed_query(text) for text in texts]

        with tempfile.TemporaryDirectory() as folder:
            source = Path(folder) / "catalog.txt"
            source.write_text("Tour Huế " * 80 + "\n\n" + "Tour Hà Nội " * 80, encoding="utf-8")
            store = Path(folder) / "index"
            store.mkdir()
            with (
                patch.object(main, "_RUNTIME_INSTANCE", None),
                patch.object(main, "DB_DIR", str(store)),
                patch.object(main, "DATA_PATH", str(source)),
                patch("langchain_huggingface.HuggingFaceEmbeddings", return_value=FixedEmbeddings()),
                patch("langchain_ollama.OllamaLLM"),
                patch.dict(os.environ, {"ANONYMIZED_TELEMETRY": "False"}),
            ):
                runtime = main.get_runtime()
                self.assertIn("Huế", runtime["db"].similarity_search("Huế", k=1)[0].page_content)
                count = len(runtime["db"].get()["ids"])
                self.assertGreater(count, 1)
                source.unlink()
                main._RUNTIME_INSTANCE = None
                reopened = main.get_runtime()["db"]
                self.assertEqual(count, len(reopened.get()["ids"]))
                doc, score = reopened.similarity_search_with_score("Hà Nội", k=1)[0]
                self.assertIn("Hà Nội", doc.page_content)
                self.assertAlmostEqual(score, 0.0)
