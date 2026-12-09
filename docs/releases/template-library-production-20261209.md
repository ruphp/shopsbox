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
- Publication receipt and actual commit are recorded after a successful production verification.

## Still Deferred

- The remaining 33 themes and their styles.
- Revised four-step onboarding and explicit safe thematic product seeding.
- Personal user-managed library, style adoption counters and video sections.
