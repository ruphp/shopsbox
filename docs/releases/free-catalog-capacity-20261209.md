# Free Catalog Capacity - 2026-12-09

Status: implemented and verified locally, not committed, pushed or deployed.

## Product And Media Limits

Owner-approved Free limit: 50 product cards per store. Drafts, archived cards and demo products count; variants do not count as extra products. Existing catalogs are not truncated, and existing products remain editable above the limit. Active Start/Business behavior is unchanged; expired paid plans use Free rules, as do unknown/trial plans under the existing effective-plan convention.

Creation checks run inside the existing repository transaction after a tenant-scoped store row lock, before persisting a product. This prevents parallel create requests from exceeding the limit. A validation error preserves the submitted owner form. No schema migration is required. Existing CSV/CommerceML jobs update mapped records rather than creating product cards; future catalog creation/import/kit-adoption paths must use the same quota boundary.

Own uploads retain 100 files / 100 MiB per store, at most 5 MiB per upload. Shared kit references with the server-owned `system-kit/` storage-key prefix are excluded from both aggregates, even if they have nonzero recorded size. They remain selectable and visible but cannot be deleted through merchant actions. Upload paths generate store-specific keys and do not accept this namespace from clients. Static system banners/logos have no merchant media rows and consume no merchant quota. Referencing the same file on multiple variants does not create multiple file bytes.

50 products x one 2-MiB photo uses the whole 100-MiB allowance. Other own images, documents and media consume that same allowance; 50 products is not a guarantee of 50 original photos of arbitrary size. Uploads are not yet automatically optimized.

## Server Capacity

Read-only report from the existing server technical chat, measured 2026-12-09 12:10 Asia/Yekaterinburg:

- Common `/dev/vda2`, ext4, `/`: 29.44 GiB total, 20.53 GiB used, 7.40 GiB available. Use available, not total minus used, because ext4 reserves blocks.
- 1,138,378 free inodes. No separate media filesystem or active object-storage bucket. Runtime storage adapter is local.
- Shared assets: `/srv/apps/shopsbox/backend/public/assets`; merchant files: `/srv/apps/shopsbox/backend/var/storage/files`.
- This disk also hosts PostgreSQL, logs, other projects and temporary backup stages. Technical recommendation: retain 5 GiB available operational reserve, not a configured quota or capacity guarantee. Current growth headroom above this reserve is approximately 2.40 GiB across all projects.
- Locally measured complete flower imagery: 2,787,970 bytes for five styles. Linear estimate for 35 themes: 93.06 MiB; with 2x headroom: 186.12 MiB. This fits current capacity. Excludes originals, video, merchant uploads, DB, logs, release copies and backups. Shared kit imagery is stored once, not multiplied by store count. Final full-library measurement remains mandatory.

No server cleanup, resizing or deployment was performed for this audit.

## Verification

- PHPUnit: 712 tests / 2708 assertions pass. Read-only result-cache write warning only.
- Isolated PostgreSQL check: eight plan/count boundaries, 49-to-50 success, 50/51 rejection, active paid plans, expired plans, edits at/above quota, six concurrent creates for one remaining slot (one accepted), shared asset byte/count exemption, lookalike own-file namespace counted, shared deletion guard. All test writes rolled back or isolated store deleted.
- No production writes, messages, orders or provider requests.
