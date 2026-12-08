# Starter Content And Launch Flow

New stores start with four editable draft products: two mugs, a gift set with two concrete variants, and wrapping materials. Existing shared photos are referenced through store-owned media rows and product-alias folders, with zero quota-consuming uploaded bytes. No files are copied per shop, no stock balances or orders are invented.

The home contains a hero, product collection, three benefit entries, an about section and two FAQ entries. There are no fake reviews, seller identities or delivery promises. Style remains the existing randomly persisted coordinated preset. Text, photos, products and blocks use the normal editing workflow.

Both registration and store repository creation seed transactionally. A stored four-ID marker makes the operation idempotent and survives appearance saves. Ordinary GET requests never seed data. No schema migration is required.

Only authorized owner/editor preview calls explicitly allow the four draft IDs, scoped to their store. Other drafts, archived samples and foreign-store IDs stay excluded. Public catalog/PDP and the existing sales repository keep the published-and-active requirement. A sample becomes an ordinary public product only through explicit publication.

## First Four Steps

1. Check and save merchant details.
2. Choose a style, replace the example home content, and publish the appearance.
3. Replace examples or add real products, then publish at least one product.
4. Choose the public address and submit the store for review.

New defaults remain 0/4. Draft product edits and draft appearance saves do not complete these steps. Existing durable launch/history records are not reset. SiteWidget tour 6 keeps step IDs 24/26/25/27, selectors and completion rules; only text and ordering change through a guarded row comparison. No SDK release or progress-table writes are involved.

## Explicit Tea Opt-In

The owner separately requested examples for `tea.shopsbox.ru`, internal slug `ivan-tea`. This is not a general backfill. The targeted script requires an exact published-store match, a downloaded before-receipt SHA and a maintenance guard. It adds four draft products and their photos/folders, adds sample blocks to the appearance draft, and verifies all existing catalog rows and the published theme remain unchanged. Reload the editor after application to avoid saving an older appearance version.

## Verification

- 600 PHP tests, 2131 assertions.
- Isolated PostgreSQL fixture covers both creation paths, repeated seeding, existing-store opt-in, foreign-store isolation, public catalog/PDP denial, sales/cart denial, photo folders and initial 0/4.
- Chrome 1440/390/320 and Firefox 390 cover actual initial dashboard, five home blocks, sample photos, private PDP variants, appearance publishing, draft product edits and explicit product publication.
- Standard live SDK with fixture-only provider traffic covers actual first-step forms in the new order. No real support messages, progress writes or production test orders.
- Guarded runtime publication checks exact source files, unchanged database/business rows, one new authoritative-autoload class and unchanged dependency code. The optional tea change has a separate receipt.
