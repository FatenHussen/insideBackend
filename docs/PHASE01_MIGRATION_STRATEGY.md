# Phase 01 migration strategy

Preflight 2026-11-25: the legacy SQLite database had the three default migrations applied; legacy users/sessions use bigint IDs. XAMPP MariaDB 10.4.32 was discovered on TCP 3308 (not 3306), and Redis on 6379 was unavailable. Dedicated `inside_db` and destructive-test-only `inside_db_test` schemas/accounts were configured. Phase 01 migrations were validated against MariaDB and applied to the main schema without importing or rewriting SQLite.

Preserve existing users/password_reset_tokens/sessions tables and App Models User. Create UUID customer `identity_users`, independent UUID `staff_users` and `staff_sessions.user_id`. A future import from legacy accounts needs verified phone association; never infer a phone from an email. This additive parallel-table strategy preserves any legacy rows and applied migrations.

Customer Sanctum uses UUID primary/tokenable IDs and a provider restricted to Identity User. Spatie Role/Permission primary IDs and model morph IDs are UUID. Audit actor/target nullable UUIDs support pre-authentication events without a fictitious identity. Staff session table/cookie selection runs before StartSession for admin and official csrf-cookie requests. Mobile stays token-only. Existing web sessions grant neither new identity.

Migration order: Audit000100, Settings000110, Staff000120, AccessControl000130, Customer000140. Only Phase01 tables are added, after isolated tests, with a local SQLite backup before application. No existing migration is edited or rolled back. Verify existing rows survive, morph/FK compatibility, token/customer isolation, staff-session UUID roundtrip, RBAC UUIDs and audit immutability. SQLite does not certify production row locks/concurrency; isolated MySQL8.4 acceptance remains required.
