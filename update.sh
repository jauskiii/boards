#!/usr/bin/env bash
# Boards – update to the latest version from GitHub.
#   cd /var/www/boards && sudo bash update.sh
# Pulls the new code, runs database migrations and fixes permissions.
# Your config.php and data are never touched by git (config.php is in .gitignore).
set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$APP_DIR"
[ -f config.php ] || { echo "No config.php – run install.sh first."; exit 1; }
git config --global --add safe.directory "$APP_DIR" 2>/dev/null || true
git -C "$APP_DIR" config core.fileMode false 2>/dev/null || true  # permission changes are not code changes

OLD="$(cat VERSION)"
if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
  echo "You have local changes to tracked files:"; git status --short --untracked-files=no
  echo "Commit or discard them (git stash) and run update.sh again."; exit 1
fi
git pull --ff-only
php bin/migrate.php

if [ "$(id -u)" -eq 0 ]; then
  chown -R root:www-data "$APP_DIR"
  find "$APP_DIR" -type d -exec chmod 755 {} +
  find "$APP_DIR" -type f -exec chmod 644 {} +
  chmod 640 config.php
  chmod 750 install.sh update.sh
fi
echo "Boards updated: $OLD → $(cat VERSION)"
