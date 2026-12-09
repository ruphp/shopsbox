# Public template library release

## Scope

- Two ready themes, five named styles each. Flowers and Gifts/Home share one product collection per theme.
- Public `/templates` gallery with theme filter, per-theme style selection and shareable query parameters.
- Three real template screenshots on the platform home and a templates link in public navigation.
- Stable `/templates/demo/<theme>--<style>` examples, with catalog, categories and product details.
- Public examples are assembled in memory from trusted manifests. They do not create merchant stores or products, accept orders/inquiries, or load merchant analytics/support integrations.
- Selection opens an unsaved appearance candidate; registration/login preserves the selection for up to 24 hours. Existing store appearance is not overwritten on GET.
- Includes the accumulated constructor, section library, two themes, forms, quizzes, promotions, catalog tools, branding and quota changes documented in the feature-specific release notes.
- Carousel mobile columns default to one and remain separately editable from desktop columns.

## Verification

- PHP: 725 tests, 3444 assertions passed on PHP 8.3.
- Public gallery browser checks: all ten styles at 1440, 390 and 320 px; stable style URLs, loaded imagery, no overflow, no real POST requests.
- Production verifier rehearsed locally: public pages and 20 owner contexts rendered inside a READ ONLY database transaction.
- Twig/container lint and focused constructor/theme/carousel browser checks are covered by adjacent release notes.

## Guarded Publication

- Baseline confirmed read-only: `7c1e2bde86ea600b148be906beaeb338326d6bc1`, 55 migrations.
- Deployment entrypoint: `ops/releases/deploy-template-library-20261209.sh`.
- Runtime manifest includes `backend/resources`, not just PHP/templates/assets.
- Dependencies and lockfiles unchanged; only the two generated Composer class-map files are replaced.
- Code, database and protected-file hash backup is downloaded and verified before applying.
- Maintenance gate plus stopped commerce workers, exact existing-business-row hashes before/after migrations.
- Five additive migrations: inquiries, inquiry limits, coupons/order discount snapshots, quiz snapshots, product merchandising.
- On code rollback retain additive schema and history. Never restore an old dump over new orders.
- Published commit: `fd438ab791ffba60333c179d85c5761d8d97d5c3`, branch pushed to origin.
- Server preflight: 705 baseline runtime files; 31 new application classes, existing class mappings preserved.
- Downloaded backup SHA-256: `8d0423dc90fea8efad028197556056cf307802858fa37e916a2bc26cce5a8da7`.
- Five migrations completed atomically in 215 ms; 60 versions total. Existing business row hashes unchanged.
- 857 published runtime files verified; protected settings and dependency code hashes unchanged.
- Production public pages and two real owner contexts rendered under a READ ONLY transaction.
- Twig: 114 templates; production container lint passed. Commerce workers active, maintenance removed; HTTPS smoke checks passed.
- Production Playwright checks passed: all ten styles at 1440/390/320, loaded images, public catalog/PDP, style URL persistence, zero non-GET requests. Third-party traffic blocked during QA.
- Server receipt: `/srv/apps/shopsbox/backend/var/private/template-library-fd438ab791ff/`.
- Guarded stage/rollback and snapshots: `/root/shopsbox-template-library-fd438ab791ff/`.
- Local backup and execution receipt: `backend/var/template-library-release/` (ignored, not pushed).

## Still Deferred

- The remaining 33 themes and their styles.
- Revised four-step onboarding and explicit safe thematic product seeding.
- Personal user-managed library, style adoption counters and video sections.
