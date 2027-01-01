"""Record or verify the single production image and its Docker save archive."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import tarfile


def require(condition, message):
    if not condition:
        raise ValueError(message)


def sha256(path):
    with path.open("rb") as stream:
        return hashlib.file_digest(stream, "sha256").hexdigest()


def runtime_identity(path):
    with tarfile.open(path, "r:") as archive:
        def blob(descriptor, read_json=False):
            digest = descriptor["digest"]
            require(re.fullmatch(r"sha256:[0-9a-f]{64}", digest), "Invalid OCI digest")
            with archive.extractfile(f"blobs/sha256/{digest[7:]}") as stream:
                actual = hashlib.file_digest(stream, "sha256").hexdigest()
                require(actual == digest[7:], "OCI blob digest differs")
                if read_json:
                    stream.seek(0)
                    return json.load(stream)

        with archive.extractfile("index.json") as stream:
            index, = json.load(stream)["manifests"]
        descriptors = blob(index, read_json=True)["manifests"]
        manifest_digest = config_digest = None
        for descriptor in descriptors:
            manifest = blob(descriptor, read_json=True)
            config = blob(manifest["config"], read_json=True)
            for layer in manifest["layers"]:
                blob(layer)
            if descriptor.get("annotations", {}).get("vnd.docker.reference.type") == "attestation-manifest":
                continue
            require(manifest_digest is None, "Expected exactly one runnable image")
            manifest_digest, config_digest = descriptor["digest"], manifest["config"]["digest"]
            platform = f'{config["os"]}/{config["architecture"]}'
            labels = config["config"]["Labels"]
        require(manifest_digest is not None, "No runnable image found")
        return {
            "index_digest": index["digest"], "manifest_digest": manifest_digest,
            "config_digest": config_digest, "platform": platform,
            "source": labels["org.opencontainers.image.revision"],
            "version": labels["org.opencontainers.image.version"],
        }


def record(metadata_path, directory):
    metadata = json.loads(metadata_path.read_text())
    archive = directory / "image.tar"
    image = metadata["image.name"]
    runtime = runtime_identity(archive)
    require(runtime["index_digest"] == metadata["containerimage.digest"], "Archive is not the Buildx result")
    source = subprocess.check_output(["git", "rev-parse", "HEAD"], text=True).strip()
    require(runtime["source"] == source == os.environ.get("GITHUB_SHA", source), "Image source is not the checkout")
    locks = {name: sha256(Path(name)) for name in ("composer.lock", "client/package-lock.json")}
    packaged = subprocess.check_output([
        "docker", "run", "--rm", "--network", "none", "--entrypoint", "cat", image, "/usr/share/fight/locks.sha256",
    ], text=True).splitlines()
    require(packaged == [f'{locks["composer.lock"]}  composer.lock',
                         f'{locks["client/package-lock.json"]}  /usr/share/fight/client/package-lock.json'],
            "Packaged lock identities differ from the checkout")
    manifest = {
        "runtime": runtime,
        "locks_sha256": locks,
        "buildx": subprocess.check_output(["docker", "buildx", "version"], text=True).strip(),
        "run": {key: os.environ.get(f"GITHUB_{key.upper()}")
                for key in ("server_url", "repository", "event_name", "run_id", "run_attempt")},
        "archive_sha256": sha256(archive),
    }
    with (directory / "candidate.json").open("x") as stream:
        print(json.dumps(manifest, indent=2), file=stream)


def verify(original, directory):
    require({entry.name for entry in directory.iterdir()} == {"candidate.json", "image.tar"},
            "Expected the complete two-file candidate")
    downloaded = directory / "candidate.json"
    require(not original.samefile(downloaded), "Provide the original record separately from the download")
    trusted = original.read_bytes()
    require(trusted == downloaded.read_bytes(), "Candidate record differs from the original")
    record_data = json.loads(trusted)
    archive = directory / "image.tar"
    require(sha256(archive) == record_data["archive_sha256"], "Transport archive digest differs")
    require(runtime_identity(archive) == record_data["runtime"], "OCI runtime identity differs")
    print(json.dumps(record_data, indent=2))


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("operation", choices=("record", "verify"))
    parser.add_argument("metadata", type=Path, help="Buildx metadata (record) or trusted original candidate.json (verify)")
    parser.add_argument("directory", type=Path, help="Candidate directory")
    args = parser.parse_args()
    try:
        (record if args.operation == "record" else verify)(args.metadata, args.directory)
    except (AttributeError, KeyError, OSError, ValueError, tarfile.TarError, subprocess.CalledProcessError) as failure:
        parser.exit(1, f"Candidate unverified: {failure}\n")
