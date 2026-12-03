#!/usr/bin/env bash
# Build Rentivo (Laravel API + React web) and deploy it to karuna.buildmate.tech on Hostinger.
#
#   ./deploy-hostinger.sh
#
# Reads HOSTINGER_API_TOKEN from "../.global env". Secrets live outside the repo:
#   ~/.rentivo-db-password   MySQL password for u540637169_rentivo_user
#   ~/.rentivo-app-key       Laravel APP_KEY (generated on first run, keep it)
# Migrations are run from this Mac against the live database (this Mac's IPv4 is allowed
# for the run and removed again at the end). Data is never seeded or reset here.
set -euo pipefail

DOMAIN="${DOMAIN:-karuna.buildmate.tech}"
HUSER="${HUSER:-u540637169}"
DB_NAME="${HUSER}_rentivo_db"
DB_USER="${HUSER}_rentivo_user"
DB_REMOTE_HOST="${DB_REMOTE_HOST:-srv839.hstgr.io}"
API="https://developers.hostinger.com/api/hosting/v1"

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
WORK="$(mktemp -d)"
STAGE="$WORK/stage"
MY_IP=""

T_FILE="$ROOT/../.global env"
HOSTINGER_API_TOKEN="${HOSTINGER_API_TOKEN:-$(grep '^HOSTINGER_API_TOKEN=' "$T_FILE" | cut -d= -f2- | tr -d "\"'")}"
: "${HOSTINGER_API_TOKEN:?Set HOSTINGER_API_TOKEN}"
DB_PASSWORD="$(cat "$HOME/.rentivo-db-password")"

