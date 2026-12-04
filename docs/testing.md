# TREVORA verification

## GitHub main branch

The existing PHP implementation and Git history were preserved. Syntax checks passed for 91 PHP files and 28 JavaScript files. The existing branch has a different runtime layout and configuration from the supplied academic snapshot.

## Supplied academic snapshot

| Check | Expected result | Observed |
| --- | --- | --- |
| Syntax | PHP and JS parse | Passed, 92 PHP files and 29 JavaScript files |
| Bundled integration suite | Local sign-in, listing, support, reports and moderation checks complete | Passed, 73 assertions on PHP 8.2 and MariaDB 10.4 |
| Browser smoke suite | The layout and member workflows work at desktop and mobile widths | Failed after 90 passing assertions. At a 320 × 568 viewport the message composer extended below the visible thread workspace. Later checks did not execute. |

The browser run used Edge with fictional records and an isolated database. The [listing screenshot](screenshots/create-listing.png) comes from that run.
