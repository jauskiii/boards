#!/usr/bin/env bash
# Boards installer for Debian / Ubuntu (Apache + MariaDB/MySQL + PHP).
#
#   sudo git clone https://github.com/<you>/boards.git /var/www/boards
#   cd /var/www/boards
#   sudo bash install.sh          # install
#   sudo bash install.sh doctor   # check what is wrong if the site does not open
#
# Every step is printed. If something fails you see which step, and the full
# log is in /var/log/boards-install.log.
set -uo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
LOG=/var/log/boards-install.log
STEP=""
B='\e[1m'; G='\e[32m'; R='\e[31m'; Y='\e[33m'; C='\e[36m'; N='\e[0m'

step() { STEP="$1"; printf "\n${B}${C}[%s] %s${N}\n" "$2" "$1"; echo "=== $1" >>"$LOG"; }
ok()   { printf "  ${G}✔${N} %s\n" "$*"; }
warn() { printf "  ${Y}!${N} %s\n" "$*"; }
info() { printf "    %s\n" "$*"; }
fail() {
  printf "\n  ${R}✘ FAILED: %s${N}\n" "$STEP"
  [ -n "${1:-}" ] && printf "  ${R}%s${N}\n" "$1"
  printf "\n  Last lines of the log (%s):\n" "$LOG"
  tail -n 15 "$LOG" | sed 's/^/    | /'
  printf "\n  Fix the problem and run ${B}sudo bash install.sh${N} again,\n"
  printf "  or send the output of ${B}sudo bash install.sh doctor${N}.\n\n"
  exit 1
}
run() { echo "+ $*" >>"$LOG"; "$@" >>"$LOG" 2>&1; }   # quiet, logged
ask() { local p="$1" d="${2:-}" v; read -rp "  $p${d:+ [$d]}: " v </dev/tty; echo "${v:-$d}"; }

[ "$(id -u)" -eq 0 ] || { echo "Run with sudo:  sudo bash install.sh"; exit 1; }
touch "$LOG" && chmod 600 "$LOG"
cd "$APP_DIR" || exit 1

# ---------- DB client helper (mariadb or mysql, socket or root password) ----------
DBCLI=""
db_root() { if [ -n "${DB_ROOT_PASS:-}" ]; then MYSQL_PWD="$DB_ROOT_PASS" "$DBCLI" -uroot "$@"; else "$DBCLI" "$@"; fi; }
find_dbcli() { DBCLI="$(command -v mariadb || command -v mysql || true)"; }

# ---------- web self-test ----------
http_test() {   # $1 = path, $2 = optional Host header
  local hdr=() code body
  [ -n "${2:-}" ] && hdr=(-H "Host: $2")
  body="$(curl -s -m 10 "${hdr[@]}" -w '\n%{http_code}' "http://127.0.0.1$1" 2>>"$LOG")"
  code="${body##*$'\n'}"; body="${body%$'\n'*}"
  echo "$code"
  if [ "$code" = 200 ] && grep -q 'Sign in' <<<"$body"; then return 0; fi
  if grep -q '<?php' <<<"$body"; then echo "PHP_NOT_RUNNING"; fi
  return 1
}

# =====================================================================
if [ "${1:-}" = "doctor" ]; then
  echo -e "\n${B}Boards doctor${N}  ($APP_DIR, v$(cat VERSION))\n"
  . /etc/os-release 2>/dev/null && ok "OS: $PRETTY_NAME"
  command -v php >/dev/null && ok "PHP $(php -r 'echo PHP_VERSION;')" || warn "PHP not installed"
  for m in pdo_mysql mbstring; do php -m 2>/dev/null | grep -qi "^$m$" && ok "PHP module $m" || warn "PHP module $m MISSING"; done
  [ -f config.php ] && ok "config.php exists" || warn "config.php missing – app not installed (run sudo bash install.sh)"
  [ -f config.php ] && php bin/doctor.php
  if command -v apache2ctl >/dev/null; then
    systemctl is-active --quiet apache2 && ok "Apache running" || warn "Apache NOT running (systemctl status apache2)"
    apache2ctl -M 2>/dev/null | grep -q php && ok "Apache PHP module loaded" || warn "Apache has NO PHP module – .php files will not run (try: sudo a2enmod php\$(php -r 'echo PHP_MAJOR_VERSION.\".\".PHP_MINOR_VERSION;') && sudo systemctl restart apache2)"
    apache2ctl -M 2>/dev/null | grep -q rewrite && ok "mod_rewrite" || warn "mod_rewrite off"
    [ -f /etc/apache2/conf-enabled/boards.conf ] && ok "Sub-folder config enabled: $(grep -m1 Alias /etc/apache2/conf-enabled/boards.conf)"
    [ -f /etc/apache2/sites-enabled/boards.conf ] && ok "Own site enabled: $(grep -m1 ServerName /etc/apache2/sites-enabled/boards.conf)"
    apache2ctl configtest >>"$LOG" 2>&1 && ok "Apache config test OK" || warn "Apache config test FAILED (apache2ctl configtest)"
  else warn "Apache not installed"; fi
  systemctl is-active --quiet nginx 2>/dev/null && warn "nginx is running – it may be serving port 80 instead of Apache"
  P=$(grep -m1 '^Alias' /etc/apache2/conf-enabled/boards.conf 2>/dev/null | awk '{print $2}')
  D=$(grep -m1 ServerName /etc/apache2/sites-enabled/boards.conf 2>/dev/null | awk '{print $2}')
  if [ -n "$P" ]; then r=$(http_test "$P/login.php") && ok "http://127.0.0.1$P/ opens the sign-in page" || warn "http://127.0.0.1$P/login.php → $r"; fi
  if [ -n "$D" ]; then r=$(http_test "/login.php" "$D") && ok "$D opens the sign-in page" || warn "$D/login.php → $r"; fi
  echo -e "\n  Server IP: $(hostname -I | awk '{print $1}')   Log: $LOG\n"
  exit 0
