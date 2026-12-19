#!/usr/bin/env python3
"""Test build profile routing without starting Docker builds."""

import os
from pathlib import Path
import subprocess
import tempfile
import unittest


SCRIPT = Path(__file__).resolve().parents[1] / "scripts/build-images.sh"


class BuildProfilesTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name)
        self.log = self.root / "docker.log"
        git = self.root / "git"
        git.write_text(
            '#!/bin/sh\ncase "$*" in\n'
            '"rev-parse --show-toplevel") printf "%s\\n" "$TEST_ROOT";;\n'
            '"rev-parse HEAD") echo test-sha;;\n'
            '"status --porcelain") printf "%s" "${TEST_DIRTY:-}";;\n'
            '*) exit 2;;\nesac\n'
        )
        docker = self.root / "docker"
        docker.write_text('#!/bin/sh\nprintf "%s|%s\\n" "${TAG:-}" "$*" >> "$TEST_LOG"\n')
        git.chmod(0o755)
        docker.chmod(0o755)
        self.env = dict(os.environ, PATH=f"{self.root}:{os.environ['PATH']}",
                        TEST_ROOT=str(self.root), TEST_LOG=str(self.log))

    def run_profile(self, *args, dirty=""):
        env = dict(self.env, TEST_DIRTY=dirty)
        result = subprocess.run(["bash", str(SCRIPT), *args], env=env,
                                text=True, capture_output=True, check=False)
        return result, self.log.read_text() if self.log.exists() else ""

    def test_invalid_and_dirty_stop_before_docker(self):
        for args in ((), ("bad", "tag"), ("dev", "bad/tag"),
                     ("dev", "tag", "bad"), ("security", "tag", "php")):
            result, log = self.run_profile(*args)
            self.assertEqual(2, result.returncode)
            self.assertEqual("", log)
        result, log = self.run_profile("dev", "tag", dirty="?? fixture")
        self.assertEqual(1, result.returncode)
        self.assertEqual("", log)

    def test_profiles_route_once_and_select_expected_targets(self):
        for profile, target, expected in (
            ("dev", "php-dev", "php-dev"),
            ("acceptance", None, "runtime"),
            ("security", None, "security"),
            ("release", None, "runtime"),
        ):
            with self.subTest(profile=profile):
                self.log.unlink(missing_ok=True)
                args = [profile, "test-tag"] + ([target] if target else [])
                result, log = self.run_profile(*args)
                self.assertEqual(0, result.returncode, result.stderr)
                bake = [line for line in log.splitlines() if "buildx bake " in line]
                self.assertEqual(1, len(bake))
                self.assertTrue(bake[0].startswith("test-tag|"))
                self.assertTrue(bake[0].endswith(" " + expected))
                self.assertEqual(profile in ("security", "release"), "--pull" in bake[0])
                self.assertEqual(profile == "release", "--no-cache" in bake[0])
                self.assertEqual(profile == "security", "no-cache-filter" in bake[0])
                self.assertEqual(3 if profile == "security" else 1 if profile == "dev" else 2,
                                 log.count("image inspect "))


if __name__ == "__main__":
    unittest.main()
