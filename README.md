# VirtualVPS

A PHP 8.1+ and SQLite dashboard prototype for VPS administration concepts. The dashboard includes an overview, services, users, firewall rules, cron jobs, databases, DNS records, logs, and resource settings.

**Demo only:** controls and metrics are stored in SQLite and are simulated. The app does not run system commands, modify operating-system users, configure a firewall, create real databases/DNS records, or schedule cron jobs. Do not treat demo data as live VPS state.

## Requirements

- PHP 8.1 or later
- PDO SQLite (`pdo_sqlite`)

## Run locally

Set a panel password in the environment, then launch PHP's development server:

```sh
export VPS_PANEL_PASSWORD='use-a-unique-password'
php -S 127.0.0.1:8080
```

Open <http://127.0.0.1:8080>. On first use, the app creates `data/vps.sqlite` and seeds sample records. Ensure the PHP process can write to `data/`. The SQLite database and application data are excluded from Git.

The password is supplied through `VPS_PANEL_PASSWORD`; there is no default password. Login uses an HTTP-only, SameSite session cookie, and state-changing API requests require a CSRF token. Use HTTPS and a production-grade PHP web server before exposing even this prototype beyond localhost.

## Project layout

```text
api.php              Authenticated JSON API (simulated state only)
config.php           Session and application configuration
db.php               SQLite schema, seed data, and audit-log helper
index.php            Bootstrap dashboard shell
login.php            Password-protected login
logout.php           Session logout
assets/css/style.css Dashboard styles
assets/js/app.js     Dashboard views and API interactions
data/                Runtime SQLite database (ignored by Git)
```
