# TREVORA — XAMPP Edition

TREVORA is a responsive PHP/MySQL university ecosystem for students, companies, public users and authorized administrators. Version 4.2 adds the requested feature-oriented `frontend`, `backend`, `admin`, `images`, `uploads` and `docs` architecture while preserving the tested XAMPP entry point, unified sign-in, database-driven administrator system, visual Quick Access cards, responsive navigation, notifications and strict role-based access.

## Run locally

1. Start **Apache** and **MySQL** in XAMPP Control Panel.
2. Place this folder at `C:\xampp\htdocs\TREVORA`.
3. Open `http://localhost/TREVORA/`.
4. Students, companies, public members and administrators all use this same sign-in page.

On localhost, the app automatically creates the `trevora_db` database, required tables and local demonstration accounts on the first API request. The default XAMPP database connection is `root` with an empty password. Environment variables `TREVORA_DB_HOST`, `TREVORA_DB_PORT`, `TREVORA_DB_NAME`, `TREVORA_DB_USER`, and `TREVORA_DB_PASSWORD` can override it.

## Main local APIs

- `api/auth.php` — registration, role-aware sign-in, session and logout
- `api/admin.php` — protected administrator statistics, users, content, notices, reports, support, analytics, audit and system settings
- `api/profile.php` — profile CRUD, security and account actions
- `api/notifications.php` — role-aware notification filters, unread counts and read states
- `api/listings.php` — listing create/read/detail/search/update/status/delete with ownership checks
- `api/chat.php` — account-state conversations, messages and owned-message deletion
- `api/reviews.php` — database review create/read/delete
- `api/reports.php` — member safety reports and protected administrator status updates
- `api/search.php` — role-aware global content search
- `api/interactions.php` — service, internship, ride, gaming and event interaction events
- `api/support.php` — ticket create/read/reply/status actions
- `api/upload.php` — validated local image upload

## Modular project structure in 4.2

- `frontend/html` contains stable page entry points for authentication, every member module, profiles, settings, support, policies and error pages. These preserve the requested `.html` URLs and deep-link into the working PHP single-page interface.
- `frontend/css` contains shared design tokens, Liquid Glass utilities, animations, responsive rules and feature styles. `main.css` composes the complete frontend stylesheet.
- `frontend/javascript` exposes named feature modules and a shared TREVORA browser namespace without duplicating session or permission logic.
- `frontend/components` contains reusable navigation, sidebar, footer, notification, chat and loading markup.
- `backend/php` mirrors the requested feature endpoints. Each thin route applies safe module/action defaults through `_bridge.php` and delegates to the canonical CSRF/session-protected API.
- `backend/config` and `backend/middleware` expose the shared database, security, authentication, role, admin and CSRF layers.
- `admin/html`, `admin/css` and `admin/javascript` provide stable administrator deep links and modular assets while keeping Admin on the same sign-in page as every other role.
- `images` contains organized production copies of the TREVORA logo and visual assets. `uploads` is divided by content type and blocks PHP execution through `.htaccess`.
- `docs` contains architecture, schema and routing documentation plus a safe screenshot location.

The canonical runtime stays at `index.php` and `api/*.php`; the modular routes intentionally delegate to it so there is only one source of truth for sessions, CSRF, roles, ownership and MySQL validation.

## Sign-in and roles

- Sign-in requires only the account email and password. PHP securely detects the Student, Company, Public or Admin role from MySQL and opens the correct experience.
- Role choices appear only under Create Account, where new registrations are limited to Student, Company and Public accounts. Administrators are created and controlled internally.
- The legacy `admin.php` address redirects to the unified sign-in page; it no longer contains a separate administrator form.
- The visible navigation, home Quick Access cards, listing data and Upload/Create options are filtered by the authenticated session role.
- Forgot Password records a rate-limited recovery request in MySQL without revealing whether an email address exists.

## Administrator system in 4.2

- Real dashboard statistics, visual quick-access cards, module charts and recent activity are loaded from MySQL.
- The responsive admin sidebar provides Dashboard, Users, Content, Opening Notices, Announcements, Notifications, Reports & Safety, Support Tickets, Analytics, Audit Logs and System Settings.
- User management supports search, filters, full account inspection and confirmed activate, suspend, block and deactivate actions with reasons.
- Content management supports module/status filters, inspection and confirmed hide, restore, close and delete moderation actions.
- Opening notices have a database-backed editor, preview, scheduling/status controls and safe delete confirmation.
- Reports, support tickets and administrator replies have dedicated large, internally scrollable panels.
- Maintenance mode and platform settings are protected by administrator sessions, CSRF verification and audit logging.
- The tables `support_messages`, `reports`, `admin_audit_logs` and `platform_settings` are created automatically, with indexed ownership checks and prepared SQL operations.

## Interface and function updates in 4.2

- Marketplace Books, Electronics, Furniture, Fashion, Sports, Vehicles and Other are visual Quick Access cards with icons, descriptions, live counts and selected states instead of plain buttons.
- The same category-card system is shared by Student Services, Internships, Accommodation, Ride Sharing, Gaming & Esports and Clubs & Events.
- Category cards adapt from multi-column desktop grids to full-width, touch-friendly phone cards without horizontal overflow.
- Profile tabs (My Content, Activity, Saved Items, Reviews, Settings and Security) work through the shared event controller.
- Profile Logout, all modal Close X icons, create-form Cancel and security Cancel actions work on desktop and mobile.
- The mobile Profile and Notification panels keep their close controls inside the safe viewport.
- 320 px and 390 px phone layouts have no document-level horizontal overflow; grids, listing cards, settings and detail modals collapse safely.
- The compact mobile top bar preserves Create, Messages, Notifications and Profile controls with touch-friendly targets.
- The phone sidebar now has a dimmed backdrop, a dedicated Close button, Escape support, ARIA expanded state, body scroll locking and one internal vertical scroll area.
- Messages retain conversation switching on phones through a swipeable contact strip instead of hiding the conversation list.
- Horizontal filter and tab strips remain swipeable while using a cleaner hidden scrollbar treatment.
- The former Administrator portal link and security footer copy are no longer displayed.
- `assets/images/trevora-logo-transparent.png` is used for the favicon, opening notice, authentication brand and authenticated sidebar.

## Production notes

- GitHub is used for source control. GitHub Pages cannot run this PHP/MySQL application; use a PHP 8.1+ and MySQL/MariaDB host for a fully functional live deployment.
- Configure production database credentials and the initial administrator with the environment variables shown in `.env.example`.
- Keep `TREVORA_DB_AUTO_CREATE=0` and `TREVORA_SEED_DEMO_ACCOUNTS=0` on every public deployment. Demonstration accounts are localhost-only by default.
- Serve over HTTPS; secure session cookies are enabled automatically for HTTPS requests.
- Keep the `uploads` directory writable by PHP.
- Review image licences before public or commercial deployment.
- Follow `docs/documentation/DEPLOYMENT.md` for the complete production checklist.
