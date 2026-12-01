#!/usr/bin/env bash
# Builds the BuildTrack frontend for production and uploads it to Hostinger as buildtrack/buildtrack-upload.zip.
# After the upload, extract the zip inside public_html/buildtrack/ in hPanel File Manager.
#
#   export HOSTINGER_API_TOKEN=...      # hPanel > API
#   ./deploy-frontend.sh
#
# The API deploy endpoint can't be used for the frontend alone (it replaces all of public_html),
# so this uploads the archive only. It never touches the live sites.
set -euo pipefail

HUSER="${HUSER:-u540637169}"
DOMAIN="${DOMAIN:-buildmate.tech}"
API="https://developers.hostinger.com/api/hosting/v1"
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/frontend" && pwd)"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
STAGE="$WORK/buildtrack"

: "${HOSTINGER_API_TOKEN:?Set HOSTINGER_API_TOKEN}"
for bin in php composer rsync zip curl python3 openssl; do
  command -v "$bin" >/dev/null || { echo "Missing required tool: $bin" >&2; exit 1; }
done
[ -s "$HOME/.buildtrack-frontend-app-key" ] || { echo "Missing $HOME/.buildtrack-frontend-app-key" >&2; exit 1; }

echo "==> Staging the frontend"
mkdir -p "$STAGE"
rsync -a \
  --exclude=/vendor --exclude=/node_modules --exclude=/.env --exclude=/database/database.sqlite --exclude=/tests \
  --exclude=/.phpunit.result.cache --exclude=/README.md --exclude=/AGENTS.md --exclude=/CLAUDE.md --exclude=/Archive.zip \
  --exclude='/*.zip' --exclude='/storage/logs/*' --exclude='/storage/framework/sessions/*' \
  --exclude='/storage/framework/cache/data/*' --exclude='/storage/framework/views/*' \
  --exclude='/bootstrap/cache/*.php' --exclude=.DS_Store \
  "$SRC/" "$STAGE/"
mkdir -p "$STAGE/bootstrap/cache" "$STAGE/storage/logs" "$STAGE/storage/app/public" \
         "$STAGE/storage/framework/sessions" "$STAGE/storage/framework/cache/data" "$STAGE/storage/framework/views"
( cd "$STAGE" && composer install --no-dev --optimize-autoloader --no-interaction --quiet )

cat > "$STAGE/.htaccess" <<'HTA'
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{REQUEST_URI} !^/public/
    RewriteRule ^(.*)$ public/$1 [L]
</IfModule>
HTA

umask 077
cat > "$STAGE/.env" <<EOF2
APP_NAME=BuildTrack
APP_ENV=production
APP_KEY=$(cat "$HOME/.buildtrack-frontend-app-key")
APP_DEBUG=false
APP_URL=https://buildtrack.${DOMAIN}
APP_LOCALE=en
APP_FALLBACK_LOCALE=en
LOG_CHANNEL=single
LOG_LEVEL=warning
BACKEND_API_BASE_URL=https://projectops.${DOMAIN}/api
SESSION_DRIVER=file
SESSION_SECURE_COOKIE=true
CACHE_STORE=file
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=local
EOF2

ZIP="$WORK/buildtrack-upload.zip"
( cd "$STAGE" && zip -qr "$ZIP" . )
SIZE="$(wc -c < "$ZIP" | tr -d ' ')"
echo "    $(du -h "$ZIP" | cut -f1) archive"

echo "==> Uploading to public_html/buildtrack/"
CREDS="$(curl -sS -X POST -H "Authorization: Bearer $HOSTINGER_API_TOKEN" -H "Content-Type: application/json" \
  -d "{\"username\":\"$HUSER\",\"domain\":\"$DOMAIN\"}" "$API/files/upload-urls")"
UP_URL="$(echo "$CREDS" | python3 -I -c "import sys,json; d=json.load(sys.stdin); d=d.get('data',d); print(d['url'].rstrip('/'))")"
AUTH="$(echo "$CREDS" | python3 -I -c "import sys,json; d=json.load(sys.stdin); d=d.get('data',d); print(d['auth_key'])")"
RAUTH="$(echo "$CREDS" | python3 -I -c "import sys,json; d=json.load(sys.stdin); d=d.get('data',d); print(d['rest_auth_key'])")"
TUS=(--http1.1 --tlsv1.2 -sS -H "X-Auth: $AUTH" -H "X-Auth-Rest: $RAUTH" -H "Tus-Resumable: 1.0.0")
NAME="buildtrack%2Fbuildtrack-upload.zip"

curl "${TUS[@]}" -o /dev/null -f -X POST "$UP_URL/$NAME?override=true" -H "Upload-Length: $SIZE" -H "Upload-Offset: 0"

OFFSET=0; CHUNK=$((1024 * 1024)); STORED=""
while [ "$OFFSET" -lt "$SIZE" ]; do
  python3 -I -c "import sys; f=open(sys.argv[1],'rb'); f.seek(int(sys.argv[2])); sys.stdout.buffer.write(f.read(int(sys.argv[3])))" "$ZIP" "$OFFSET" "$CHUNK" > "$WORK/chunk"
  HDRS="$(curl "${TUS[@]}" -f -D - -o /dev/null -X PATCH "$UP_URL/$NAME?override=true" \
    -H "Content-Type: application/offset+octet-stream" -H "Upload-Offset: $OFFSET" --data-binary "@$WORK/chunk")"
  STORED="$(echo "$HDRS" | tr -d '\r' | awk -F': ' 'tolower($1)=="upload-offset"{print $2}' | tail -n 1)"
  [ -n "$STORED" ] || { echo "Hostinger did not confirm the chunk at byte $OFFSET" >&2; exit 1; }
  OFFSET="$STORED"
  printf '\r    %d%%' $((OFFSET * 100 / SIZE))
done
echo
[ "$STORED" = "$SIZE" ] || { echo "Hostinger confirmed $STORED of $SIZE bytes" >&2; exit 1; }

cat <<MSG

Uploaded and confirmed: buildtrack/buildtrack-upload.zip ($SIZE bytes).
Next, in hPanel File Manager:
  1. Open public_html/buildtrack/ and check for buildtrack-upload.zip.
  2. Right-click it and choose Extract into the same folder.
  3. Delete the zip afterwards.
Then open https://buildtrack.${DOMAIN}
MSG
