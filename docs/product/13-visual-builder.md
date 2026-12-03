# Visual builder

## Implemented foundation

- [x] The embedded canvas uses the actual storefront template, CSS, product
  queries, prices, reviews, FAQ, media, header and footer instead of a mockup.
- [x] Unsaved form preview is read-only; it never saves or publishes a theme.
- [x] POST preview uses existing ownership/media validation and CSRF checks.
- [x] Real viewport widths 1280/768/390, scaled only to fit the editor.
- [x] Click a section to open its settings; keep block hide, reorder and drag.
- [x] Last valid canvas remains on invalid input or network error; latest request
  wins. Manual retry and unsaved-change warning are available.
- [x] Draft and publication remain explicit, separate operations.
- [x] Local release verification: 258 tests / 834 assertions, browser checks,
  stylesheet parity at 1280/768/390, failure/retry/race checks, cart and merchant
  page regressions. The active production commit is recorded in
  `backend/var/deployed-release.json`, not inferred from a local worktree.

## Next stages

- [x] A versioned section/row/column/element document model, compatible with
  current themes. Semantic DOM and mobile reading order are part of that model.
- [x] Insert/move/duplicate elements within columns and between sections.
- [ ] Per-element content/style/responsive controls with inherited defaults.
- [x] Undo/redo, autosaved drafts, revision history and concurrent-edit protection.
- [x] Editable header/footer with store-scoped ordered navigation.
- [ ] Editable catalog, product and additional-page templates.
- [ ] SEO/accessibility/responsive validation for new document structures.

## Current boundary

This is the first section/column editing stage, not a completed free-layout
builder. Existing theme JSON, public storefront rendering and
explicit publication are retained. No cart mutations, analytics, third-party
scripts or cookie banner run inside the private canvas or its editor page.

The server and meta CSP apply to fetched HTML used as iframe srcdoc. The iframe
is same-origin for trusted editor bindings; its sandbox alone is not treated as
the security boundary. Templates escape content, media belongs to the owner,
and JSON-LD uses HTML-safe JSON escaping. Private responses are no-store and
noindex. Store lookup checks active user, store-owner role/scope and tenant
consistency, including existing settings/publication paths using that repository.

Icons for editor tools are exported from bundled Lucide with its ISC license;
storefront benefit icons and merchant images are unchanged.

## Section/column stage

- [x] Opt-in `layout_document` version 1. Existing stores are not converted.
- [x] Section background/padding; rows with 1-4 columns and equal/2:1 presets.
- [x] Plain heading (H2-H4), text, own media image/alt, button and existing
  product collection elements; inherited theme colors and explicit overrides.
- [x] Add/copy/remove/reorder, cross-column mouse drag in sidebar/canvas and
  a keyboard-accessible destination select. Changing column count keeps items.
- [x] Mobile columns stack in DOM reading order. Narrow product columns use
  one card. No arbitrary HTML, CSS or JavaScript input.
- [x] Layout images remain protected in both saved draft and published theme.
- [x] Stale clients cannot silently discard a stored nonempty layout.
- [ ] Independent per-breakpoint controls and custom column widths.
- [x] Common style drill-down menu inspired by the supplied YOOtheme reference:
  one settings group at a time, Back navigation and wide actual canvas.
- [x] Optional inherited design tokens: section/mobile spacing, gaps, card
  padding, separate card/image/button/input radii, typography, colors,
  button padding, field height, card border/shadow and header/footer padding.
- [x] Undo/redo, history and concurrent edit protection.
- [ ] Catalog/product/page template editing.

Limits: 128 KiB JSON, 8 sections, 6 rows/section, 4 columns/row, 12 elements/column
and 100 total elements. Row spans sum to 12. Unique node IDs, enumerated sizes,
HEX colors, owner media and HTTP(S)/relative links are validated server-side.
Unknown document versions fail closed. Preview uses the same normalizer as save.

