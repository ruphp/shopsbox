# Native Builder - 2026-12-10

Status: published to production as `0e3d6da9a573ab63920bf06d31861c9d98e68c46`. Not a claim of complete YOOtheme parity.

## Confirmed Decisions

- The owner confirmed there are no other production stores, only his test store. Do not retain an opaque editor architecture for hypothetical merchants. Do not reset his account, catalog or identity to replace the layout.
- Naming: topic is Flowers; its five complete variants are designs, not five color palettes.
- New flower pages use only native sections, rows, columns and elements. Sections are not handwritten components that cannot be rebuilt from the element picker.
- Creation and ready content are separate. A new section starts with one empty row and one empty column. Automatic fragments extracted from demo sections were removed from Add Element. Ready pages and sections remain in Library; previous flower designs remain in its explicit archive.
- Mobile hero photographs keep a meaningful height and use cover/focal cropping. Three slides are not a requirement.
- All five designs have distinct header profiles, including mobile navigation, tools and brand presentation. Button radius, spacing and treatments also vary and remain editable.
- Hover/selection uses one blue outline for the actual section, row, column or element, synchronized between tree and preview.
- Curated demo review names and portraits must be paired deliberately. No inferred gender selection or arbitrary avatar pairing.

## Native Content

The picker currently exposes 24 actual types: heading, text, image, button, products, categories, accordion, contacts, HTML, divider, form, quiz, promotion, list, quotation, alert, code, icon, description list, table, panel, overlay, grid and gallery.

This is not the complete YOOtheme catalog or settings surface. Exact gaps and partial implementations are tracked in [the parity inventory](../product/builder-yootheme-parity.md). Grid/gallery are not claimed to provide lightbox, filters or a slider. Code displays escaped source. Form/quiz retain the structural labels required by their existing native contracts.

Formatted text uses the real Symfony `app.hero` sanitizer. Contact elements bind only public store contact fields, never private account fallback. Images use authorized media IDs and canonical URLs. Section/column backgrounds and nested media items participate in media-usage checks.

## Existing Test Page

The owner editor opens a pure converted candidate for active legacy sections. It preserves content, media IDs, product bindings, existing native node IDs/order and original legacy fields. Opening the editor does not publish or write the converted theme. Save uses the normal CSRF/version/edit-session protected path. `?legacy=1` opens the original stored layout before migration; there is no account/product reset or provider-tour change.

Unsupported or over-limit content is refused without truncation. A conversion failure leaves the original editor available with an error notice.

## Verification

Final PHP, browser, visual, release manifest and production checks are recorded below as they finish. Earlier mixed-generation browser runs are not acceptance evidence.

- PHP: 1208 tests / 10885 assertions PASS, including authorized media, sanitizer, compatible defaults and converter limits.
- `builder-clean-creation.cjs`: 24-type picker, clean contacts/text, formatting, font weight, save/reload/public rendering PASS.
- `builder-legacy-conversion.cjs`: candidate GET leaves storage unchanged; explicit Save/reload/public rendering PASS. A single picture switches its actual `currentSrc` between desktop/mobile sources; scripts are stripped.
- Five flower designs: stable-generation home/catalog/product/public and native owner save/reload browser run passed. Screenshot generation is recorded in `backend/var/flowers-native/run-status.json`; visual review remains separate from functional acceptance.
- Actual 640x480 preview assets regenerated from the isolated app at 1280x960, without the demo navigation bar. No invented visual mockups.
- Visual follow-up: Story uses its dedicated mobile photograph instead of cutting the subject off the wide banner. Converted benefit icons and review portraits use editable native image width, not legacy-specific CSS.
- Production preflight read-only manifest still reports `015c45e2bb5f74d4a67ad4cbddb007002faa4a3c` before this release. No production theme, catalog, identity or SiteWidget history has been changed by this candidate.
- Initial release prepare stopped before application writes because the stricter static Composer snapshot used JSON for binary keys. The verifier now uses binary-safe serialization and lexical normalization for Composer relative paths. Its actual read-only probe against the prepared production vendor passed: exactly three new application mappings, only two generated autoload files changed, all dependencies and prior mappings unchanged. The failed private stage is retained for audit.
- Release guard tests: 23 autoload probes, 21 maintenance/failure-lifecycle scenarios and mocked prepare/apply for all profiles PASS. Final browser editor-structure and 24-type roundtrip PASS; no sandbox weakening or filtering of genuine runtime errors.

## Production Receipt

- Baseline `015c45e2bb5f74d4a67ad4cbddb007002faa4a3c` -> `0e3d6da9a573ab63920bf06d31861c9d98e68c46`, 61 changed runtime paths, 15 new paths, 936 total exact runtime files. Unrelated SEO work was excluded from commits and release.
- Downloaded backup SHA256: `e87d9225c12221b1b726b15c3e7aaa643fb531b745aa484cf634b8e0bf4d5ef2`. Its 46 original runtime files match the baseline byte-for-byte; both generated autoload backups are present. Local backup and receipt: `backend/var/shopsbox-native-builder-release/`.
- All 121 production Twig files linted; PHP lint, cache warmup, protected config hashes, authoritative classmaps and five internal demo renders PASS. Maintenance is OFF and the production ref/deployed manifest agree.
- Actual HTTPS: 27 public assets match committed candidate bytes. Browser smoke: Chrome 1440/390/320 and Firefox390, all five native home pages PASS; all five catalog/PDP pairs PASS. Only public GET/HEAD requests were permitted; no production owner saves, support claims, orders or publications were sent by QA.
- Local current-generation evidence: `backend/var/flowers-native/final-qa-receipt.json`, `backend/var/editor-structure/report.json`, `backend/var/native-elements-roundtrip/report.json`. Production screenshots/report are separate in `backend/var/native-builder-production/`.
- No schema, account, catalog, store-theme data, SiteWidget history, dependency or worker changes. Existing pages are converted only as editor candidates until their owner explicitly saves.
