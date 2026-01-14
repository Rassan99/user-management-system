PHP + MySQL AJAX User Management

Overview

This repository contains a compact PHP + MySQL application demonstrating an AJAX-driven user management interface. Features:

- AJAX login (no full page reload)
- Users management: list, add, edit, delete (AJAX)
- Action logging (login, add, edit, delete)

Quick start (local)

Requirements

- PHP 7.4+ with PDO and PDO MySQL
- MySQL or MariaDB

Install the database schema

1. Configure database credentials in `config.php` or provide environment variables.
2. Import the schema:

```bash
mysql -u your_db_user -p < db.sql
```

Create initial admin user

Run the setup script once to create the initial admin account:

```bash
php setup.php
```

Default credentials after running the script:

- Username: {{Username}}
- Password: {{Password}}

Serve locally

From the project directory:

```bash
php -S localhost:8000 -t .
```

Then open http://localhost:8000/index.php in your browser. Use the same hostname for both the page and API calls (localhost vs 127.0.0.1) to ensure session cookies work correctly.

Files

- `db.sql` — SQL schema
- `config.php` — application configuration (DB connection)
- `setup.php` — creates initial admin user
- `index.php` — login page
- `users.php` — users and logs UI
- `api.php` — AJAX backend (JSON responses)
- `logout.php` — logout
- `assets/` — CSS and JS
- `tests/integration.php` — basic end-to-end test script

Security

- Passwords use PHP's `password_hash` and `password_verify`.
- For production, run behind HTTPS and set secure environment configuration.
