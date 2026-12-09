# Commerce Growth And Packaging Plan

Date: 2026-12-08. Status: backlog and packaging proposal, not a feature release.

## Owner Decisions

- Plan dynamic discounts, multichannel sales, marketplace integrations, marketing, catalog productivity, daily operations, customer segments and bonus loyalty.
- Prefer a useful Free minimum whenever at least one comparable competitor provides that functionality on a permanent free commercial store.
- If equivalent functionality is paid across the checked competitors, a paid ShopsBox extension is appropriate. This is a bounded comparison, not proof about every platform in the market.
- Marketplace connectors may be sold separately. No price, billing interval or paid-tier bundle has been approved.
- Investigate 1C pricing separately before deciding its future packaging.
- Preserve existing paid-bot support decisions; a sales storefront in a messenger is not the same product as a merchant support bot.

## Evidence Rules

- Distinguish platform subscription, connector license, usage commission, external service cost and implementation work.
- A free trial is not a permanent Free feature. Free development source is not free commercial hosting/licensing.
- A free plugin installed into a paid store does not prove a free end-to-end service.
- Bank-partner, minimum-turnover and fee-per-sale offers count as conditional comparators and retain those conditions in the evidence.
- A general features page plus a Free plan does not prove every feature is enabled on Free. Missing plan detail stays unconfirmed.
- Paid proposals below are subject to this rule. If a comparable free capability is verified later, retain a useful Free minimum before selling extensions.
- Do not charge again for currently shipped capabilities by silently moving them behind new gates. No entitlement or public pricing changes are authorized by this document.

## Official Pricing Evidence

Checked on 2026-12-08. Public documentation review only, not a hands-on test of competitor accounts.

