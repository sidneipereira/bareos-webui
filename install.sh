#!/bin/sh
# Installs the "Wizard" module into bareos-webui.
# Usage (on the webui/Director server, as root):   sh install.sh
# Run it again after upgrading the bareos-webui package (the upgrade
# overwrites config/application.config.php).
set -eu

WEBUI_DIR="${WEBUI_DIR:-/usr/share/bareos-webui}"
HELPER=/usr/local/sbin/bareos-webui-confwriter
RESTART_SD=/usr/local/sbin/bareos-webui-restart-sd
SUDOERS=/etc/sudoers.d/bareos-webui-wizard
SRC="$(cd "$(dirname "$0")" && pwd)"

die() { echo "ERROR: $*" >&2; exit 1; }

[ "$(id -u)" -eq 0 ] || die "run as root."
[ -f "$WEBUI_DIR/config/application.config.php" ] || die "bareos-webui not found in $WEBUI_DIR (set WEBUI_DIR=...)."
command -v php >/dev/null || die "php (CLI) not found. Install php-cli."
command -v sudo >/dev/null || die "sudo not found. Install the sudo package."
id bareos >/dev/null 2>&1 || die "user 'bareos' does not exist."

# Web server user (www-data on Debian/Ubuntu, apache on RHEL, wwwrun on SUSE)
WEB_USER="${WEB_USER:-}"
if [ -z "$WEB_USER" ]; then
    for u in www-data apache wwwrun nginx; do
        if id "$u" >/dev/null 2>&1; then WEB_USER=$u; break; fi
    done
fi
[ -n "$WEB_USER" ] || die "could not detect the web server user (set WEB_USER=...)."
echo "Web server user: $WEB_USER"

# 1. Module
rm -rf "$WEBUI_DIR/module/Wizard"
cp -r "$SRC/module/Wizard" "$WEBUI_DIR/module/Wizard"
chown -R root:root "$WEBUI_DIR/module/Wizard"
find "$WEBUI_DIR/module/Wizard" -type d -exec chmod 755 {} +
find "$WEBUI_DIR/module/Wizard" -type f -exec chmod 644 {} +

# 2. Register the module
APP_CONF="$WEBUI_DIR/config/application.config.php"
if ! grep -q "'Wizard'" "$APP_CONF"; then
    cp "$APP_CONF" "$APP_CONF.bak-wizard"
    sed -i "s/^\([[:space:]]*\)'Api'$/\1'Api',\n\1'Wizard'/" "$APP_CONF"
    grep -q "'Wizard'" "$APP_CONF" || die "could not register the module in $APP_CONF; add 'Wizard' to the \$modules list manually."
fi

# 3. Privileged helpers
install -o root -g root -m 0755 "$SRC/helper/bareos-webui-confwriter" "$HELPER"
# Storage Daemon restart script (bareos-sd has no reload). The service name is baked in.
SD_SERVICE=""
for s in bareos-storage.service bareos-sd.service; do
    if systemctl cat "$s" >/dev/null 2>&1; then SD_SERVICE=$s; break; fi
done
if [ -n "$SD_SERVICE" ]; then
    TMP=$(mktemp)
    sed "s/@SD_SERVICE@/$SD_SERVICE/" "$SRC/helper/bareos-webui-restart-sd" > "$TMP"
    install -o root -g root -m 0755 "$TMP" "$RESTART_SD"
    rm -f "$TMP"
else
    echo "WARNING: Storage Daemon service not found; backup locations can be created but bareos-sd must be restarted manually."
fi

# 4. sudo rules: the web server may only run the helper (as user bareos)
#    and the fixed Storage Daemon restart script (as root, no arguments).
TMP=$(mktemp)
printf '%s ALL=(bareos) NOPASSWD: %s\n' "$WEB_USER" "$HELPER" > "$TMP"
[ -n "$SD_SERVICE" ] && printf '%s ALL=(root) NOPASSWD: %s\n' "$WEB_USER" "$RESTART_SD" >> "$TMP"
visudo -cf "$TMP" >/dev/null || { rm -f "$TMP"; die "invalid sudo rule."; }
install -o root -g root -m 0440 "$TMP" "$SUDOERS"
rm -f "$TMP"

# 5. The bareos user must be able to create configuration files
for d in client fileset schedule job storage; do
    dir=/etc/bareos/bareos-dir.d/$d
    [ -d "$dir" ] || { mkdir -p "$dir"; chown bareos:bareos "$dir"; }
    if ! su -s /bin/sh bareos -c "test -w '$dir'"; then
        echo "WARNING: user bareos cannot write to $dir. Fix with: chown bareos:bareos $dir"
    fi
done
if ! su -s /bin/sh bareos -c "test -w /etc/bareos/bareos-sd.d/device"; then
    echo "WARNING: user bareos cannot write to /etc/bareos/bareos-sd.d/device (needed for backup locations)."
fi

# 6. Quick helper test (preview mode, writes nothing)
echo '{"mode":"preview","client":{"name":"test-fd","address":"127.0.0.1"}}' \
    | su -s /bin/sh "$WEB_USER" -c "sudo -n -u bareos $HELPER" >/dev/null \
    && echo "Helper OK." \
    || echo "WARNING: the helper test failed. See the README, section Troubleshooting."

echo
echo "Installed. Reload the webui in your browser: the 'Wizard' menu appears next to Analytics."
