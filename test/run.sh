#!/usr/bin/env bash
# End-to-end test of the plugin against SnappyMail 3.3.3, a throwaway Dovecot and a fake validation service.
set -euo pipefail
here=$(cd "$(dirname "$0")" && pwd)
export WORK=${WORK:-/tmp/snappymail-yandex-smartcaptcha-test}
DOCKER_UID=$(id -u) DOCKER_GID=$(id -g)
export DOCKER_UID DOCKER_GID
compose() { docker compose -f "$here/compose.yml" "$@"; }
cleanup() { compose down -v >/dev/null 2>&1 || true; rm -rf "$WORK/snappymail"; }
trap cleanup EXIT

mkdir -p "$WORK/snappymail" "$WORK/shots"
curl -sSfLo "$WORK/sm.tgz" https://github.com/the-djmaze/snappymail/releases/download/v3.3.3/snappymail-3.3.3.tar.gz
echo "fc94480050e3d8a4dea4911561444a09ca881f17a46e527fa75ff830217ab88d  $WORK/sm.tgz" | sha256sum -c --quiet
tar xzf "$WORK/sm.tgz" -C "$WORK/snappymail"
rm "$WORK/sm.tgz"

compose up -d web yandex dovecot
sleep 3
compose exec -T web curl -s -o /dev/null http://127.0.0.1:8000/
D="$WORK/snappymail/data/_data_/_default_"
cat > "$D/domains/default.json" <<'EOF'
{"IMAP":{"host":"dovecot","port":993,"type":1,"shortLogin":false,"sasl":["PLAIN","LOGIN"],"ssl":{"verify_peer":false,"verify_peer_name":false,"allow_self_signed":true}},
"SMTP":{"host":"dovecot","port":25,"type":0,"useAuth":false,"ssl":{"verify_peer":false}},
"Sieve":{"host":"dovecot","port":4190,"type":0,"enabled":false,"ssl":{"verify_peer":false}},"whiteList":""}
EOF
mkdir -p "$D/plugins"
cp -R "$here/../yandex-smartcaptcha" "$D/plugins/"
sed -i "s#https://smartcaptcha.cloud.yandex.ru/validate#http://yandex:8000/validate#" "$D/plugins/yandex-smartcaptcha/index.php"
# SnappyMail refuses private addresses, which the stand-in has
# shellcheck disable=SC2016
sed -i 's/Request::factory();$/&\n$http->block_private_ips = false;/' "$D/plugins/yandex-smartcaptcha/index.php"
sed -i '/^\[plugins\]/,/^\[/{s/^enable = .*/enable = On/;s/^enabled_list = .*/enabled_list = "yandex-smartcaptcha"/}' "$D/configs/application.ini"

hash=$(compose exec -T web php -r 'echo password_hash("adminpass", PASSWORD_DEFAULT);')
sed -i "s|^admin_password = .*|admin_password = \"$hash\"|" "$D/configs/application.ini"

browser() { timeout 120 docker compose -f "$here/compose.yml" run --rm -T browser "$@"; }
CONFIG="$D/configs/plugin-yandex-smartcaptcha.json"
configure() { echo "{\"plugin\":{$1}}" > "$CONFIG"; }
KEYS='"site_key":"test-client-key","secret_key":"test-server-key"'
BOTH='"user_login":true,"admin_login":true'
browser off
configure "$KEYS"
browser off
configure "\"site_key\":\"test-client-key\",$BOTH"
browser off
compose logs web | grep 'yandex-smartcaptcha: client or server key is not set' >/dev/null
echo "PASS missing keys are logged"
configure "$KEYS,$BOTH,\"user_invisible\":true"
browser keys
configure "$KEYS,\"admin_login\":true,\"admin_invisible\":true"
browser admin-only
grep -Eq '"user_invisible": *true' "$CONFIG"
grep -Eq '"user_login": *false' "$CONFIG"
grep -q 'test-server-key' "$CONFIG"
echo "PASS settings are written to the config"
configure "$KEYS,\"user_login\":true"
browser visible
