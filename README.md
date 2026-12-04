# TREVORA

TREVORA is an academic web platform for university communities. Students, companies and public members use a shared sign-in flow to discover and manage listings. A separate administrator workspace covers moderation, member status, notices, reports and support.

| Area | Implemented workflows |
| --- | --- |
| Campus listings | Marketplace, student services, internships, accommodation, rides, gaming and clubs/events |
| Member tools | Profiles, search, notifications, conversations and reviews |
| Administration | Member management, moderation, opening notices, reports, support tickets and audit history |

The frontend uses HTML, CSS and JavaScript. Shared PHP endpoints apply session, role, ownership and CSRF checks for protected operations. MySQL/MariaDB stores accounts, listings and activity. Uploaded images are stored on the local server.

## My contribution

I contributed frontend development and software testing as part of a five-person academic team. The complete application, including the backend and database, represents the team's collective work.

## Run locally

1. Install PHP 8.x with PDO MySQL, fileinfo and mbstring, plus MariaDB or MySQL. XAMPP includes Apache and MariaDB on Windows.
2. Put the project under `htdocs/TREVORA` for XAMPP. Use a dedicated local database. See [.env.example](.env.example) for PHP environment variables, including database initialization and optional demo account settings.
3. Open `http://localhost/TREVORA/` with Apache and the database running. Use only local demo accounts and data. Follow the [deployment notes](docs/documentation/DEPLOYMENT.md) before setting up a shared instance.

## Architecture and evidence

- [Platform diagram](docs/diagrams/PLATFORM.md)
- [Architecture notes](docs/documentation/ARCHITECTURE.md)
- [Request and compatibility routes](docs/diagrams/ROUTING.md)
- [Database schema notes](docs/database-design/SCHEMA.md)
- [Verification by source snapshot](docs/testing.md)
- [Academic source snapshot](https://github.com/tharanikan454/TREVORA/tree/academic-snapshot) with local setup and opt-in demo accounts

The screenshot shows a mobile listing form from the supplied academic snapshot.

<img src="docs/screenshots/create-listing.png" width="320" alt="TREVORA create listing form in dark mode">
