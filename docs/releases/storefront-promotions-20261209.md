# Storefront Promotions And Coupons

Date: 2026-12-09. Status: local implementation and QA, not deployed to production.
Branch: `firstAfterRuphp/storefront-lead-forms-20261208`.

## Included

- Owner > Coupons: create, edit, enable/disable, expiry/start dates in the store timezone, minimum product subtotal and optional global limit of created orders. Store-scoped listing is paginated by 20; stale revisions and foreign-store edits are rejected, with valid form drafts retained on errors.
- Ordinary cart: apply/remove one code, percent or fixed RUB discount, recalculation after quantity changes and explicit errors. Invalid or expired selected codes block checkout rather than silently charging the undiscounted price. Invalid replacement codes do not discard an already selected valid code.
- Header cart: the discounted product total and discount are shown; an invalid selected code hides the checkout shortcut while leaving access to the cart.
- Native editor element "Акция с промокодом": title/text, actual store coupon, catalog/custom safe CTA URL and an optional countdown tied to the coupon's real end date. No fake sale prices, fabricated counters, automatic rolling deadlines or external widgets are introduced.
- Copy feedback is confirmed only after the clipboard write promise resolves. Failure selects the code without claiming it was copied. The exact deadline remains visible without JavaScript; the server always validates availability independently.

## Pricing Contract

One coupon per ordinary cart, no stacking or per-customer/segment rules. Percent values use integer basis points, money uses integer kopecks, and percent discounts round half up to the nearest kopeck. Fixed discounts are capped at the product subtotal; the product total may reach zero but cannot become negative. A sub-kopeck discount that rounds to zero is rejected rather than consuming a limited code.

Discounts apply only to products. Existing shipping calculation, assessed parcel values and the free-shipping threshold remain based on the original product subtotal. Delivery charges are not discounted. Changing this policy later requires an explicit, versioned pricing decision.

Quick orders remain an isolated draft and do not silently inherit the ordinary cart's coupon. They now have their own expandable coupon field with apply/remove and the same server-side calculation and order snapshot. The quote request sends only CSRF, checkout key, code and action, never unsent contact drafts. Applying/removing a code preserves current local contact, address, comment and delivery inputs. A typed but unapplied replacement blocks order submission instead of silently ignoring the code. No payment gateway or fiscal receipt is created by a coupon; order acceptance is not payment confirmation.

An applied code is server/session/store scoped and bound to the reviewed checkout key. Product/variant prices, delivery settings, coupon revision and discount snapshot participate in checkout verification. A separate base-cart signature permits clearing the purchased cart even when that purchase itself exhausted the code. Changed carts or changed coupon selections are not cleared by a late retry.

## Transaction And History

`Version20261208040000` adds store coupons, redemption history and additive order discount fields. Existing orders receive zero discount and null snapshot; their totals and legacy checkout fingerprints are not rewritten.

The order transaction first checks its existing checkout receipt, then locks/rechecks the coupon row, claims one usage, creates the order snapshot and redemption, and reserves stock. A stock/order failure rolls back the claim. Competing final-slot requests may prepare the same offer, but only one redemption commits. A retry of an accepted checkout returns the same stored order before evaluating a now-expired/exhausted/disabled coupon.

Limits count created orders, including cancelled orders, not paid orders or unique customers. Cancellation does not replenish the limit. The owner UI names this explicitly. Codes are immutable and unique within each store; disabling replaces deletion. Monetary terms and the code are captured in the order and do not change when the rule is edited later.

Order item/SKU prices remain their original snapshots; the order-level discount and its rule snapshot are separate. Fiscal line allocation, refunds/partial returns and 1C discount export still need dedicated contracts and QA before those integrations are claimed. No IDs, variant mappings, catalog prices or inventory histories are migrated.

Rollback refuses to drop nonempty coupon/discount history. Production deployment requires a verified database backup, additive migration, matching runtime/assets, normal application cache refresh and actual HTTPS verification. No production migration, commit or push was performed in this task.

## Local Verification

Use the isolated `shopsbox-lead-forms` project on port `18103`; it has its own database, no live shipping connection, null email delivery and no outbound notification worker. Test checkouts create only local orders/outbox records. Browser external requests are blocked.

```powershell
make backend-exec COMPOSE="docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml" BACKEND_COMMAND="php bin/phpunit tests --cache-directory /tmp/lead-all-cache"
node backend/tests/Browser/promotions.cjs
node backend/tests/Browser/quick-order-coupons.cjs
node backend/tests/Browser/layout-preflight-scan.cjs
```

QA includes percent/fixed rounding and caps; store/session separation; quantities, variants and delivery; frozen order snapshots; stale/expired rules; old-receipt retry; exhausted-code cart clearing; quick-order independence; owner revision and foreign-store checks; native editor draft/publication; fixed-deadline expiry; and PostgreSQL final-slot/stock-rollback cases. Screenshots cover 320/390/1440 and dark styling.

Final PHP suite after quick coupons and the delivery indicator: 666 tests, 2260 assertions. All 107 Twig templates pass lint. Forms and popup/widget browser regressions pass at 320/390/1440, including HTML fallback and public subdomain submission. A separate `shopsbox_promotion_migration_qa` database was migrated to the pre-coupon schema, seeded with a legacy order, and upgraded: its total stayed unchanged, discount is zero and snapshot null. This check never resets the ordinary QA database or production.

Coupon application and checkout also pass without JavaScript and through a real local subdomain Host on port 18103, including the native redirects to cart and order receipt. Browser DNS mapping resolves only the QA `*.shopsbox.local` names to loopback; all other storefront request origins are blocked. No external platform SDK is loaded.

Quick-order coupon browser checks pass at 320/390/1440, with dark styling at 320: apply/remove, invalid code, expiry, CSRF/foreign-store rejection, draft preservation, no contact fields in quote requests and ordinary-cart independence. A deliberately lost quote response is retried safely. A deliberately lost accepted checkout response freezes coupon controls and retries the same order even after its one-use code is disabled. Local subdomain quick-coupon/checkout also passes. The quick-order modal still requires JavaScript, as before; the ordinary HTML cart remains its fallback.

## Remaining

No new plan pricing or capability gate is introduced. Complex discount combinations, coupon generation batches, per-buyer limits, segments/loyalty, standalone timers unrelated to an offer and broader marketing automation remain separate work. Updating the ordinary cart/coupon still uses the existing full-page form workflow; preserving unsent guest contact drafts during such changes without prematurely transmitting PII is a follow-up UX improvement.
