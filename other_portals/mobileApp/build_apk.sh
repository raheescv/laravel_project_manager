#!/usr/bin/env bash
# Builds the release APK and names it after API_NAME from the env file.
#   ./build_apk.sh              -> uses env.json
#   ./build_apk.sh env.x.json   -> uses another tenant's env file
#
# Publish straight to the site: set PUBLISH_TO to the release folder on the
# server (APP_RELEASES_PATH in the site's .env; PUBLISH_PORT for a non-22 SSH
# port), where /app/download and /api/v1/app/latest-version find it.
#   PUBLISH_TO=root@demo.astraqatar.com:/var/www/apk-releases PUBLISH_PORT=1980 ./build_apk.sh
# To upload an APK that is already built, use publish_apk.sh instead.
set -euo pipefail
cd "$(dirname "$0")"

ENV_FILE="${1:-env.json}"
if [[ ! -f "$ENV_FILE" ]]; then
  echo "Env file not found: $ENV_FILE" >&2
  exit 1
fi

NAME=$(plutil -extract API_NAME raw -o - "$ENV_FILE")
VERSION=$(grep '^version:' pubspec.yaml | awk '{print $2}')

flutter build apk --release --split-per-abi --target-platform android-arm64 \
  --dart-define-from-file="$ENV_FILE"

OUT="build/app/outputs/flutter-apk/${NAME}-${VERSION}.apk"
cp build/app/outputs/flutter-apk/app-arm64-v8a-release.apk "$OUT"
echo "→ $OUT"

if [[ -n "${PUBLISH_TO:-}" ]]; then
  ./publish_apk.sh "$(basename "$OUT")" "$ENV_FILE"
fi
