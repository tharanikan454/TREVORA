# TREVORA verification

Source tested: the supplied local academic snapshot. Environment: Windows, PHP 8.2.12, MariaDB 10.4.32 in an isolated database, and Node.js 24.

| Check | Expected result | Observed |
| --- | --- | --- |
| PHP and JavaScript syntax | Source parses successfully | Passed, 92 PHP and 29 JavaScript files |
| Account and role workflows | Supported roles authenticate and can perform their permitted actions | Passed in the bundled integration suite |
| Listing, messaging and moderator workflows | Demo records can be created and managed inside their relevant workflows | Passed in the bundled integration suite |
| Integration suite | Bundled assertions complete | Passed, 73 checks |
| Clean database startup | Initial request works with demo passwords unset and creates no accounts | Passed, HTTP 200 and zero accounts |
| Browser smoke suite on the supplied version | Mobile message composer stays fully visible at 320 × 568 | Failed after 90 assertions passed. The composer extended below the viewport. Later checks did not execute. |
| Browser smoke rerun with opted-in demo accounts | Switch from the administrator to the company account and continue the remaining browser checks | Failed after 42 assertions passed. The browser did not retain the company server session. The PHP integration suite passed the role sign-in checks separately. |

The [PowerShell integration suite](../tests/integration.ps1) writes and cleans up test records. Run it only against a disposable TREVORA database. Set the demo variables in [.env.example](../.env.example) on both the PHP server and the test process. Match `MYSQL_TCP_PORT` for the cleanup client to the server's test database port. The [browser smoke script](../tests/browser_smoke.mjs) expects the project at the server root and an Edge installation. The test database and logs stay outside the repository.
