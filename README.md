# TREVORA

TREVORA is an academic web platform for university communities. Students, companies and public members can use a common sign-in flow to discover and manage role-appropriate listings. An administrator interface handles content moderation and support.

## Campus workflows

| Area | Implemented workflows |
| --- | --- |
| Listings and discovery | Marketplace, student services, internships, accommodation, rides, gaming and clubs/events |
| Account tools | Profiles, global search, notifications, conversations and reviews |
| Administration | Member status, content moderation, opening notices, reports, support tickets and audit records |

The browser interface uses HTML, CSS and JavaScript. The shared PHP entry point and JSON endpoints use sessions, CSRF validation and role or ownership checks for protected operations. MySQL/MariaDB stores accounts, listings and associated activity, with images stored in the local upload directories.

## My contribution

I worked on frontend development and software testing in a five-person academic team. The full platform, backend and database reflect the team's work.

## Run this edition locally

1. Use PHP 8.x with `pdo_mysql`, `fileinfo` and `mbstring`, plus MariaDB or MySQL. XAMPP provides an Apache-based setup on Windows.
2. Copy the project into `htdocs/TREVORA` and start Apache and MySQL. Use a dedicated local database. The [configuration example](.env.example) lists the environment variables supported by this edition.
3. Open `http://localhost/TREVORA/` to load the shared sign-in page. The local bootstrap initializes the schema. Register a fictional student, company or public account through the UI.
4. To seed a disposable test account for a specific role, set the corresponding `TREVORA_DEMO_*_PASSWORD` variable before launching PHP. The demo passwords are supplied locally. Leave the variables unset on any shared instance.
5. Use Apache for any shared test instance so the included `.htaccess` rules for uploads and protected files are applied.

The [schema notes](docs/database-design/SCHEMA.md), [architecture](docs/documentation/ARCHITECTURE.md) and [request routing](docs/diagrams/ROUTING.md) describe the implementation. [Verification notes](docs/testing.md) identify the environment, checks and limitations.

<img src="docs/screenshots/create-listing.png" width="320" alt="TREVORA mobile listing form in dark mode">

This source snapshot is an academic demo. Before hosting it publicly, review upload restrictions and deployment settings.
