# Product Backlog

## Purchase Flow

- Clarify variant selection before adding to the cart. A product-list card may use a compact selector or open the product detail page for the full selection. Do not add an unspecified variant or use the parent SKU as a fallback. Clearly distinguish a missing choice from zero stock.
- Explore an optional "Buy in one click" flow after a concrete variant has been chosen. Define contact fields, confirmation, stock reservation and duplicate-order prevention before implementation. This is not implemented by the current UI corrections.
- Revisit automatic selection of a sole available variant as part of that flow; it is not enabled by the current changes.

## Header Cart Module

- Replace the plain cart link in the storefront header with an optional cart module: icon/count and an accessible expandable summary with items, quantities, total and links to the cart/checkout.
- Refresh only after an accepted cart response. Keep empty, loading and error states, existing cart identity and store isolation; do not silently create orders.
- Add a restrained icon pulse and optional short card-to-cart animation after successful add, respecting reduced-motion preferences. Check mobile positioning, keyboard dismissal and overlap with cookie notices and other floating UI.
- Requested earlier and still not shipped as of 2026-12-08; the current advertising/script correction does not implement this module.

## Custom Image Placeholder

- Allow the merchant to upload/select a store-wide image placeholder in Appearance, with preview and reset to the neutral system placeholder.
- Apply only when no applicable product/variant image exists. Keep the normal photo fallback rules and never overwrite real images or merchant media bindings.
- Review product-list cards, product gallery and owner variant thumbnails across mobile/desktop and light/dark themes. Store-specific shared assets must follow normal media authorization and quota rules.

## Action Icon Customization

- Allow merchants to choose a coordinated icon set for cart and other storefront actions, with live preview and reset to system defaults.
- Keep accessible action names independent of icon choice. Validate merchant assets and test light/dark contrast, size, alignment and hover states. Do not accept unsanitized arbitrary SVG markup.
- The current cart icon replacement is separate from this future customization feature.

## Merchant Feedback Widget

- Add an optional, lightweight storefront feedback widget for each merchant, simpler than the platform's SiteWidget support. Keep merchant/customer conversations separate from ShopsBox platform support and isolated by store and authorized staff.
- Store all customer inquiries and conversation history in the merchant admin, with an inbox, reply flow, unread state and clear conversation status. The admin remains the central history even when a messenger is connected.
- On a paid plan, allow the merchant to connect their own Telegram or MAX bot for customer-support conversations. Gate bot connection and operation by plan capability; the exact paid tier is to be agreed before implementation.
- Define message routing, visitor identity/consent, delivery status, retries, duplicate prevention and webhook verification before implementation. Store bot credentials only on the backend, never in storefront markup or browser storage. Do not connect bots or send messages merely by adding this backlog item.

Requested 2026-12-08. These items are backlog, not shipped functionality.