KEY_FILE="$HOME/.rentivo-app-key"
if [ ! -s "$KEY_FILE" ]; then
  ( umask 077; php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$KEY_FILE" )
fi
APP_KEY="$(cat "$KEY_FILE")"

for bin in php composer npm rsync zip curl python3 dig; do
  command -v "$bin" >/dev/null || { echo "Missing required tool: $bin" >&2; exit 1; }
done

api() { # method path [json-body]
  local method="$1" path="$2" body="${3:-}" out="$WORK/api.out" status
  if [ -n "$body" ]; then
    status="$(curl -sS -o "$out" -w '%{http_code}' -X "$method" -H "Authorization: Bearer $HOSTINGER_API_TOKEN" -H "Content-Type: application/json" -d "$body" "$API$path")"
  else
    status="$(curl -sS -o "$out" -w '%{http_code}' -X "$method" -H "Authorization: Bearer $HOSTINGER_API_TOKEN" "$API$path")"
  fi
  if [ "$status" -ge 400 ]; then
    echo "API error: $method $path -> HTTP $status" >&2; head -c 800 "$out" >&2; echo >&2; return 1
  fi
  cat "$out"
}
json_get() { python3 -I -c "import sys,json; d=json.load(sys.stdin); print($1)"; }

cleanup() {
  if [ -n "$MY_IP" ]; then
    api DELETE "/accounts/$HUSER/databases/$DB_NAME/remote-connections?ip=$MY_IP" >/dev/null 2>&1 || true
  fi
  rm -rf "$WORK"
}
trap cleanup EXIT

echo "==> Building the web app"
( cd "$ROOT/web" && VITE_API_URL=/api/v1 npx vite build --logLevel error )

echo "==> Staging the API"
mkdir -p "$STAGE"
rsync -a \
  --exclude=/vendor --exclude=/node_modules --exclude=/tests --exclude=/.env --exclude=/.env.* \
  --exclude='/database/*.sqlite' --exclude=/AGENTS.md --exclude=/CLAUDE.md --exclude=/boost.json \
  --exclude=/phpunit.xml --exclude=/.phpunit.result.cache --exclude=/README.md --exclude=/.ai --exclude=/.claude \
  --exclude='/storage/logs/*' --exclude='/storage/framework/sessions/*' --exclude='/storage/framework/cache/data/*' \
  --exclude='/storage/framework/views/*' --exclude='/bootstrap/cache/*.php' --exclude=.DS_Store \
  "$ROOT/api/" "$STAGE/"
mkdir -p "$STAGE/bootstrap/cache" "$STAGE/storage/logs" "$STAGE/storage/app/public" "$STAGE/storage/app/private" \
         "$STAGE/storage/framework/sessions" "$STAGE/storage/framework/cache/data" "$STAGE/storage/framework/views"
( cd "$STAGE" && composer install --no-dev --optimize-autoloader --no-interaction --quiet )

echo "==> Adding the web build to public/"
rsync -a "$ROOT/web/dist/" "$STAGE/public/"

cat > "$STAGE/.env" <<EOF
APP_NAME=Rentivo
APP_ENV=production
APP_KEY=${APP_KEY}
APP_DEBUG=false
APP_URL=https://${DOMAIN}
APP_TIMEZONE=Asia/Kolkata
LOG_CHANNEL=single
LOG_LEVEL=warning
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=${DB_NAME}
DB_USERNAME=${DB_USER}
DB_PASSWORD=${DB_PASSWORD}
SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync
MAIL_MAILER=log
EOF

# Subdomain root: block app files, send everything else to public/.
cat > "$STAGE/.htaccess" <<'EOF'
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteRule ^(\.env|composer\.(json|lock)|artisan|package\.json|vite\.config\.js)$ - [F,L]
    RewriteRule \.zip$ - [F,L]
    RewriteRule ^(app|bootstrap|config|database|resources|routes|storage|vendor)(/|$) - [F,L]
    RewriteCond %{REQUEST_URI} !^/public/
    RewriteRule ^(.*)$ public/$1 [L]
</IfModule>
EOF

# public/: real files as-is, /api to Laravel, everything else to the React app.
cat > "$STAGE/public/.htaccess" <<'EOF'
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{HTTP:Authorization} .
    RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
    RewriteCond %{REQUEST_FILENAME} -f
    RewriteRule ^ - [L]
    RewriteRule ^(api|sanctum|up)(/.*)?$ index.php [L]
    RewriteRule ^ index.html [L]
</IfModule>
<IfModule mod_headers.c>
    <FilesMatch "^index\.html$">
        Header set Cache-Control "no-cache"
    </FilesMatch>
</IfModule>
EOF

ZIP_NAME="rentivo_$(openssl rand -hex 6).zip"
echo "==> Zipping ($ZIP_NAME)"
( cd "$STAGE" && zip -qr "$WORK/$ZIP_NAME" . )
SIZE="$(wc -c < "$WORK/$ZIP_NAME" | tr -d ' ')"
echo "    $(du -h "$WORK/$ZIP_NAME" | cut -f1)"

echo "==> Uploading to ${DOMAIN}"
CREDS="$(api POST /files/upload-urls "{\"username\":\"$HUSER\",\"domain\":\"$DOMAIN\"}")"
UP_URL="$(echo "$CREDS" | json_get "d['url']")"; UP_URL="${UP_URL%/}"
AUTH="$(echo "$CREDS" | json_get "d['auth_key']")"
RAUTH="$(echo "$CREDS" | json_get "d['rest_auth_key']")"
TUS=(--http1.1 -sS -H "X-Auth: $AUTH" -H "X-Auth-Rest: $RAUTH" -H "Tus-Resumable: 1.0.0")
curl "${TUS[@]}" -f -o /dev/null -X POST "$UP_URL/$ZIP_NAME?override=true" -H "Upload-Length: $SIZE" -H "Upload-Offset: 0"
CHUNK=$((4 * 1024 * 1024)); OFFSET=0
while [ "$OFFSET" -lt "$SIZE" ]; do
  python3 -I -c "import sys; f=open(sys.argv[1],'rb'); f.seek(int(sys.argv[2])); sys.stdout.buffer.write(f.read(int(sys.argv[3])))" "$WORK/$ZIP_NAME" "$OFFSET" "$CHUNK" > "$WORK/chunk"
  NEW=""
  for attempt in 1 2 3 4 5; do
    NEW="$(curl "${TUS[@]}" -f -D - -o /dev/null -X PATCH "$UP_URL/$ZIP_NAME?override=true" \
      -H "Content-Type: application/offset+octet-stream" -H "Upload-Offset: $OFFSET" --data-binary "@$WORK/chunk" 2>/dev/null \
      | tr -d '\r' | awk -F': ' 'tolower($1)=="upload-offset"{print $2}' | tail -n 1)" && [ -n "$NEW" ] && break
    sleep 3
  done
  [ -n "$NEW" ] || { echo "Upload failed at byte $OFFSET" >&2; exit 1; }
  OFFSET="$NEW"; printf '\r    %d%%' $((OFFSET * 100 / SIZE))
done
echo
[ "$OFFSET" = "$SIZE" ] || { echo "Hostinger confirmed $OFFSET of $SIZE bytes; nothing deployed." >&2; exit 1; }

# The archive must be sitting in this site's own folder before we let the deploy replace it.
api GET "/accounts/$HUSER/domains/$DOMAIN/files" | grep -q "$ZIP_NAME" \
  || { echo "Archive not found in ${DOMAIN}'s folder; nothing deployed." >&2; exit 1; }

echo "==> Setting PHP 8.4"
api PATCH "/accounts/$HUSER/websites/$DOMAIN/php/version" '{"version":"8.4"}' >/dev/null || true

echo "==> Deploying (replaces the contents of ${DOMAIN}'s folder only)"
api POST "/accounts/$HUSER/websites/$DOMAIN/deploy" "{\"archive_path\":\"$ZIP_NAME\"}" >/dev/null

echo "==> Running migrations against the live database"
MY_IP="$(curl -4 -sS https://api.ipify.org)"
api POST "/accounts/$HUSER/databases/$DB_NAME/remote-connections" "{\"ip\":\"$MY_IP\"}" >/dev/null || true
DB_IP="$(dig +short A "$DB_REMOTE_HOST" | tail -n 1)"
for attempt in 1 2 3 4 5 6; do
  if ( cd "$ROOT/api" && DB_CONNECTION=mysql DB_HOST="$DB_IP" DB_PORT=3306 DB_DATABASE="$DB_NAME" DB_USERNAME="$DB_USER" \
       DB_PASSWORD="$DB_PASSWORD" php artisan migrate --force --no-interaction ); then break; fi
  [ "$attempt" = 6 ] && { echo "Migrations failed; run them again before using the site." >&2; exit 1; }
  sleep 10
done

echo "==> Checking https://${DOMAIN}"
for path in / /api/v1/auth/me; do
  printf '    %-18s HTTP %s\n' "$path" "$(curl -sS -o /dev/null -w '%{http_code}' "https://${DOMAIN}${path}")"
done
echo "Done: https://${DOMAIN}"
