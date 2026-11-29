# ADR 0003: Hybrid typed property attributes

- Status: accepted for Phase 02
- Context: FR-SRCH-02 and UC-40 require new type-specific fields and filters
  without mobile/web releases.
- Decision: Catalog owns normalized definitions/options/mappings. Future
  business values use typed relational storage for validation and filtering,
  with immutable revision JSON only as a rendering/audit snapshot.
- Consequences: Listings must compile and version the schema; value types cannot
  be mutated after mapping; indexed search does not depend on arbitrary JSON.
