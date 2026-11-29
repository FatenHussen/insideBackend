# Catalog architecture

Catalog owns stable reference data used later by Listings, Search and
PropertyRequests. Phase 02 implements regions with optional parent hierarchy,
neighborhoods, property types, property purposes, reusable attribute
definitions/options, and type-to-attribute mappings.

All identifiers are UUIDs. Human-stable lowercase codes are unique and remain
the integration key; translated labels may change. Public reads return active
records ordered by `display_order`. Administrative writes require
`catalog.manage`; there are no delete endpoints. Referenced records are
deactivated, matching UC-40.

The geography model deliberately supports `region`, `city`, and `district`
nodes through `catalog_regions.parent_id`; it does not assert that every market
must use all levels. Neighborhood names are unique inside their parent region.
No final property-type seed list is invented.

The form-schema endpoint returns only active definitions/options plus required,
filterable, ordering and type-specific validation metadata. Listings remains
out of scope and will consume this contract rather than writing Catalog tables.
