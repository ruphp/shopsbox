# Variant Visibility

## Scope

The existing variant-row selection-like checkbox is replaced with a Lucide eye button. Green/open means "Опубликован", muted/struck-through means "Скрыт". Accessible labels and hover titles expose state and action; keyboard activation does not expand the row.

A click saves only the variant's existing active flag through an owner/store/product-scoped CSRF-protected endpoint. It neither submits nor overwrites dirty name, price, SKU, option or photo fields. Those retain their individual Save action. The expanded status checkbox uses the same immediate request. The global "Сохранить все варианты выше" UI is removed; its old endpoint remains compatible with already-open cached pages.

Only a matching successful acknowledgement updates the eye and canonical form state. Pending requests prevent duplicate clicks and concurrent form submission. Failures/timeouts preserve the previous status and show an inline error without reloading the page or losing drafts. Repeating a target state is idempotent. Shared-price inheritance and stock/gallery data are not changed by visibility updates. Product/store moderation rules remain unchanged.

## Verification

Full PHPUnit: 597 tests/2110 assertions, including unchanged variant identity/pricing/gallery for visibility changes. Real local browser/backend checks passed Chrome1440/390/320 and Firefox390: persistence/reload, collapsed rows, keyboard, independent invalid/dirty fields, failure recovery, duplicate clicks, CSRF, malformed state, foreign variant, guest exclusion and repeated-state idempotency. Desktop/mobile screenshots verify the two eye states and responsive layout. The legacy batch API regression remains independently covered without the removed button.

The icon uses the existing Lucide license and [Eye source](https://github.com/lucide-icons/lucide/blob/main/icons/eye.svg); existing Eye Off is reused. Seven runtime files change, including one new SVG. No classes, vendor/autoload changes, migrations, contacts, analytics or support changes. Baseline runtime: `b7a954f1e6132d0d662c9ddad3949c27784caca3`, 693 files; candidate: 694 files. Guarded source/database backup and production results are appended after publication. Production QA must mock all visibility writes and provider traffic.

## Production Receipt

Published runtime: `d3f2c3cb732e77ad2bce149da6ae6905c516e838`. Downloaded source/database backup SHA-256: `c8e4fb3b69bcab9c8259f3ebb6731af85fb1413a7d15b6ddb956d6e903aaf6b0`. Guarded apply verified 694 exact runtime files, unchanged 54 migrations, full vendor/protected configuration and business/merchant/launch snapshots. Read-only checks passed 14 owner/public/preview responses and 15 real variant eye controls. No existing publication flags were changed by deployment or QA.

Final actual production SSR and exact Git-blob-matched HTTPS JS/Eye/Eye Off assets passed Chrome1440/390/320 and Firefox390: eye states, collapsed activation, acknowledged updates, failed-response rollback, responsive layout and no batch button. Visibility POSTs were mocked, all provider HTTP/WS was blocked, and no production visibility or support write was performed. Both workers were active, maintenance was off; platform root, tea storefront and tea `/cookies` returned 200. An existing Windows CRLF copy of Eye Off was compared against its canonical Git blob, not normalized or republished.
