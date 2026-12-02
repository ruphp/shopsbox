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

- [ ] A versioned section/row/column/element document model, compatible with
  current themes. Semantic DOM and mobile reading order are part of that model.
- [ ] Insert/move/duplicate elements within columns and between sections.
- [ ] Per-element content/style/responsive controls with inherited defaults.
- [ ] Undo/redo, autosaved drafts, revision history and concurrent-edit protection.
- [ ] Editable header/footer, catalog, product and additional-page templates.
- [ ] SEO/accessibility/responsive validation for new document structures.

## Current boundary

This is not yet a free-layout page builder. It is the accurate canvas and editing
foundation for that work. Existing theme JSON, public storefront rendering and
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
