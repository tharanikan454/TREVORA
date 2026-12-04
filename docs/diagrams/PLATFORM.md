# TREVORA platform

~~~mermaid
flowchart LR
    W["Student, company or public member"] --> B["PHP entry page and JavaScript app"]
    A["Administrator"] --> B
    B --> J["JSON endpoints and delegated PHP routes"]
    J --> S["Shared session, role and CSRF checks"]
    S --> D[("MySQL or MariaDB")]
    S --> U["Local upload storage"]
~~~

The [schema notes](../database-design/SCHEMA.md) and [route map](ROUTING.md) describe storage and the compatibility routes. The API remains the authoritative entry point for database operations.