Drag uses locally served SortableJS 1.15.7 (MIT license shipped with asset):
[release](https://github.com/SortableJS/Sortable/releases/tag/1.15.7),
[options](https://github.com/SortableJS/Sortable#options). No CDN dependency.
The canonical document is held by the editor, not inferred from styled HTML.
Pending preview renders are paused during drag. Explicit draft/publish remains.

Verification: `tests/Browser/layout-builder.cjs` on an isolated synthetic database,
PHPUnit normalizer/use-case tests, existing appearance/cart/merchant regression,
and read-only production verifier. Runtime SHA is recorded in
`backend/var/deployed-release.json`. Deployment rejects a changed production base
or changed file bytes, backs up source/database and checks protected platform
homepage, assets, legal configuration and Sales code remain unchanged.

## Variant galleries

- [x] Clickable option/variant buttons select the same variant used by cart.
- [x] Variant photos chosen from own media, or uploaded directly to that variant.
- [x] Shared / append / replace gallery modes, plus independent inclusion in
  the initial general gallery. Empty variant photo lists fall back to general.
- [x] Main image, thumbnails, zoom, lightbox, alt and displayed price stay in
  sync with selection. Cart/checkout server pricing is unchanged.
- [x] Used variant media cannot be deleted, including inactive variants.
- [x] Existing variants migrate with empty settings, without changed prices,
  availability, option values or general product photos. Stale variant forms
  without gallery fields retain saved gallery settings.

Up to 12 image IDs per variant; all IDs must resolve to live image media owned
by the same store. Public resolution repeats that store/deletion scope. Uploads
reuse media file size/type/quota validation. Draft style changes do not publish
until explicit publication. Arbitrary CSS and externally supplied media URLs
are not accepted as design/variant settings.

## Editing safety

- In-tab undo/redo covers content, styles, collection/slides and section/element
  topology. Consecutive typing is grouped; edits after undo discard the redo
  branch. History stays in memory (50 states / 16 MiB), not local storage.
- Form snapshots and module lifecycle are separated from commerce queries.
  This can be reused for future CRM editing surfaces; CRM data, permissions,
  tables and workflows are not implemented by this editor work.
- Valid edits autosave as a private draft after 3 idle seconds. A per-store
  browser toggle can disable autosave. Only that preference is stored locally.
- Publication remains explicit. Invalid input and network failures keep local
  edits; preview is still read-only and preserves the last good rendering.
- Last 30 server revisions are tenant/store scoped, with baseline/draft/publish
  labels and timestamps displayed in the store timezone. Opening a revision
  loads it into the editor without changing the current storefront or draft.
- A canonical theme fingerprint and transactional store row lock reject stale
  saves/publications with HTTP 409. Changes are not auto-merged or forced over
  another tab. Existing contact/billing/catalog fields are never rewritten by
  appearance-only saves. Identical saves do not create duplicate revisions.
- Old revision media may have been removed after becoming unused; restoration
  still passes the same current media ownership and field validation.

Next: catalog/product/page templates, then independent
responsive controls and broader element presets. The database/history adapter
remains store-specific while in-memory editing history contains no product or
payment logic.

## Store Header And Footer

- [x] Actual preview selection opens header/footer settings, without letting
  these shared regions be accidentally reordered or hidden as content sections.
- [x] Header logo/text/tagline, logo height, inline/stacked layout, sticky toggle,
  optional cart/contacts and inherited or explicit background/text colors.
- [x] Footer simple/column layout, brand/logo, text, copyright, actual contacts,
  domain and ordered menu. Published merchant/legal links remain available.
- [x] Up to eight links per menu: home, catalog, own category, published own page
  or validated HTTP(S)/root-relative/anchor URL, with optional new tab.
- [x] Width-aware right offcanvas with backdrop, close button, Escape and focus
  handling; no empty guest menu toggle. Narrow layouts preserve reading order.
- [x] Navigation resolves for both path-based stores and store-host routes;
  removed/unpublished category/page targets are omitted on public rendering.
- [x] Header/footer menu edits participate in undo, draft autosave and explicit
  publication. Existing themes without chrome settings keep their content.

No arbitrary header widgets, injected HTML/CSS/scripts, new contact database or
SEO/platform-home changes are included in this stage. Full catalog/product/page
template composition and independent breakpoint controls remain later work.
