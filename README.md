# Boards

A self-hosted, Milanote-style board app in PHP + MySQL/MariaDB. Built for ESO build guides first, but the boards work for anything.

- **Folders → boards → cards:** notes, lists, tables, links, title cards, board links and setup pickers. Drag cards around or use the reading view.
- **Users and sharing:** the admin creates accounts. Folders are shared per user, either "can view" or "can edit".
- **Build templates:** ready-made builds in `templates/*.json`. Anyone can copy one into their own folder with **New from build template**.
- **Setup picker:** in a template folder the owner picks a setup (e.g. Grave Lord or Ardent Flame). Boards and cards tagged for other setups are hidden.
- **"Why?" notes:** a line `?? Question | answer` in any card becomes a fold-out explanation.
- **ESO-Hub links:** `{Name}` in a card becomes a link (`assets/links.js`).

Requirements: PHP 8.1+, `pdo_mysql`, `mbstring`, MySQL 5.7+/MariaDB 10.3+, Apache (with `AllowOverride All`) or Nginx.

---

## 1. Put it on GitHub (once)

```bash
cd boards
git init && git add . && git commit -m "Boards 1.0.0"
git branch -M main
git remote add origin https://github.com/<you>/boards.git
git push -u origin main
```

A private repo works too. The server then needs a deploy key or token to pull.

## 2. Install on the server (Debian / Ubuntu)

```bash
sudo git clone https://github.com/<you>/boards.git /var/www/boards
cd /var/www/boards
sudo bash install.sh
```

The script asks a few questions, then:

1. Installs anything missing (Apache, MariaDB, PHP, git).
2. Creates the database and a DB user with a random password.
3. Writes `config.php` (not in git, readable only by root + www-data).
4. Creates your admin account and imports both ESO build templates.
5. Sets up Apache, either as its own domain (`boards.example.com`) or as a sub-folder (`example.com/boards`).

For HTTPS on your own domain: `sudo certbot --apache -d boards.example.com`

Every step is printed as it runs, and at the end the script checks that the sign-in page really opens. If something fails, it names the step, shows the error and keeps a full log in `/var/log/boards-install.log`.

**Site does not open?** Run `sudo bash install.sh doctor`. It checks PHP, the database connection, users, the Apache PHP module, the site config, and whether the sign-in page loads.

### Shared hosting / no shell

Upload the files, create an empty MySQL database in the host's panel, then open `https://your-site/boards/install.php` and fill in the form.

## 3. Update later

Push changes to GitHub, then on the server:

```bash
cd /var/www/boards && sudo bash update.sh
```

It runs `git pull`, applies database migrations (`bin/migrate.php`) and fixes permissions. Your `config.php` and data are never touched.

## Daily use

| Task | Where |
|---|---|
| Add users, reset passwords | Account menu (top-right avatar) → Users (admins only) |
| Share a folder | Share button, or the ⋯ next to the folder |
| New build from a template | Sidebar → **+ New from build template** |
| Choose the build setup | Picker card on the folder's Overview board (folder owner only) |
| Re-tidy a board | **Tidy** in the left toolbar |

## Templates

A template is one JSON file in `templates/`:

```json
{
  "slug": "eso-dps-beam",
  "name": "ESO Beam DPS build",
  "description": "…",
  "source": "https://…",
  "default_choice": "as",
  "boards": [
    { "name": "Overview", "only": "", "cards": [
      { "type": "picker", "title": "Choose your setup", "body": "as | Assassination | Arcanist / Templar / Nightblade | 145k\n…", "color": "#c99a2e", "only": "", "w": 300 },
      { "type": "list", "title": "Front bar", "body": "{Shield Throw} | taunt\n?? Why? | Because…", "color": "#3b63c4", "only": "gl,af", "w": 300 }
    ]}
  ]
}
```

- `only`: a comma list of picker keys. The board or card only shows for those choices. Empty means it always shows.
- Card types: `note`, `list` (`Name | text` per line), `table` (first line is the header, `|` between columns), `link` (URL on the first line), `title`, `boards` (board names that become links), `picker`.
- Drop a new JSON file into `templates/`, push, and run `update.sh`. It then shows up in **New from build template**.
- From the command line: `php bin/import-template.php <slug> <username>`.

Planned next: building templates automatically from a build guide URL.

## Files

```
index.php  login.php  logout.php  api.php  install.php
lib/       bootstrap, db (MySQL + SQLite), schema (migrations), auth, templates, installer
bin/       install.php, migrate.php, import-template.php   (CLI only)
assets/    app.js, app.css, links.js
templates/ build templates (JSON)
install.sh update.sh
```

`lib/`, `bin/` and `templates/` are blocked from the web by `.htaccess` and the Apache config written by `install.sh`. For Nginx, deny those paths and `config.php` yourself.

## Local test without MySQL

```bash
BOARDS_ADMIN_PASS=test1234 php bin/install.php --driver=sqlite --admin=admin
php -S 127.0.0.1:8080
```
"# boards" 
