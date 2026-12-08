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
