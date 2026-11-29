# Dynamic attributes design

## Decision

INSIDE will use a hybrid typed-relational approach. Catalog stores normalized
definitions, select options and property-type mappings. Future Listings should
store filterable values in typed relational columns/tables and may keep an
immutable JSON snapshot with each reviewed listing revision for historical
rendering. JSON alone is not the searchable source of truth.

## Alternatives

| Approach | Strength | Limitation |
| --- | --- | --- |
| JSON only | Flexible writes and revision snapshots | Weak constraints and expensive/index-specific filtering |
| Untyped EAV | Very flexible | Coercion errors, difficult range indexes and validation |
| Fully relational value columns | Strong typing/search | More tables and joins |
| Hybrid typed relational + revision JSON | Strong validation/search plus historic fidelity | Requires a projection contract |

Definitions support numeric, text, select and boolean values. Numeric bounds,
unit, text lengths and select options are typed. Mapping-level overrides hold
only type-specific restrictions for one property type. `value_type` cannot be
changed after a definition is mapped, preventing future stored values from
being reinterpreted. A definition is reused across property types rather than
duplicated.

Before Listings is implemented, its validator must compile the current schema,
reject unknown/inactive attributes and options, validate required fields and
persist the definition/mapping version used by the reviewed revision.
