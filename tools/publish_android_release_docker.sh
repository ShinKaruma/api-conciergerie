#!/usr/bin/env bash
# Run the existing APK publisher with isolated, locally built Android tools.
set -euo pipefail

fail() {
    printf 'Publication blocked: %s\n' "$*" >&2
    exit 1
}

if [[ $# != 4 || "${3:-}" != --certificate-sha256 ]]; then
    fail "Usage: $0 APK DISTRIBUTION_DIRECTORY --certificate-sha256 APPROVED_DIGEST"
fi

certificate="${4//:/}"
[[ "$certificate" =~ ^[[:xdigit:]]{64}$ ]] || fail "Invalid approved SHA-256 certificate digest"

apk="$(realpath -e -- "$1")" || fail "APK does not exist"
distribution="$(realpath -e -- "$2")" || fail "Distribution directory does not exist"
script_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
publisher="$script_dir/publish_android_release.py"

[[ -f "$apk" ]] || fail "APK must be a regular file"
[[ -d "$distribution" && "$distribution" != / ]] || fail "Invalid distribution directory"
[[ -f "$publisher" ]] || fail "Publisher script not found"

case "$apk" in
    "$distribution"/*) fail "Stage the APK outside the public distribution directory" ;;
esac
for path in "$apk" "$distribution" "$publisher"; do
    case "$path" in
        *','*|*'"'*|*$'\n'*) fail "Unsupported character in bind-mount path" ;;
    esac
done

image="concierway-android-publisher:1"
docker image inspect "$image" >/dev/null 2>&1 || fail "Build $image locally from tools/android-publisher.Dockerfile first"

exec docker run --rm --pull never \
    --network none \
    --read-only \
    --tmpfs /tmp:rw,nosuid,size=128m \
    --security-opt no-new-privileges \
    --mount "type=bind,src=$publisher,dst=/publisher.py,readonly" \
    --mount "type=bind,src=$apk,dst=/input.apk,readonly" \
    --mount "type=bind,src=$distribution,dst=/releases" \
    "$image" /input.apk /releases --certificate-sha256 "$certificate"
