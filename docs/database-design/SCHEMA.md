# Database design

The `trevora_db` schema is created and migrated by `config/bootstrap.php`. It includes users, listings, notices, user state, notifications, activity logs, reviews, reports, support tickets/messages, audit logs, platform settings and password-recovery requests. Foreign keys and ownership checks are enforced by the canonical API layer.
