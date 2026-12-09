# ADR-001 — Organización (multi-tenant) desde el inicio

- Estado: Aprobada (2026-11-26) — resuelve D-02.
- Contexto: las fases 5 y 6 requieren varios comercios. Migrar después todas las tablas sería costoso.
- Decisión: existe la tabla `organizations`. Toda tabla de negocio tiene `organization_id` (FK, indexada). En las fases 1 a 4 solo existe la organización IComez. Los usuarios internos pertenecen a una organización.
- Consecuencias: los códigos visibles (PROV-, PROD-, PED-…) se numeran por organización. Los roles de Spatie no usan "teams" todavía; se habilitará en la Fase 5.
