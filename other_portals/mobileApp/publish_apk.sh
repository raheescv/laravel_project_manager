#!/usr/bin/env bash
# Copies an already-built APK into the release folder on the server — the
# folder APP_RELEASES_PATH points at in the site's .env — where /app/download
# and /api/v1/app/latest-version find it. No build.
#
#   PUBLISH_TO=user@host:/path/to/release-folder [PUBLISH_PORT=1980] ./publish_apk.sh [apk] [env.json]
#
#   apk       a path, or a file name from build/app/outputs/flutter-apk/
#             (e.g. demo-1.4.0.apk). Default: {API_NAME}-{pubspec version}.apk
#   env.json  only used for that default name. Default: env.json.
#
# The file name must stay {name}-{version}.apk or {name}-{version}-{variant}.apk;
# the site reads the version from it.
set -euo pipefail

CALLER_DIR="$PWD"
cd "$(dirname "$0")"
APK_DIR="build/app/outputs/flutter-apk"

APK_ARG="${1:-}"
ENV_FILE="${2:-env.json}"

if [[ -z "${PUBLISH_TO:-}" ]]; then
  echo "Set PUBLISH_TO=user@host:/path/to/release-folder" >&2
  exit 1
fi
if [[ -z "$APK_ARG" ]]; then
  if [[ ! -f "$ENV_FILE" ]]; then
    echo "Env file not found: $ENV_FILE (pass the APK name instead)" >&2
    exit 1
  fi
  NAME=$(plutil -extract API_NAME raw -o - "$ENV_FILE")
  VERSION=$(grep '^version:' pubspec.yaml | awk '{print $2}')
  APK="$APK_DIR/${NAME}-${VERSION}.apk"
elif [[ -f "$APK_DIR/$APK_ARG" ]]; then
  APK="$APK_DIR/$APK_ARG"
elif [[ "$APK_ARG" = /* ]]; then
  APK="$APK_ARG"
else
  APK="$CALLER_DIR/$APK_ARG"
fi

if [[ ! -f "$APK" ]]; then
  echo "APK not found: $APK" >&2
  echo "Built APKs:" >&2
  ls -1 "$APK_DIR"/*.apk 2>/dev/null | xargs -n1 basename >&2 || true
  exit 1
fi
if [[ ! "$(basename "$APK")" =~ ^.+-[0-9]+(\.[0-9]+){1,3}(-[A-Za-z0-9]+)?\.apk$ ]]; then
  echo "Name it {name}-{version}.apk (e.g. demo-1.4.0.apk) so the site can read the version." >&2
  exit 1
fi

HOST="${PUBLISH_TO%%:*}"
DIR="${PUBLISH_TO#*:}"
PORT="${PUBLISH_PORT:-22}"

ssh -p "$PORT" "$HOST" "mkdir -p '$DIR'"
scp -P "$PORT" "$APK" "$HOST:$DIR/"
echo "↑ published to $HOST:$DIR/$(basename "$APK")"
