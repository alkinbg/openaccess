# ADR 0001 — Start with a modular monolith

Status: proposed

Use Symfony and PostgreSQL/PostGIS in one deployable application. Keep mapping, accessibility evidence, community and routing responsibilities separate through focused services. Use adapters at external geographic and routing boundaries. Add separate services only if measured scale, operational isolation or a necessary engine warrants them.

Benefits: simple deployment, local transactions, low maintenance overhead and incremental evolution. Trade-off: explicit boundaries must be maintained as the codebase grows. Revisit after pilot measurements.
