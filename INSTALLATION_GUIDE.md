# OBE360 — Installation, Transfer & Hosting Deployment Guide

## 1. System Requirements
- **PHP:** `8.1+` (`8.2` or `8.3` recommended for production) with extensions: `pdo_mysql`, `mysqli`, `mbstring`, `json`, `fileinfo`, `openssl`, `session`, `curl` (for CLI HTTP checks).
- **Database:** `MySQL 8.0+` (`InnoDB`, `utf8mb4_unicode_ci`).
- **Web Server:** `Apache 2.4+` with `mod_rewrite`, `mod_headers`, and `AllowOverride All` (or Nginx configured to deny `.sql`, `.md`, `.lock`, `.env*`, `config/`, `includes/`, `backups/`, `scripts/`).

---

## 2. Automated Installation on This Machine (Localhost)

1. Verify MySQL (`MYSQL80` on port `3306`) and Apache (port `80`) are running.
2. Run either:
   - **Browser:** Open `http://localhost/obe360/setup.php` and enter your local MySQL installer credentials.
   - **PowerShell (Interactive Masked Prompt + Full Verification):**
     ```powershell
     powershell -ExecutionPolicy Bypass -File scripts\run_install.ps1
     ```
3. `setup.php` / `install_db.php` automatically:
   - Creates the `obe360` database (`utf8mb4_unicode_ci`).
   - Executes `database.sql` (28 tables + `trg_audit_logs_no_update` & `trg_audit_logs_no_delete`).
   - Provisions a dedicated least-privilege runtime DB user (`obe360_app`) with `SELECT, INSERT` only on `audit_logs` and `SELECT, INSERT, UPDATE, DELETE` on operational tables.
   - Seeds the complete demo dataset (hashed with `password_hash()`).
   - Writes `config/env.local.php` and locks installation with `config/.installed.lock`.

---

## 3. Running on Another Computer (XAMPP / WAMP / Laragon / Linux LAMP)

1. Copy the `obe360/` project folder (excluding `config/env.local.php`, `.env`, `config/.installed.lock`, and `backups/*.sql`) to the target computer's web root (e.g., `htdocs/obe360` or `/var/www/html/obe360`).
2. Ensure Apache `AllowOverride All` is enabled so `.htaccess` protections apply.
3. Visit `http://<target-host>/obe360/setup.php` (or run `php scripts/install_db.php` on the target host) and supply the target machine's MySQL admin account.
4. `BASE_URL` auto-detects from the target web server path—no manual path edits required.

---

## 4. Deploying to a Shared or Cloud PHP/MySQL Hosting Server

Because shared/managed hosting providers often prohibit creating new MySQL databases/users via web scripts:

1. Upload the project files to your hosting document root (or subdirectory), **excluding** `config/.installed.lock`, `config/env.local.php`, and `DEMO_CREDENTIALS.local.md`.
2. In your hosting control panel (cPanel / Plesk / Managed MySQL):
   - Create a MySQL 8+ database (e.g., `prod_obe360`) with `utf8mb4_unicode_ci`.
   - Create a dedicated MySQL user with `SELECT, INSERT, UPDATE, DELETE` privileges (and `SELECT, INSERT` only on `audit_logs` if supported).
   - Import `database.sql` into the database (via phpMyAdmin or `mysql` CLI).
3. Copy `.env.example` to `.env` in the project root and configure:
   - `APP_ENV=production`
   - `APP_BASE_URL=` *(blank if hosted at domain root, or `/subpath` if hosted in a subfolder)*
   - `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`
4. Create `config/.installed.lock` (empty JSON `{}` or status JSON) and remove or restrict `setup.php` in production.
5. Configure HTTPS (`TLS`) at the web server/load balancer so session cookies automatically inherit `Secure` flag, and set `display_errors = Off` in PHP.

---

## 5. Backup & Recovery

- **Backup:** Run `powershell -ExecutionPolicy Bypass -File scripts\backup_db.ps1` (outputs consistent InnoDB dump into protected `backups/`).
- **Restore:** Run `powershell -ExecutionPolicy Bypass -File scripts\restore_db.ps1 -BackupFile backups\<file>.sql`.
