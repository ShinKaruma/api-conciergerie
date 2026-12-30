#!/usr/bin/env python3
"""Exercise the Docker publisher wrapper without a Docker daemon."""

import json
import os
from pathlib import Path
import subprocess
import tempfile
import unittest


ROOT = Path(__file__).resolve().parents[1]
WRAPPER = ROOT / "tools/publish_android_release_docker.sh"
CERTIFICATE = "ab" * 32


class DockerPublisherTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.apk = self.root / "staged release.apk"
        self.apk.write_bytes(b"fixture")
        self.distribution = self.root / "public releases"
        self.distribution.mkdir()
        bin_dir = self.root / "bin"
        bin_dir.mkdir()
        docker = bin_dir / "docker"
        docker.write_text(
            "#!/usr/bin/env python3\n"
            "import json, os, sys\n"
            "if sys.argv[1:3] == ['image', 'inspect']:\n"
            "    sys.exit(1 if os.environ.get('MISSING_IMAGE') else 0)\n"
            "print(json.dumps(sys.argv[1:]))\n",
            encoding="utf-8",
        )
        docker.chmod(0o755)
        self.environment = dict(os.environ, PATH=str(bin_dir) + os.pathsep + os.environ["PATH"])
        self.environment.pop("MISSING_IMAGE", None)

    def invoke(self, apk=None, certificate=CERTIFICATE, distribution=None):
        return subprocess.run(
            ["bash", str(WRAPPER), str(apk or self.apk), str(distribution or self.distribution),
             "--certificate-sha256", certificate],
            env=self.environment, capture_output=True, text=True,
        )

    def test_isolated_container_and_exact_arguments(self):
        result = self.invoke()
        self.assertEqual(result.returncode, 0, result.stderr)
        args = json.loads(result.stdout)
        self.assertEqual(args[:4], ["run", "--rm", "--pull", "never"])
        self.assertEqual(args[args.index("--network") + 1], "none")
        self.assertIn("--read-only", args)
        self.assertIn("no-new-privileges", args)
        mounts = [args[i + 1] for i, arg in enumerate(args) if arg == "--mount"]
        self.assertEqual(mounts, [
            f"type=bind,src={ROOT / 'tools/publish_android_release.py'},dst=/publisher.py,readonly",
            f"type=bind,src={self.apk},dst=/input.apk,readonly",
            f"type=bind,src={self.distribution},dst=/releases",
        ])
        self.assertEqual(args[-5:], [
            "concierway-android-publisher:1", "/input.apk", "/releases",
            "--certificate-sha256", CERTIFICATE,
        ])

    def test_certificate_must_be_valid(self):
        result = self.invoke(certificate="not-a-digest")
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("Invalid approved SHA-256", result.stderr)
        self.assertEqual(result.stdout, "")

    def test_apk_must_be_staged_outside_public_directory(self):
        public_apk = self.distribution / "already-public.apk"
        public_apk.write_bytes(b"fixture")
        result = self.invoke(apk=public_apk)
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("outside the public distribution directory", result.stderr)

    def test_image_must_be_built_locally(self):
        self.environment["MISSING_IMAGE"] = "1"
        result = self.invoke()
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("Build concierway-android-publisher:1 locally", result.stderr)

    def test_missing_apk_is_rejected(self):
        result = self.invoke(apk=self.root / "missing.apk")
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("APK does not exist", result.stderr)


if __name__ == "__main__":
    unittest.main()