fi

# =====================================================================
clear 2>/dev/null || true
echo -e "${B}"
echo "  ┌──────────────────────────────────────┐"
echo "  │   Boards installer  v$(cat VERSION)$(printf '%*s' $((16 - $(wc -c <VERSION))) '')│"
echo "  └──────────────────────────────────────┘${N}"
echo "  Folder: $APP_DIR"
echo "  Log:    $LOG"

if [ -f config.php ]; then
  echo -e "\n  ${Y}Boards is already installed here (config.php exists).${N}"
  echo "  • Check it:   sudo bash install.sh doctor"
  echo "  • Update it:  sudo bash update.sh"
  echo "  • Start over: delete config.php and the database, then run this again."
  exit 0
fi

step "Questions" "1/7"
IP="$(hostname -I | awk '{print $1}')"
echo "  Where should Boards open?"
echo "    1) http://$IP/boards     – sub-folder of this server (works right away)"
echo "    2) http://boards.example.com – its own domain or subdomain (DNS must point here)"
echo "    3) I set up the web server myself"
MODE="$(ask "Choose 1, 2 or 3" 1)"
case "$MODE" in
  1) URLPATH="$(ask "URL path" /boards)"; URLPATH="/${URLPATH#/}"; URLPATH="${URLPATH%/}";;
  2) DOMAIN="$(ask "Domain name (e.g. boards.mysite.fi)")"; [ -n "$DOMAIN" ] || { echo "Domain is required"; exit 1; };;
  3) ;;
  *) echo "Choose 1, 2 or 3"; exit 1;;
esac
echo
DB_NAME="$(ask "Database name" boards)"
DB_USER="$(ask "Database user" boards)"
echo
ADMIN="$(ask "Admin username" admin)"
ADMIN_NAME="$(ask "Admin display name" "$ADMIN")"
while true; do
  read -rsp "  Admin password (8+ chars): " P1 </dev/tty; echo
  read -rsp "  Again: " P2 </dev/tty; echo
  [ "$P1" != "$P2" ] && { warn "Passwords do not match"; continue; }
  [ ${#P1} -lt 8 ] && { warn "Too short"; continue; }
  break
done
echo
echo -e "  ${B}Summary${N}"
case "$MODE" in 1) info "Address:  http://$IP$URLPATH/";; 2) info "Address:  http://$DOMAIN/";; 3) info "Address:  (you configure the web server)";; esac
info "Database: $DB_NAME  (user $DB_USER, random password)"
info "Admin:    $ADMIN"
info "Builds:   $(ls templates/*.json 2>/dev/null | wc -l) templates will be imported"
[ "$(ask "Start installing? (y/n)" y)" = "y" ] || { echo "Cancelled."; exit 0; }

