# Request routing

`frontend/html/*.html` → `index.php?page=…` → role-aware SPA navigation

`backend/php/<feature>/*.php` → `backend/php/_bridge.php` → `api/*.php` → MySQL

`admin/html/*.html` → unified sign-in → role check → requested Admin workspace
