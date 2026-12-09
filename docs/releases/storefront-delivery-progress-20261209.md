# Courier Delivery Progress

Status: implemented and verified locally, not deployed to production.
Branch: `firstAfterRuphp/storefront-lead-forms-20261208`.

## Scope

- An optional indicator in the existing cart module: header dropdown, ordinary cart and isolated quick-order draft.
- Appearance > Layout > Cart: enable/disable, with ordinary appearance draft/publish and revision protections. Existing stores are opted out unless explicitly enabled. Older settings payloads without the new field preserve an existing selection; malformed flag values are rejected server-side.
- Uses the store's actual enabled own-courier method, positive courier charge and positive free-delivery threshold. Empty carts, unconfigured courier delivery and always-free delivery do not show an invented target.
- The remaining amount and percentage use integer money and clamp to 0/100. Coupons do not alter the threshold basis: original product subtotal, matching current delivery pricing. Quantity changes update both the indicator and the real courier charge.
- The UI explicitly names the store courier, its configured zone and the pre-discount basis. It is not a promise of free shipping by every carrier or automatic address eligibility/geolocation.
- Header cart updates through its existing summary request, with no new polling or third-party SDK. A failed refresh hides the old indicator instead of continuing to claim current eligibility. Quick-order progress is based only on its own selected item/quantity, never the ordinary cart.
- Native progress semantics, inherited light/dark palette and responsive unframed presentation. The quick-order header/close button remains sticky when its longer form scrolls.

No database migration, external service, production write, commit or push was required/performed for this addition. Deployment must accompany the matching appearance/controller/templates/assets; it does not change order prices or the existing delivery threshold policy.

## Verification

```powershell
make backend-exec COMPOSE="docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml" BACKEND_COMMAND="php bin/phpunit tests --cache-directory /tmp/lead-all-cache"
node backend/tests/Browser/delivery-progress.cjs
node backend/tests/Browser/quick-order-coupons.cjs
```

PHP: 666 tests / 2260 assertions. Twig: 107 valid templates. Domain tests cover below/exact/over threshold, missing/disabled/always-free methods, negative/large input clamping, opt-in and empty-cart behavior, coupon independence and compatibility of old settings payloads.

Browser checks at 320/390/1440 cover header/cart/quick rendering, actual quantity threshold crossing and courier price, coupon independence, no horizontal overflow and light/dark screenshots. The real editor path tests a single toggle, private draft, publication and removal from the public cart/summary. All traffic and mutations use the isolated local QA project on port 18103, not production.

Demo: `http://127.0.0.1:18103/s/promo-0425d767-a` now explicitly enables the indicator. Its names/products are QA fixtures, not a finished Flowers theme.