# ---------------------------------------------------------------------
step "Installing packages (Apache, PHP, MariaDB, git)" "2/7"
find_dbcli
pkgs=(apache2 php libapache2-mod-php php-mysql php-mbstring git curl)
[ -z "$DBCLI" ] && pkgs+=(mariadb-server)
need=(); for p in "${pkgs[@]}"; do dpkg -s "$p" >/dev/null 2>&1 || need+=("$p"); done
if [ ${#need[@]} -gt 0 ]; then
  info "Installing: ${need[*]} (this can take a minute)"
  run apt-get update || fail "apt-get update failed"
  DEBIAN_FRONTEND=noninteractive run apt-get install -y "${need[@]}" || fail "apt-get install failed"
fi
find_dbcli
PHPV="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
php -r 'exit(version_compare(PHP_VERSION,"8.1.0",">=")?0:1);' || fail "PHP $PHPV is too old – Boards needs PHP 8.1 or newer (Debian 12 / Ubuntu 22.04 or newer)."
ok "PHP $PHPV, Apache $(apache2 -v 2>/dev/null | awk -F/ 'NR==1{print $2}' | awk '{print $1}'), $(basename "$DBCLI")"

# ---------------------------------------------------------------------
step "Creating the database" "3/7"
systemctl enable --now mariadb >>"$LOG" 2>&1 || systemctl enable --now mysql >>"$LOG" 2>&1 || true
if ! db_root -e "SELECT 1" >>"$LOG" 2>&1; then
  warn "Could not log in to the database server as root without a password."
  read -rsp "  Database root password: " DB_ROOT_PASS </dev/tty; echo
  db_root -e "SELECT 1" >>"$LOG" 2>&1 || fail "Database root login failed – wrong password, or MariaDB/MySQL is not running (systemctl status mariadb)."
fi
DB_PASS="$(tr -dc 'A-Za-z0-9' </dev/urandom | head -c 32)"
db_root >>"$LOG" 2>&1 <<SQL || fail "Creating the database or user failed."
CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
FLUSH PRIVILEGES;
SQL
ok "Database '$DB_NAME' and user '$DB_USER' ready"

# ---------------------------------------------------------------------
step "Setting up Boards (tables, admin, build templates)" "4/7"
out="$(BOARDS_ADMIN_PASS="$P1" BOARDS_DB_PASS="$DB_PASS" php bin/install.php \
  --db-host=localhost --db-name="$DB_NAME" --db-user="$DB_USER" \
  --admin="$ADMIN" --admin-name="$ADMIN_NAME" --templates=all 2>&1)"
rc=$?; echo "$out" >>"$LOG"
[ $rc -eq 0 ] || fail "$out"
unset P1 P2
ok "$out"

# ---------------------------------------------------------------------
step "File permissions" "5/7"
chown -R root:www-data "$APP_DIR"
find "$APP_DIR" -path "$APP_DIR/.git" -prune -o -type d -exec chmod 755 {} +
find "$APP_DIR" -path "$APP_DIR/.git" -prune -o -type f -exec chmod 644 {} +
chmod 640 config.php; chmod 750 install.sh update.sh
git config --global --add safe.directory "$APP_DIR" 2>/dev/null || true
git -C "$APP_DIR" config core.fileMode false 2>/dev/null || true
ok "config.php readable only by root and the web server"

# ---------------------------------------------------------------------
step "Configuring Apache" "6/7"
if [ "$MODE" = 3 ]; then
  ok "Skipped – point your web server's document root (or an alias) to $APP_DIR"
else
  systemctl is-active --quiet nginx 2>/dev/null && warn "nginx is running on this server – if it owns port 80, Apache cannot serve Boards."
  run a2enmod rewrite headers || fail "a2enmod failed"
  if ! apache2ctl -M 2>/dev/null | grep -q php; then
    info "Enabling PHP for Apache"
    run a2dismod mpm_event; run a2enmod mpm_prefork; run a2enmod "php$PHPV" || fail "Could not enable the Apache PHP module (php$PHPV)."
  fi
  BLOCK="<Directory $APP_DIR>
    AllowOverride All
    Require all granted
    DirectoryIndex index.php
</Directory>
<DirectoryMatch \"^$APP_DIR/(lib|bin|templates|data|\\.git)\">
    Require all denied
</DirectoryMatch>"
  if [ "$MODE" = 2 ]; then
    cat > /etc/apache2/sites-available/boards.conf <<EOF
<VirtualHost *:80>
    ServerName $DOMAIN
    DocumentRoot $APP_DIR
$BLOCK
    ErrorLog \${APACHE_LOG_DIR}/boards_error.log
    CustomLog \${APACHE_LOG_DIR}/boards_access.log combined
</VirtualHost>
EOF
    run a2ensite boards || fail "a2ensite failed"
  else
    printf 'Alias %s %s\n%s\n' "$URLPATH" "$APP_DIR" "$BLOCK" > /etc/apache2/conf-available/boards.conf
    run a2enconf boards || fail "a2enconf failed"
  fi
  run apache2ctl configtest || fail "Apache configuration test failed – see the log."
  run systemctl restart apache2 || fail "Apache did not restart (systemctl status apache2)."
  ok "Apache configured and restarted"
fi

# ---------------------------------------------------------------------
step "Testing that the site opens" "7/7"
if [ "$MODE" = 1 ]; then
  r=$(http_test "$URLPATH/login.php") && ok "Sign-in page works at http://127.0.0.1$URLPATH/" \
    || { warn "Self-test got: $r"; [[ "$r" == *PHP_NOT_RUNNING* ]] && warn "Apache sends PHP code as text – PHP module is not active."; }
elif [ "$MODE" = 2 ]; then
  r=$(http_test "/login.php" "$DOMAIN") && ok "Sign-in page works for $DOMAIN" || warn "Self-test got: $r"
else
  ok "Skipped"
fi

echo
echo -e "${B}${G}  Boards is installed!${N}"
case "$MODE" in
  1) echo -e "  Open:   ${B}http://$IP$URLPATH/${N}   (or your domain + $URLPATH)";;
  2) echo -e "  Open:   ${B}http://$DOMAIN/${N}"
     echo    "  HTTPS:  sudo apt install certbot python3-certbot-apache && sudo certbot --apache -d $DOMAIN";;
esac
echo "  Login:  $ADMIN"
echo "  Update: cd $APP_DIR && sudo bash update.sh"
echo "  Problems? sudo bash install.sh doctor"
echo
