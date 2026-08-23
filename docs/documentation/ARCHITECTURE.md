# TREVORA modular architecture

The production entry point remains `/TREVORA/index.php`. Files under `frontend/html` and `admin/html` are stable deep-link entry points that route into the authenticated single-page interface. The consolidated, tested APIs remain under `api`; files under `backend/php` are thin compatibility routes that apply a module/action default and delegate to those secured APIs.

This arrangement preserves one PHP session, one CSRF implementation and one role-permission source while exposing the requested feature-oriented folder structure.
