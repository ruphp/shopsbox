# Ready Thematic Storefront Kits

Date: 2026-12-08. Status: requested product direction and backlog, not shipped. Begin with the shared native storefront components and one-theme pilot, then scale. Latest scope and sequencing: [Frontend Components And 35 x 5 Plan](storefront-components-35x5-plan.md).

## Latest Scope

- 35 themes, five distinct styles per theme, three banners per style: 175 kits and 525 banner compositions.
- One coherent demo product/content base per theme, shared across its five style variants without multiplying the merchant's products on a style switch.
- Five styles span light to dark and differ in composition, typography, spacing, photography and presentation, not merely accent colors.
- First implement the native storefront components needed by the kits. Pilot Flowers in one complete style, validate the experience, then make the other four styles before expanding to all themes.
- Advanced back-office work can follow; the minimum form receiver, configuration, price enforcement and consent safeguards required by a working module cannot be deferred while claiming it works.

## Product Goal

The merchant should see an impressive, credible store and want the same experience for their business. Sell the whole result rather than a collection of decorative backgrounds. The demo must also work well for the merchant's eventual shoppers.

Use the same reusable editor modules as real merchant stores. Do not implement attractive one-off demo pages that cannot be reproduced by selecting the kit. Template pricing, Free availability and paid bundles require a separate commercial decision; this plan does not make existing editor features paid.

## Kit Composition

- A coherent responsive homepage: photographic hero, themed categories, curated products, genuine product benefits, editorial/product-story content, delivery/payment summary, FAQ and appropriate contact/action sections.
- Catalog, category and product pages consistent with the homepage, including sensible sample descriptions, variant properties, SKU/price behavior and photos.
- A cart and checkout matching the theme, with useful empty/error/success states and an understandable mobile experience.
- Theme-appropriate reusable text blocks, promotion placements, optional related products/add-ons and forms. Only actually supported capabilities may be presented as working.
- Several coordinated color palettes and distinct photo compositions per theme, including suitable left/right subject placement. Keep editable text outside bitmap images.
- Seller/contact, delivery/payment, return-information and privacy/cookie page slots with safe editable templates. Required seller-specific fields must be completed before the related live workflow is enabled.
- Public demo links and previews of actual pages, not only a homepage thumbnail. The adoption flow copies an explicit manifest of pages, modules, media, demo products and settings into the merchant's isolated store.

Research scope expanded by the owner to 35 themes relevant to Russian independent merchants. The initial [Russian Retail Niches](russian-retail-niches-20261208.md) report provides numerical anchors for 25; the current master plan records ten further candidates. Include plumbing, electrical supplies, flowers, gifts, food and consumer appliances/electronics, while resolving overlap and separating market rankings from practical template selection. Do not call the portfolio a statistically verified top-35 turnover ranking.

## Appearance Onboarding Step

Keep the four-step order: details -> appearance -> products -> publication. In the appearance step, direct the owner to choose the nearest theme, preview/select a style, and explicitly decide whether to populate demo products and demo page content.

Suggested owner-facing explanation for the guide, not persistent decorative copy inside the editor: "Выберите близкую вам тематику и стиль. Для знакомства с возможностями редактора можно наполнить магазин демо-товарами и готовыми блоками. Всё содержимое можно изменить, а ненужные блоки отключить."

Demo population is recommended for exploration but optional. Provide an explicit "Не заполнять демо-содержимым" choice; distinguish demo product and demo page-content selections. Preserve both the product list and the landing-page content when the owner elects to keep them.

Persist completion only after an explicit valid owner action, not after showing a random/default style or inserting examples. Demo insertion must not complete product readiness or publication. Review current four-example starter creation against this new opt-in policy before implementation; this document does not silently change existing store creation.

When a store already contains examples, identify them by stored manifest/IDs. Do not delete edited examples or real merchant products on a theme/style change or a no-demo choice. Repeated apply/retry is idempotent and preview cancellation leaves the store unchanged. Update guidance, relevant help and progress tests together without resetting existing tour history.

## Modules And Adoption

- Allow modules to be added, removed, reordered, duplicated, disabled and edited with the existing builder patterns. Keep theme, palette and demo-content population as independent choices.
- Offer adoption with sample content or without sample content. Keep merchant-created content, product IDs, external mappings, orders, stock and appearance history intact; replacing existing content requires an explicit scoped action.
- Imported demonstration products start as drafts and are marked as examples in owner UI. Selecting a kit must not complete onboarding steps or make invented stock/prices available for purchase.
- Preserve the onboarding order: store details, appearance, products, publication. The owner reviews/replaces examples rather than having to create everything from a blank page.
- Avoid empty giant sections when a module is removed. Verify sensible minimum compositions and consistent spacing across desktop/mobile.
- Turning off a data-collection module should stop its collection, optional requests and scheduled marketing actions. Disabling a visual section must not silently delete collected leads or order history.

