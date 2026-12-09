# Storefront Catalog Search And Filters

Status: local implementation and QA, not deployed to production.
Branch: `firstAfterRuphp/storefront-lead-forms-20261208`.

## Included

The existing catalog component now has optional search, price/availability filters and sorting. The owner enables these three groups separately under Templates > Catalog > Catalog products. Existing stores default to off; explicit draft/publish and cached-editor compatibility preserve existing choices. Hiding a group also disables its URL criteria server-side, rather than leaving an invisible filter active.

Search is a case-insensitive literal substring over product name/SKU and active variant name/SKU. `%`, `_`, `!` and quotes are literal input, not a wildcard or SQL language. The query is limited to 100 UTF-8 characters. It is not fuzzy/stemming search, autocomplete or description indexing. Price boundaries are parsed as integer minor units with at most two decimals, and sort columns come from a fixed allowlist. Malformed arrays, controls, invalid prices/ranges and unsupported sorts return HTTP 400.

Supported order: newest first, price ascending/descending and name. Price order compares the minimum qualifying offer shown on the card; cards without a valid offer sort last. Ordering uses a deterministic ID tie-breaker. Category navigation and pagination preserve criteria; submitting a new form resets to the first page. Reset clears criteria within the current category.

Native GET forms work without JavaScript. The existing catalog fragment mechanism enhances search/pagination without replacing the header/cookie state, with browser back/forward, response-generation guards and full-page fallback. Variant controls are re-initialized after replacement and still start on "Выберите вариант" even when only one matching variant exists.

## Variant And Stock Contract

SQL matches all offer-level criteria on the same active, store/tenant-scoped variant before counting/paginating products. A cheap unavailable variant and an expensive available variant cannot jointly satisfy a cheap-and-available request. Shared-price variants use their own price when set and otherwise the actual common product price; individual-price variants never create a zero-price base offer from the parent card.

Matching catalog cards show only qualifying variants, with a matching price/range and a "Подходящих вариантов" count. The product page still shows the full active set. Product/variant IDs, SKUs, actual prices, inventory and the common-price model are not rewritten.

"Доступные к заказу" means positive `on_hand - reserved` for tracked stock, or an untracked position that the existing purchase flow permits. It does not assert a measured physical balance when tracking is disabled. A product with no active offers may remain visible in ordinary/name-only browsing as unavailable, but does not pass price/availability filters. Hidden variants, unpublished products, other stores and private starter drafts are excluded from public results. Owner preview retains only its existing authorized starter-product exception.

## HTTP And Metadata

Criteria are normalized into one DTO shared by technical routes, public subdomains and authorized preview. The repository filters/counts in PostgreSQL and hydrates only the bounded page (12/24/36 cards), rather than loading all products into browser/PHP memory. The unfiltered/default-order path keeps the existing query behavior. No database extension or search service is added; large-store latency/indexing still needs a dedicated scale benchmark before a full-text/autocomplete claim.

Filtered/sorted pages use `noindex, follow` and normalized self-canonical URLs. Fragment responses also update robots/title/description/canonical and use private/no-store caching. HTML entities are decoded when transferring plain metadata from Twig to JSON, so `&amp;` does not become an extra URL parameter. Subdomain fragment actions retain their host route prefix and chosen cart/bag icon.

Queries live in the public URL/browser history and may appear in ordinary HTTP access logs. No new search-history database or raw-query analytics event was introduced. No customer contacts or private catalog fields are searched. This change does not add advertising scripts, SiteWidget, payments or outbound messages.

## Verification

```powershell
make backend-exec COMPOSE="docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml" BACKEND_COMMAND="php bin/phpunit tests --cache-directory /tmp/lead-all-cache"
node backend/tests/Browser/catalog-search.cjs
```

PHP: 694 tests / 2306 assertions; all 108 Twig templates pass lint. Browser cases cover 320/390/1440, light/dark screenshots, literal search/SKUs, shared-price inheritance, same-variant price/stock, reserved balances, delayed old responses, pagination/history/reset, metadata, native no-JavaScript category forms, actual cart addition after fragment replacement and public subdomain quick-order/icon routing. Owner draft/publication, private starter preview, store/publication separation and complete feature opt-out are checked. Local fixtures include unavailable/hidden/unpublished/no-offer products and duplicate-looking SKU strings.

No schema migration, production mutation, commit or push was performed for this package. Deployment needs matching runtime/editor/assets and normal cache refresh. Commercial packaging remains subject to the existing competitor-plan release gate; this local implementation does not announce a paid/free policy change.

Local demo: `http://127.0.0.1:18103/s/catalog-5298201f-a/products`. Products/images are QA fixtures/placeholders, not the finished Flowers theme.

## Later

Property/attribute facets, variant-option groups, category-specific filter schemas, fuzzy/full-text search, autocomplete, saved/recent searches and campaign recommendations remain separate work. The native base catalog must not be presented as a completed technical-parts/VIN or compatibility engine.
