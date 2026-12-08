# Product Publication Panel

## Scope

- The product publication block is sticky in its desktop column, with a measured offset below a visible product notification. Its bounded height can scroll on short windows. Closing/resizing a notice updates the offset.
- At widths up to999px it becomes a compact fixed bottom bar: current state, the existing publish/hide and archive actions, and single-row scrollable section/storefront links. The form reserves its measured height plus safe-area padding. Existing archived state has no invented action. Notifications and the platform cookie banner remain above the bottom bar.
- Owner product/list/dashboard/appearance storefront and preview links open a protected new tab, preserving the editor. Previously correct new-tab navigation remains unchanged.
- Product cards and detail galleries use the existing Camera Off placeholder when no applicable photo exists, rather than repeating the product name in the media area. Real images, variant/general gallery fallback, dimensions, zoom visibility and meaningful product-link names are retained. Custom placeholders remain backlog.

No publication/stock/cart business rules change. No classes, migrations, vendor, provider or account-profile changes. The header-cart module/animation is a separate pending feature, not included in this release.

## Verification

597 PHPUnit tests/2110 assertions and 66 Twig templates passed. Real local Chrome1440/1024/900/390/320 and Firefox390 checks passed sticky/fixed placement, scrolling, toast/cookie non-overlap, reachable end-of-form, two mobile actions, protected new-tab links and catalog/detail placeholders. Screenshots were inspected on desktop and mobile. The variant-eye persistence/security regression is rerun to retain the preceding release's behavior.

Baseline runtime `d3f2c3cb732e77ad2bce149da6ae6905c516e838`: 694 files. Candidate: 695 files, eleven runtime paths including one new Twig partial. Guarded source/database backup and production results are recorded after actual publication. Production QA reads captured SSR and real assets, blocks all writes and provider HTTP/WS, and does not publish/archive a real product.

## Production Receipt

Published runtime: `49ff4bf40475fa071fdc90c08fd9407228190e1b`. Downloaded and verified source/database backup SHA-256: `6236a363e8e25aaa086f699b821f97c95d71c3374e5de46ea9cfc464bde46d58`.

The first candidate `711b5e339749b3efd2be4e767c1db2e23df35fff` was automatically rolled back to the exact 694-file baseline after a read-only public-product verifier encountered the existing intentional product-view counter update. No counter update was committed. Workers resumed and maintenance was independently confirmed off. Only the verifier was corrected to identify as `ShopsBoxReleaseVerifierBot/1.0`, using the existing bot exclusion; application counting behavior was not changed. A dedicated real local read-only public-product test confirms the response, placeholder and unchanged view count.

The second guarded apply passed 66 Twig templates, 14 owner/public/preview responses, 15 variant-eye rows, 9 publication panels and 11 public home/catalog/product pages. Exact 695-file runtime, 54 migrations, complete vendor/protected hashes and unchanged business/merchant/launch snapshots passed. Both workers were active and maintenance was off.

Final actual production SSR with byte-matched HTTPS JS/CSS/Camera Off passed Chrome1440/1024/390/320 and Firefox390: sticky/mobile panel placement, simulated notification exclusion, protected new-tab attributes and visible real-store photo placeholders. Every non-GET request, provider HTTP and WebSocket was blocked; no product status, generated SKU, contact, chat or product-view counter was written by browser QA. Platform root, tea storefront and tea `/cookies` independently returned 200. Mobile and desktop screenshots were inspected.