## Forms And Funnels

- Theme-appropriate flows may include product inquiry, request for selection/help, quote request, callback, subscription or a short product-selection quiz. Limit fields to what the stated purpose needs.
- Connect working forms to a merchant/store-scoped lead inbox with purpose/source, readable status, receipt deduplication and clear failure/retry handling. This inbox is planned work, not an already shipped capability.
- A funnel is an actual sequence such as category/product selection -> relevant form/cart -> confirmation -> permitted follow-up. Do not label a static block or fake counter a working sales funnel.
- Optional analytics events must respect cookie choices and avoid raw contact data. Triggered messages require the relevant implementation, permissions, provider budget and plan entitlement from the commerce growth plan.
- Separate transactional messages from promotional messages. Do not automatically subscribe customers because they submitted an order or contact form.
- Public demos must not submit real orders, collect visitors' personal information, send mail/SMS/bot messages or connect external payment services. Clearly identify simulated form/checkout results and sample content.
- Do not invent customer testimonials, sales statistics, certifications, product benefits or delivery promises as real merchant facts. Demonstration reviews/social proof must be clearly labeled or omitted until replaced.

## Russian Legal Review

Research snapshot: 2026-12-08. These are engineering requirements for legal review, not a guarantee of legal compliance for every merchant, product category or processing purpose. Obtain legal review of final texts, purposes, recipient lists, data flows and operator roles before enabling live collection.

- Choose and document the lawful basis for each form/purpose. Do not assume every checkout needs a mandatory personal-data checkbox: processing necessary for a contract can have a different basis. [152-FZ, Article 6](https://www.consultant.ru/document/cons_doc_LAW_61801/315f051396c88f1e4f827ba3f2ae313d999a1873/).
- Where consent is the basis, present a separate consent document/action rather than a combined offer/privacy/advertising checkbox. The separate-document requirement applies from 2025-09-01. Use explicit, initially unchecked consent controls where applicable. [152-FZ, Article 9](https://www.consultant.ru/document/Cons_doc_LAW_61801/6c94959bc017ac80140621762d2ac59f6006b08c/).
- Advertising consent must be separately expressible, optional and recorded; refusal must not prevent ordinary checkout. Stop promotional sends after withdrawal. The general requirement is prior consent under Article 18 of the Advertising Law. [Tyumen FAS decision on conflated consents](https://base.garant.ru/483642375/).
- Provide accessible seller-specific personal-data policy information on collection pages. Do not equate opening or accepting a privacy notice with consent for all processing. [152-FZ, Article 18.1](https://base.garant.ru/12148567/b89f3082384f3d024adf2f3a41be9756/).
- Keep necessary cart/session storage separate from optional analytics/advertising. Preserve ShopsBox's store-scoped cookie choices and load optional code only after the relevant affirmative choice. This is a product safeguard, not a claim that every cookie requires identical statutory consent.
- Record purpose, the document/version actually shown, affirmative action and time with a proportionate retention/access policy. Review whether additional evidence is justified; do not indiscriminately collect IP/device data just to build a consent log.
- Seller identity, contacts, processing purposes, retention/withdrawal details and actual recipients must come from verified merchant settings, not fictional kit data. Missing required configuration blocks the relevant live collection/promotion, not merely a decorative validation warning.
- Review Russian data localization, processors, analytics, messengers, notification obligations and any cross-border transfer separately. A checkbox cannot make an unsuitable backend or external data flow compliant.
- Do not promise "all legal requirements solved" by installing a theme. Product-specific sales restrictions and seller obligations remain distinct from template appearance.

## Meaning Of Optional

Visual sections, forms, promotional modules, analytics providers and thematic content are configurable. Required privacy/security/consent safeguards are not optional while the processing they protect remains active. A merchant may remove a form or tracking provider, but cannot leave its data collection running while hiding legally required information or controls.

## Acceptance Gates

- Actual editor, private preview and public-demo screenshots at desktop/mobile sizes; no clipped products, unreadable CTAs, excess empty bands or broken image crops.
- All visible demo capabilities map to implemented modules. Mark planned or paid functionality honestly; do not fake a working integration for a screenshot.
- Selecting/copying/retrying a kit is idempotent and store-isolated, with bounded media/content jobs and explicit preview/apply behavior consistent with the editor.
- Switching appearance preserves orders, user content and historical mappings; sample-data removal never deletes real merchant records.
- Negative tests for unchecked/withdrawn advertising consent, missing seller data, forbidden optional requests, duplicate form submission and simulated demo checkout.
- Final review of forms/documents/data flows under current law before release. No production merchant changes or live messages are authorized by this planning document.