| Source | Finding | Limitation |
| --- | --- | --- |
| [Shop-Script pricing](https://www.shop-script.ru/app/shop/pricing/) | Permanent free cloud plan; marketplace plugins listed as separate purchases. | Plain-text plan extraction loses availability icons. Do not infer inclusion of every listed row. |
| [Shop-Script overview](https://www.shop-script.ru/) | Free offer uses bank partnerships; messenger mini-apps are offered. | Channel usage fees and external payment charges differ from subscription price. |
| [Shop-Script features](https://www.shop-script.ru/app/shop/features/) | Discounts, coupons, bonus loyalty, recommendations and catalog operations are described. | Exact Free eligibility of each advanced rule still needs confirmation. |
| [Official CommerceML plugin](https://www.webasyst.ru/store/plugin/shop/cml1c/) | Plugin license is free; manual and automatic exchange are described. | Plugin price alone does not establish free cloud entitlement or free setup. |
| [inSales 2026 tariff update](https://www.insales.ru/page/obnovlenie-tarifov-insales-v-2026) | 1C costs 990 RUB/month except Ultra. | This is an add-on fee, not the complete store cost. |
| [inSales plans](https://www.insales.ru/signup) | Store/marketplace products are paid with a trial; a separate analytics tier is not a full free shop. | Bank-specific offers must not be generalized. |
| [Alfa-Seller plans](https://alfaseller.ru/profi/saas) | 1C and bonus system start at Plus; Lite/Plus/Premium have seven-day trials. | Trial access is not permanent Free access. |
| [Nethouse pricing](https://nethouse.ru/prices) | Limited permanent Free plan; store tier lists CRM, coupons and imports, with turnover-conditional zero subscription. | Conditional free use is not unconditional Free; external costs remain separate. |
| [Tilda plans](https://tilda.cc/ru/pricing/) | Separate Free and paid Personal/Business plans. | Verify exact store-function availability; trial/demo pages do not prove Free access. |

No claim that discounts, segments or bonuses are paid everywhere is supported by this audit. Basic Free scopes below are conservative ShopsBox product proposals, not a claim that every competitor provides the same scope free. Exact rule-level competitor availability remains a pre-release research gate.

## Proposed Feature Boundary

These are planned scopes, not current product capabilities. Exact quotas and paid tier assignment remain open. Do not invent numerical limits merely to complete the table.

| Workstream | Useful Free minimum to target | Candidate paid extension |
| --- | --- | --- |
| Dynamic discounts | Sale price, ordinary coupons and straightforward order-total/quantity rules with clear conflict handling. | Complex combinations, bundles, scheduled campaigns and segment-specific conditions. |
| Sales channels | Manual order creation with source attribution; assess one genuinely usable additional storefront channel, not merely a share link. | Multiple connected channels, independent price policies and scheduled synchronization. |
| Marketplaces | Ordinary catalog exports remain usable where available; exports must not be called a full connector. | Optional connector per marketplace with its own supported capabilities and entitlement. |
| Marketing | Manual related-product selections, basic promotions, optional add-on products/services and clear offer display. | Triggered campaigns, abandoned-cart/back-in-stock workflows and advanced recommendations. |
| Catalog | Search/filter/sort, bounded bulk publication/category/price edits, duplication, missing-data checks and manual import/export. | Scheduled supplier feeds, saved mapping transformations and large queued operations. |
| Daily operations | Existing orders/stock/reservations plus essential edits, cancellation/return corrections and an audit trail. | Custom workflows, staff assignment, advanced role controls and operational reports. |
| Customer segments | Manual groups/tags and useful order-history/amount/recency filters. | Saved compound rules, scheduled recalculation and actions targeting those rules. |
| Bonus loyalty | One basic accrual/redemption policy, buyer balance/history and correct reversal on returns. | Tiered policies, product/segment campaigns, expiry and advanced loyalty reporting. |

Paid classification of advanced rules is provisional until the exact equivalent has been checked against permanent free competitor plans. No Free minimum may be an unusable teaser requiring payment to complete its ordinary workflow.

Service costs such as SMS, email volume, payment processing, marketplace fees or messenger channel commissions are separate from Free software access. Do not promise unlimited external service usage. Provider selection, quotas and funding must be decided before enabling outbound campaigns.

## Marketplace Add-Ons

- Use one shared connector architecture with separate adapters, capabilities and billing entitlements for each marketplace.
- A connector can be an optional purchase rather than forcing every merchant onto a higher store plan. Exact compatibility with Free/Start/Business and bundles needs a pricing decision.
- Define catalog publishing, category/property mapping, variant/external IDs, per-channel prices, stock synchronization, order import, status updates, labels and returns separately. Do not imply support for all of them at first release.
- Keep one authoritative stock/reservation model; prevent double reservation of imported orders and make retries idempotent. Allow for delayed external stock updates.
- Verify signed callbacks where supported, scope secrets by merchant/store, provide bounded queues, rate limits, retries, deduplication and visible last-success/error states.
- On cancellation or downgrade, stop new scheduled synchronization safely; retain orders, mappings, audit and reconciliation access. Do not orphan existing obligations or delete business history.
- Marketplace/advertising/payment charges are external and must not be hidden inside a claim of free integration.
- Research API requirements and actual external fees before choosing the first marketplace. No bot, marketplace account or paid subscription is connected by adding this plan.

## 1C Packaging And Compatibility

### Current ShopsBox Boundary

Existing manual CSV/XML processing updates existing SKUs only. CommerceML offers update existing prices and physical stock. New product/media import, order export and inbound payment/order-status synchronization are not complete. See [Store Operations](14-store-operations.md).

Current automatic exchange access remains Start/Business with their existing frequency/resource controls; Free automatic exchange stays disabled. Do not change those gates in a documentation task.

### Proposed Future Model

- Keep manual file exchange as a useful Free workflow, including clear errors and bounded jobs. Extending it to new cards/variants/media and manual CommerceML is planned work, not something already available.
- Consider an optional paid "1C exchange" module for automatic, bidirectional catalog/price/stock/order synchronization. Bundling in a paid tier or purchasing on a lower tier remains a proposal, not approved pricing.
- Do not sell separate fees for import and order export without a clear product decision. Describe the actual exchange directions and supported configuration/version.
- Treat specialist setup, custom configuration work and third-party 1C licenses/support as separate services, not a surprise activation charge.
- Before calling automatic exchange "paid across competitors", verify whether the official free Shop-Script plugin can actually run on its permanent free cloud plan. Public plugin price and cloud plan text do not settle this.
- If a comparable permanent free automatic exchange is confirmed, revisit a bounded Free automatic minimum under the owner's rule instead of concealing the counterexample.
- Existing paid users must not lose their exchange access when a module product is introduced. No double billing without an explicit new commercial decision.

Use current 1C:Trade Management 11 terminology/model where practical. A product variant corresponds to a nomenclature characteristic with its own SKU/stock, not to an arbitrary single option. Preserve GUID/external mappings and distinguish physical stock from available stock/reservations. Treat UNF compatibility separately and verify supported versions against real test databases. Do not promise compatibility based on the 1C platform version alone.

## Delivery Order And Dependencies

Latest owner priority: first extend reusable native storefront components, then pilot and scale the 35 x 5 kits. See [Frontend Components And 35 x 5 Plan](storefront-components-35x5-plan.md). The sequence below describes commerce dependencies, not a requirement to finish the entire back office before producing kits. Only the minimal backend necessary for working, safe storefront components is a kit prerequisite; broader CRM/integrations can follow.

1. Stabilize registration, verification and onboarding; complete online-payment state handling and the own-domain workflow as separate foundational tasks.
2. Catalog discovery/productivity and everyday order operations, preserving stock and order receipts.
3. Shared deterministic pricing engine, then coupons, dynamic discounts, paid extras and related products.
4. Customer grouping/segments and basic bonus ledger; only then segment-based pricing/campaigns.
5. Complete/test the bidirectional 1C model and settle its module packaging.
6. First marketplace connector, then other channels on the same reconciliation framework.
7. Advanced marketing automation, loyalty and channel reports after consent, provider budgets and accounting rules are ready.

This is an implementation sequence, not a release date or commitment to implement all work in the next turn. Existing paid-bot support remains deferred.

## Required Release Gates

- Verify and record exact comparator plan, Free conditions, trial/commission distinction and source/date for each gate before charging for it.
- Confirm exact Free quotas, paid tier/add-on prices and backward compatibility separately; implement capabilities server-side rather than checking price literals in UI.
- Calculate prices server-side with deterministic precedence, currency rounding, caps and negative-price prevention. Snapshot applied discounts/add-ons in each order.
- Handle cancellation, partial returns and uncertain requests idempotently; restore stock and bonus amounts once. Never trust a browser-supplied final price.
- Bonus balances use an auditable ledger with concurrency protection; confirm accrual timing, partial redemption, refunds and expiry rules before release.
- Batch operations use explicit selection, bounded chunks, progress/failure reporting and safe retries. Preserve current manual-edit/variant-generation quotas.
- Maintain store/tenant isolation, staff authorization and customer segmentation boundaries; do not silently merge guest accounts by matching email.
- Marketing requires appropriate recipient permission and suppression/unsubscribe handling; optional analytics remains consent-gated.
- Test failed/late/duplicate connector events, API rate limits, revoked credentials, downgrade behavior, external ID collisions and stock discrepancies.
- Test actual supported 1C configurations, variant pricing, media applicability and exchange round trips rather than claiming success from parser unit tests alone.
- Verify mobile/desktop UI, understandable statuses/errors and no accidental publication of draft products or unsolicited live messages during QA.

All items above remain planned. No runtime, production, payment, customer message, account or plan was changed by this document.
