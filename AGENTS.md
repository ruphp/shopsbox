# Project Conventions

- Use a regular ASCII hyphen in authored copy, UI labels and documentation.
- Align catalog, variant pricing, inventory and exchange concepts with current 1C:Trade Management 11 where practical. Verify version-specific behavior against official documentation; record deliberate differences instead of inventing incompatible abstractions. Treat UNF-specific behavior separately.
- A simple product has its own price, SKU and stock. A variant product is purchased as a specific variant with its own SKU and stock. Pricing is explicitly shared (inherited unless overridden) or individual. Zero is an explicit price, not inheritance. No active variants means unavailable, never a fallback parent SKU; one remaining variant is valid.
- Use "Вариант" in owner UI, "Свойство варианта" for a dimension such as length, and values such as 10 cm. A concrete variant maps to a 1C nomenclature characteristic, not to a single descriptive property.
- Optional paid add-ons are not product variants. Do not automatically create a fictional "without options" variant or claim add-on support before cart, order and exchange handling exists.
- Preserve IDs, external exchange mappings, inventory history and existing payable prices during catalog migrations.
- Keep photos as reusable media assets plus product/variant applicability, not duplicated uploads or a separate "configuration" product entity. Any future property-based photo scope must reference product-owned property-value IDs, not names, and preserve ordered bindings. Gallery display modes are storefront policy, not additional variant types. See docs/catalog-photo-bindings.md; photo import is deferred.
- Owner support contacts must use the documented isolated supportContext/supportUser bootstrap, never legacy _user IDs or form/query values. Only persisted active-owner name/email and verified account phone are allowed. Do not merge or backfill legacy conversations silently. See docs/integrations/owner-support-profile.md.
