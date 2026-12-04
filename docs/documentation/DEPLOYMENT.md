# TREVORA production deployment

TREVORA is a PHP/MySQL application. GitHub stores and versions the source, but GitHub Pages cannot execute PHP or provide MySQL. Deploy the repository to a PHP-capable host for the same opening notice, unified role-aware sign-in, administrator dashboard and database-backed functions available in XAMPP.

## Server requirements

- Apache or another PHP-compatible web server
- PHP 8.1 or newer with PDO MySQL and Fileinfo
- MySQL 8 or a compatible MariaDB release
- HTTPS certificate
- A writable `uploads` directory
- Apache `mod_headers` where the security headers in the root `.htaccess` are required

## Production environment

Configure the values documented in `.env.example` through the hosting control panel, PHP-FPM pool, Apache virtual host or deployment platform. The application reads process environment variables and deliberately does not parse a committed `.env` file.

Required values:

- `TREVORA_DB_HOST`
- `TREVORA_DB_PORT`
- `TREVORA_DB_NAME`
- `TREVORA_DB_USER`
- `TREVORA_DB_PASSWORD`

Production safety values:

- `TREVORA_DB_AUTO_CREATE=0`
- `TREVORA_SEED_DEMO_ACCOUNTS=0`
- `TREVORA_ADMIN_NAME`
- `TREVORA_ADMIN_EMAIL`
- `TREVORA_ADMIN_PASSWORD` with at least 12 characters

Never enable demo-account seeding on an internet-accessible deployment.

## Database and first administrator

1. Create an empty MySQL database and a dedicated least-privilege database user in the hosting panel.
2. Give that user the required privileges only for the TREVORA database.
3. Set all database environment variables before the first web request.
4. Set a unique administrator email and long password through the production administrator variables.
5. Open the deployed site. The bootstrap creates the tables in the selected empty database and creates the initial administrator if it does not already exist.
6. Remove the administrator password environment value after the account is confirmed, or rotate it according to the host's secret-management process.

The optional `database/trevora.sql` file documents/imports the database schema for hosts that require a manual phpMyAdmin import.

## Apache/cPanel-style deployment

1. Clone the GitHub repository or upload the release ZIP into the intended document root.
2. Keep the repository's root `.htaccess` file enabled.
3. Confirm direct web access to `config/` and `database/` is denied.
4. Configure the environment values or equivalent secure host settings.
5. Make the subdirectories under `uploads/` writable by PHP while retaining `uploads/.htaccess`, which blocks uploaded PHP execution.
6. Point the HTTPS domain or subdomain to the directory containing `index.php`.
7. Test the opening notice, unified sign-in, each role, logout, administrator access, uploads and mobile layout.

## Required live verification

- The first visit shows the opening notice before authentication.
- Student, Company, Public and Admin accounts use the same sign-in page.
- The Admin role is detected from the authenticated database account; there is no separate public admin login page.
- PHP sessions, CSRF checks and role permissions work over HTTPS.
- MySQL-backed notifications, profiles, listings and admin actions persist after refresh.
- Broken-image fallbacks and local logo/image assets load from the deployed origin.
- No database password, administrator password, `.env` file or user upload is committed to Git.
