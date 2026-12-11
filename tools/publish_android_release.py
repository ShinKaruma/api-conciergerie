#!/usr/bin/env python3
"""Verify a signed Android APK and publish it to the local distribution volume."""

import argparse
import datetime
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile


PACKAGE = "com.ShinKaruma.conciergerie"
VERSION = r"[0-9]{1,9}\.[0-9]{1,9}(?:\.[0-9]{1,9})?"


def tool_output(*command):
    result = subprocess.run(command, capture_output=True, text=True, errors="replace")
    if result.returncode:
        raise ValueError(f"{Path(command[0]).name} failed to verify or read the APK")
    return result.stdout


def apk_metadata(apk, aapt2, apksigner, expected_certificate):
    signer = tool_output(apksigner, "verify", "--print-certs", str(apk))
    digests = re.findall(r"^Signer #[0-9]+ certificate SHA-256 digest: ([0-9a-fA-F]{64})\s*$", signer, re.M)
    if [digest.lower() for digest in digests] != [expected_certificate]:
        raise ValueError("The APK must have the single expected release signer")

    badging = tool_output(aapt2, "dump", "badging", str(apk))
    package = re.search(
        rf"^package: name='{re.escape(PACKAGE)}' versionCode='([0-9]+)' versionName='({VERSION})'",
        badging, re.M,
    )
    sdk = re.search(r"^(?:minSdkVersion|sdkVersion):'([0-9]+)'", badging, re.M)
    if not package or not sdk or re.search(r"^application-debuggable\b", badging, re.M):
        raise ValueError("The APK must be a non-debuggable Concierway release with valid metadata")
    version_code, version_name = int(package[1]), package[2]
    min_sdk = int(sdk[1])
    if version_code < 1 or min_sdk < 1:
        raise ValueError("Invalid Android versionCode or minSdk")
    return version_name, version_code, min_sdk


def sha256(path):
    with path.open("rb") as stream:
        return hashlib.file_digest(stream, "sha256").hexdigest()


def publish(options):
    directory = options.directory.resolve()
    directory.mkdir(mode=0o755, parents=True, exist_ok=True)
    lock = directory / ".publishing"
    lock.mkdir()
    try:
        active = directory / "android-stable.json"
        if active.is_symlink():
            raise ValueError("Current manifest must be a regular file")
        previous = json.loads(active.read_text(encoding="utf-8")) if active.exists() else None
        if previous is not None and (
            not isinstance(previous, dict) or type(previous.get("versionCode")) is not int
        ):
            raise ValueError("Current manifest has an invalid versionCode")

        with tempfile.TemporaryDirectory(prefix=".staging-", dir=directory) as staging:
            stage = Path(staging)
            apk = stage / "release.apk"
            shutil.copyfile(options.apk, apk)
            version, code, min_sdk = apk_metadata(apk, options.aapt2, options.apksigner, options.certificate)
            if previous is not None and code <= previous["versionCode"]:
                raise ValueError("versionCode must increase for each stable publication")

            name = f"concierway-{version}.apk"
            destination = directory / name
            digest = sha256(apk)
            data = {
                "versionName": version,
                "versionCode": code,
                "minSdk": min_sdk,
                "releasedAt": options.date.isoformat(),
                "downloadUrl": f"/downloads/{name}",
                "sha256": digest,
                "sizeBytes": apk.stat().st_size,
                "mandatory": False,
            }
            if destination.is_symlink() or (destination.exists() and sha256(destination) != digest):
                raise ValueError("The versioned filename already contains different bytes")
            if not destination.exists():
                apk.chmod(0o644)
                with apk.open("r+b") as file:
                    os.fsync(file.fileno())
                os.replace(apk, destination)

            manifest = stage / active.name
            with manifest.open("w", encoding="utf-8") as file:
                file.write(json.dumps(data, indent=2) + "\n")
                file.flush()
                os.fsync(file.fileno())
            manifest.chmod(0o644)
            os.replace(manifest, active)
            return data
    finally:
        lock.rmdir()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("apk", type=Path)
    parser.add_argument("directory", type=Path, help="host directory mounted in PHP and Nginx")
    parser.add_argument("--certificate-sha256", dest="certificate", required=True)
    parser.add_argument("--date", type=datetime.date.fromisoformat, default=datetime.date.today())
    parser.add_argument("--aapt2", default="aapt2")
    parser.add_argument("--apksigner", default="apksigner")
    options = parser.parse_args()
    options.certificate = options.certificate.replace(":", "").lower()
    if not re.fullmatch(r"[a-f0-9]{64}", options.certificate):
        parser.error("Provide the SHA-256 of the approved Android release certificate")
    try:
        data = publish(options)
    except (OSError, ValueError) as error:
        parser.exit(1, f"Publication blocked: {error}\n")
    print(json.dumps(data, indent=2))


if __name__ == "__main__":
    main()
