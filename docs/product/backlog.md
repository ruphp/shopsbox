# Product Backlog

## Shipped 2026-12-08

- Header cart module: icon/count, expandable items/quantities/total, cart and checkout links, empty/error/retry states, ACK refresh, pulse/optional image flight, reduced-motion support and cookie-banner spacing. Existing Show Cart setting remains authoritative.
- Buy in one click: an isolated single-product/variant draft, explicit contact/delivery confirmation and the existing checkout/receipt/stock-reservation path. Does not clear the normal cart or collect payment. Uncertain replies retry the same payload and key.
- Custom image placeholder: Appearance > Style > Icons and Photos, authorized reusable media, preview/reset, catalog/PDP/cart/owner-thumbnail fallback and media deletion protection.
- Icon choices: fixed local Lucide cart/bag families, consistent cart actions and live preview. Arbitrary SVG uploads are not accepted.
- Variant selection remains explicit, even with one available variant; never silently choose the parent SKU.

Release details: [Storefront Tools](../releases/storefront-tools-20261208.md).

## Merchant Feedback Widget

- Add an optional, lightweight storefront feedback widget for each merchant, simpler than the platform's SiteWidget support. Keep merchant/customer conversations separate from ShopsBox platform support and isolated by store and authorized staff.
- Store all customer inquiries and conversation history in the merchant admin, with an inbox, reply flow, unread state and clear conversation status. The admin remains the central history even when a messenger is connected.
- On a paid plan, allow the merchant to connect their own Telegram or MAX bot for customer-support conversations. Gate bot connection and operation by plan capability; the exact paid tier is to be agreed before implementation.
- Define message routing, visitor identity/consent, delivery status, retries, duplicate prevention and webhook verification before implementation. Store bot credentials only on the backend, never in storefront markup or browser storage. Do not connect bots or send messages merely by adding this backlog item.

The Merchant Feedback Widget and paid Telegram/MAX connections above remain backlog, not shipped functionality.
