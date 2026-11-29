# Private organization documents

Verification documents use the private `local` disk rooted at
`storage/app/private`; they are never placed under `public/storage`. Accepted
content is limited to PDF/JPEG/PNG/WebP and 8 MiB. Laravel validates the file
content/MIME, generates the storage name, and records MIME, size and SHA-256.

Replacement creates a new UUID/version and marks the previous record replaced;
historic verification snapshots keep the reviewed document IDs/versions.
Customers may upload only to their own editable organization. Download is
available only through the staff-session endpoint with
`organizations.documents.view`. UUID knowledge alone is insufficient.

Every successful download writes both `sensitive_access_logs` and the immutable
audit stream under BR-34. Responses use `no-store` and `nosniff`. Production S3
is intentionally not claimed until credentials, bucket policy, malware
scanning, retention and backup procedures are approved.
