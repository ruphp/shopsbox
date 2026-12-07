# Owner UI Followup

## Scope

- Card variant picker: native select by default, optional buttons, or hiding through the existing visibility setting. It starts at "Выберите вариант" with quantity zero; no implicit first selection. Product-detail selection remains its existing expanded/simplified setting.
- Card add uses the ordinary cart endpoint with JSON negotiation. Reset only the submitting card after a validated accepted response: variant selection empty, quantity zero; simple quantity zero. Other cards and existing cart lines remain untouched. Failures keep values. Pending clicks coalesce, and retrying an uncertain response reuses a bounded store/session request receipt. Stock and variant membership are validated for this JSON path before session mutation. This is add-to-cart, not one-click checkout or stock reservation.
- Editor cart/quantity controls retain normal appearance even before choosing a variant and at quantity/stock limits. They remain non-orderable; all preview submissions are blocked. Real public unselected/out-of-stock purchase stays disabled.
- Cart icon is Lucide Shopping Cart, not a shopping bag. Collapsed owner variants show synchronized availability, their first applicable photo, or Lucide Camera Off. Availability is not product publication/moderation; changes use existing per-variant or atomic page-batch saving.
- Auto overview invitation is allowed only on the successful first publication PRG with all setup criteria complete and pending-review status. Its claim also requires that session's submission eligibility. Existing published/demo stores, ordinary visits, reloads and failed/duplicate submissions do not create an offer. No old history is reset.
- Published owner links use the selected public subdomain. Private preview links and legacy /s/ paths are explicitly described as technical rather than customer-facing addresses. Draft appearance is not silently applied or exposed to the moderator; the Apply/Publish button in Appearance still controls that transition.

## Merchant Cookie Pages

The platform banner no longer appears on public storefronts. Store choice uses a store-scoped local-storage key, separate from the root-platform key. Necessary-only is supported, optional Yandex Metrika is deferred until affirmative selection, and the footer reopens settings. Revocation reloads without the optional counter. Storefront session replay is disabled. Existing root-platform analytics are unchanged. Private/editor/moderator preview still has no banner or analytics.

An editable system cookie-information fallback is available under each published store's `/cookies`; an already published merchant-authored cookie page takes precedence. The five existing required information pages remain five; cookie information is an optional ready template. A personal-data-policy starter is provided only for previously absent drafts, with explicit seller-specific fields. Unfilled template markers cannot be published. No existing merchant text is overwritten and no record is created on GET. These are starting materials, not a claim of legal compliance for every merchant or integration.

Implementation reference: [Yandex deferred counter loading](https://yandex.ru/support/metrica/ru/general/notification), [counter data](https://yandex.com/support/metrica/ru/general/how-it-works). Lucide icon exports retain the existing `backend/public/assets/editor-icons/LICENSE`; source icons are [Shopping Cart](https://github.com/lucide-icons/lucide/blob/main/icons/shopping-cart.svg) and [Camera Off](https://github.com/lucide-icons/lucide/blob/main/icons/camera-off.svg).

## Backlog

`docs/product/backlog.md` records optional one-click checkout, custom image placeholders and action-icon customization. Those customization/checkout features are not implemented by this release.

## Verification and Deployment

Local checks include 596 PHPUnit tests/2103 assertions, Twig syntax, Chrome 1440/390/320 and Firefox 390 card ACK/error/lost-response retry, editor initial/selection/min/max/zero-stock states, cookie consent/store isolation/deferred analytics/ready pages, and availability/photo summary plus atomic batch save. Existing public cart, dark styles, hero and style-preset regressions are also checked. Production browser QA blocks all real business POSTs, external support APIs and WebSockets; no real chat/order is sent.

Guarded release starts from runtime `76b427cdd6a0296b0f66ecbb546dd2d2acb5d7cb`, verifies 689 baseline and 693 candidate files, 54 existing migrations and unchanged vendor/protected configuration. Backup includes source and PostgreSQL dump. Read-only before/after snapshots include merchant pages and launch state as well as catalog, buyers, media, inventory and orders. Production receipts are appended after actual publication.

The cookie flow was also tested at two distinct HTTPS storefront-subdomain origins with a local read-only proxy, in Chrome and Firefox: host routing, `/cookies`, persisted necessary-only choice and no sibling-origin consent. No real analytics or support traffic was sent in that QA.

## Production Receipt

Runtime `e1aecee647a225eadd40e8a5cee2a5068cc51e7e` was published on 2026-12-08. Downloaded source/database backup SHA-256: `69baa7df264e1da91e5f7a6c0b73fa4dd211e0675535bcbd44d007790d37e11b`.

The first attempt at `63b608d68b2cb19893167c6dd882f85e95450da7` stopped on a CLI-verifier native-session/header error and automatically restored the 689-file baseline. No business data was changed. The verifier now supplies an explicit mock session for public read-only rendering; the second guarded apply passed.

Production verification passed 75 Twig files, 11 actual product forms, 15 collapsed variant rows, 21 existing owner/editor pages, 9 followup owner pages and 6 public storefront/cookie pages. The exact 693-file runtime, 54 unchanged migrations, complete vendor hashes, protected configuration and before/after business/merchant-page/launch-state snapshots matched. Both workers were active and maintenance was off. Independent HTTPS checks returned 200 for the root, tea and demo storefront hosts.

Final browser checks used actual production assets with exact-byte verification, captured read-only production SSR, Chrome 1440/390/320 and Firefox 390. Store-specific cookie banners/pages and persisted necessary-only selection passed on three storefront origins, with no eager analytics. Card selection starts empty with quantity zero; mocked failed responses preserve input and acknowledged responses reset only that card. Shopping Cart icons, all 14 editor presets, normal-opacity editor purchase controls and blocked preview submission passed. All cart POSTs were intercepted and mocked, and all support/WebSocket/analytics traffic was blocked; no real production cart, order, chat, contact, UUID mapping or intro progress was written.

The separate SiteWidget `_user`/UUID bootstrap cutover is not part of this runtime release; its existing compatible host bootstrap was left unchanged.
