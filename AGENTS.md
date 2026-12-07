# Project Conventions

- Use a regular ASCII hyphen in authored copy, UI labels and documentation.
- Align catalog, variant pricing, inventory and exchange concepts with current 1C:Trade Management 11 where practical. Verify version-specific behavior against official documentation; record deliberate differences instead of inventing incompatible abstractions. Treat UNF-specific behavior separately.
- A product without variants has its own price, SKU and stock. A product with variants is purchased as a specific variant, with an independent final price, SKU and stock; one remaining variant is valid.
- Optional paid add-ons are not product variants. Do not automatically create a fictional "without options" variant or claim add-on support before cart, order and exchange handling exists.
- Preserve IDs, external exchange mappings, inventory history and existing payable prices during catalog migrations.
- Owner support contacts must use the documented isolated supportContext/supportUser bootstrap, never legacy _user IDs or form/query values. Only persisted active-owner name/email and verified account phone are allowed. Do not merge or backfill legacy conversations silently. See docs/integrations/owner-support-profile.md.
