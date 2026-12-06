#!/usr/bin/env bash
# Boards – one-shot installer for Debian / Ubuntu with Apache + MariaDB.
#
#   sudo git clone https://github.com/<you>/boards.git /var/www/boards
#   cd /var/www/boards && sudo bash install.sh
#
# Installs missing packages, creates the database + DB user with a random
# password, writes config.php, creates your admin account, imports the build
# templates and sets up Apache (own domain or a /boards sub-folder).
set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
c_ok(){ printf '\e[32m✔ %s\e[0m\n' "$*"; }
c_info(){ printf '\e[36m➜ %s\e[0m\n' "$*"; }
die(){ printf '\e[31m✘ %s\e[0m\n' "$*" >&2; exit 1; }

[ "$(id -u)" -eq 0 ] || die "Run with sudo: sudo bash install.sh"
[ -f "$APP_DIR/index.php" ] || die "Run this from the Boards folder."
[ ! -f "$APP_DIR/config.php" ] || die "config.php already exists – Boards is installed. Use: sudo bash update.sh"

echo
echo "  Boards installer  ($(cat "$APP_DIR/VERSION"))"
echo "  Folder: $APP_DIR"
echo

# ---------- questions ----------
read -rp "Database name [boards]: " DB_NAME;  DB_NAME=${DB_NAME:-boards}
read -rp "Database user [boards]: " DB_USER;  DB_USER=${DB_USER:-boards}
read -rp "Admin username [admin]: " ADMIN;    ADMIN=${ADMIN:-admin}
read -rp "Admin display name [$ADMIN]: " ADMIN_NAME; ADMIN_NAME=${ADMIN_NAME:-$ADMIN}
while true; do
  read -rsp "Admin password (8+ chars): " P1; echo
  read -rsp "Again: " P2; echo
  [ "$P1" = "$P2" ] || { echo "Passwords do not match."; continue; }
  [ ${#P1} -ge 8 ] || { echo "Too short."; continue; }
  break
done
echo
echo "How should Apache serve Boards?"
echo "  1) Own domain / subdomain   e.g. boards.example.com"
echo "  2) Sub-folder of the existing site   e.g. https://example.com/boards"
echo "  3) Skip – I configure the web server myself"
read -rp "Choose [2]: " MODE; MODE=${MODE:-2}
if [ "$MODE" = "1" ]; then
  read -rp "Domain name: " DOMAIN; [ -n "$DOMAIN" ] || die "Domain is required."
elif [ "$MODE" = "2" ]; then
  read -rp "URL path [/boards]: " URLPATH; URLPATH=${URLPATH:-/boards}
fi

# ---------- packages ----------
need=()
for p in apache2 mariadb-server php libapache2-mod-php php-mysql php-mbstring git; do
  dpkg -s "$p" >/dev/null 2>&1 || need+=("$p")
done
if [ ${#need[@]} -gt 0 ]; then
  c_info "Installing: ${need[*]}"
  apt-get update -qq
  DEBIAN_FRONTEND=noninteractive apt-get install -y -qq "${need[@]}"
fi
c_ok "Packages ready (PHP $(php -r 'echo PHP_VERSION;'))"
php -r 'exit(version_compare(PHP_VERSION,"8.1.0",">=")?0:1);' || die "PHP 8.1 or newer is needed."

# ---------- database ----------
systemctl enable --now mariadb >/dev/null 2>&1 || true
DB_PASS="$(tr -dc 'A-Za-z0-9' </dev/urandom | head -c 32)"
mariadb <<SQL
CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
FLUSH PRIVILEGES;
SQL
c_ok "Database '$DB_NAME' and user '$DB_USER' ready"

# ---------- app ----------
BOARDS_ADMIN_PASS="$P1" BOARDS_DB_PASS="$DB_PASS" php "$APP_DIR/bin/install.php" \
  --db-host=localhost --db-name="$DB_NAME" --db-user="$DB_USER" \
  --admin="$ADMIN" --admin-name="$ADMIN_NAME" --templates=all
unset P1 P2

chown -R root:www-data "$APP_DIR"
find "$APP_DIR" -type d -exec chmod 755 {} +
find "$APP_DIR" -type f -exec chmod 644 {} +
chmod 640 "$APP_DIR/config.php"
chmod 750 "$APP_DIR/install.sh" "$APP_DIR/update.sh"
git config --global --add safe.directory "$APP_DIR" 2>/dev/null || true
git -C "$APP_DIR" config core.fileMode false 2>/dev/null || true  # permission changes are not code changes
c_ok "Files and permissions set (config.php readable only by root + www-data)"

# ---------- apache ----------
a2enmod -q rewrite headers >/dev/null
BLOCK="    <Directory $APP_DIR>
        AllowOverride All
        Require all granted
    </Directory>
    <DirectoryMatch \"^$APP_DIR/(lib|bin|templates|data|\\.git)\">
        Require all denied
    </DirectoryMatch>"
if [ "$MODE" = "1" ]; then
  cat > /etc/apache2/sites-available/boards.conf <<EOF
<VirtualHost *:80>
    ServerName $DOMAIN
    DocumentRoot $APP_DIR
$BLOCK
    ErrorLog \${APACHE_LOG_DIR}/boards_error.log
    CustomLog \${APACHE_LOG_DIR}/boards_access.log combined
</VirtualHost>
EOF
  a2ensite -q boards >/dev/null
  URL="http://$DOMAIN/"
elif [ "$MODE" = "2" ]; then
  cat > /etc/apache2/conf-available/boards.conf <<EOF
Alias $URLPATH $APP_DIR
$BLOCK
EOF
  a2enconf -q boards >/dev/null
  URL="http://$(hostname -I | awk '{print $1}')$URLPATH/"
fi
if [ "$MODE" != "3" ]; then
  apache2ctl configtest >/dev/null 2>&1 || die "Apache config test failed – run: apache2ctl configtest"
  systemctl reload apache2
  c_ok "Apache configured"
fi

echo
c_ok "Boards is installed!"
[ "$MODE" != "3" ] && echo "   Open: $URL"
[ "$MODE" = "1" ] && echo "   HTTPS: sudo apt install certbot python3-certbot-apache && sudo certbot --apache -d $DOMAIN"
echo "   Update later: cd $APP_DIR && sudo bash update.sh"
echo
