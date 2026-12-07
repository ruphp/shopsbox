# Publication Page And Private Storefront Preview

Date: 2026-12-07.

## Production

- `7f6897374eb93a7b127c85c0ecac3a979095d965`: last moderation result has an explicit previous-check heading and warning background. No invented application history.
- `5c2a98cab78f3781b0309a589e659bb44c1f4b9f`: publication status, address and application details are separate sections, with responsive layout for all five states.
- `1f49ed3aa40943ee08e2c694be37f1a2321b2bff`: private owner storefront preview, catalog, category, product and published merchant pages. Pending review includes an explanation and preview link.

Current runtime: 651 exact files; migration count remains 50. No database, credentials, SiteWidget settings or authoritative autoload changes. Standard SiteWidget remains unchanged.

## Access

The private owner routes are `/s/{storeSlug}/preview` and their catalog/product/category/page children. The authenticated owner is resolved from the existing owner use case, then the slug is checked against that store. Anonymous access redirects to login; another store is not accessible.

An unpublished public `/s/{storeSlug}` remains 404 to visitors. For its authenticated owner, the legacy link redirects to the private preview. The moderator uses the existing `/moderator/stores/{storeId}/preview` routes and platform guard.

Private previews have no-store/noindex/no-referrer headers and no external widget or analytics embedding. Ordering is disabled and form submission is blocked by CSP. Only published active products appear in the owner's storefront; drafts are not made public. The normal public storefront access policy is unchanged.

## Verification

- PHP suite: 556 tests, 1767 assertions passed in the isolated local development environment, including ongoing local overview tests.
- Publication layout: five states at 1440/390/320 in Chrome and 390 in Firefox.
- Owner preview: Chrome 1440/390/320 and Firefox 390, guest denial, foreign slug denial, old-link redirect, catalog/product navigation and disabled ordering.
- Moderator regression: Chrome 1440/390/320, private detail/storefront/product/page access and isolation.
- Production read-only PHP checks: owner preview/catalog/product and moderator detail/storefront/product.
- Actual production SSR under isolated authenticated read-only sessions with actual HTTPS assets: Chrome 1440/390/320 and Firefox 390. No orders, review decisions, chat messages or SMS were submitted.

Backups were downloaded and SHA256-verified before apply:

- Review result: `a9fb86af678e90d56116e5d0ceb0a0691662e8f11b234fef314bd303c124b1cb`.
- Publication layout: `397c64cbfc9250ef0e27001c499930d73e6612768db196d6770156682a8f661c`.
- Owner preview: `7ce036f275b512870c8e27a7551f48ea576cc8b490d75c8f3e42c1cc94213556`.

## Separate Work In Progress

The persistent first-setup completion table, conditional return-to-next-step flow and operational overview remain local and are NOT part of these releases. Production does not yet have migration `Version20261207010000`. The new informational overview tour waits for the common SiteWidget beforeStep lifecycle and verified guide configuration. Do not describe that work as published.
