"""Offline import-safety and configuration tests for ChatBotLLM."""

import ast
import os
import sys
import unittest
from pathlib import Path
from unittest import mock

REPO_ROOT = Path(__file__).resolve().parents[1]
if str(REPO_ROOT) not in sys.path:
    sys.path.insert(0, str(REPO_ROOT))

import main  # noqa: E402


class ChatBotConfigHygieneTests(unittest.TestCase):
    def test_no_star_imports_in_app_or_main(self):
        for rel in ("app.py", "main.py"):
            tree = ast.parse((REPO_ROOT / rel).read_text(encoding="utf-8"), filename=rel)
            for node in ast.walk(tree):
                if isinstance(node, ast.ImportFrom):
                    names = [alias.name for alias in node.names]
                    self.assertNotIn("*", names, f"Star import found in {rel}")

    def test_mysql_config_reads_environment_without_hardcoded_root(self):
        with mock.patch.dict(os.environ, {}, clear=True):
            cfg = main.get_mysql_config()
            self.assertEqual(cfg["user"], "")
            self.assertEqual(cfg["password"], "")
            self.assertEqual(cfg["host"], "localhost")
            self.assertEqual(cfg["port"], 3306)

        with mock.patch.dict(
            os.environ,
            {
                "MYSQL_HOST": "db.internal",
                "MYSQL_PORT": "3307",
                "MYSQL_USER": "reader",
                "MYSQL_PASSWORD": "secret",
                "MYSQL_DATABASE": "tours_prod",
            },
            clear=True,
        ):
            cfg = main.get_mysql_config()
            self.assertEqual(cfg["host"], "db.internal")
            self.assertEqual(cfg["port"], 3307)
            self.assertEqual(cfg["user"], "reader")
            self.assertEqual(cfg["database"], "tours_prod")

    def test_cors_origins_defaults_to_localhost(self):
        with mock.patch.dict(os.environ, {}, clear=True):
            origins = main.get_cors_origins()
            self.assertNotIn("*", origins)
            self.assertTrue(any("localhost:8000" in o for o in origins))


if __name__ == "__main__":
    unittest.main()
