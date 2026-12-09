# Visual builder

## Product Principle: Configurable Constructor

ShopsBox is a constructor for different merchants, not a single shop styled to the platform owner's personal preferences. A visual preference should normally become a supported configuration option with a reasonable default, not the only mandatory layout. Preserve existing explicit merchant choices. Keep defaults usable without setup, and keep controls understandable to nontechnical owners.

For product lists this includes image ratio/fit and purchase controls: compact quantity-and-cart, separate quantity and cart, cart button only, or no purchase controls. Selecting a quantity is not a cart mutation; the visitor explicitly presses the cart button. Products with variants lead to variant selection. Private previews never place orders.

## YOOtheme Source Reference 2026-12-09

Inspected the user-provided local source, not only screenshots. Reference root:
`D:/Projects/roofperm/migration/fjord_demo/web/templates/yootheme/vendor/yootheme/`.
The older installation is also present under `D:/Projects/roofperm/site/templates/yootheme/`.

- `builder/config/customizer.json` declares the builder panel width as 500.
  `builder/elements/{section,row,column,headline,text}/element.json` also declares
  width 500. The generic theme panels in `theme/config/customizer.json` often use
  400, while the footer builder uses 500. Width is panel configuration, not a
  globally widened sidebar or an estimate based on text length.
- The Sidebar component in `theme-joomla/app/customizer.min.js` derives `minWidth`
  from the active panel, inherits width when opening a child panel and computes
  the displayed width as the maximum of the manual resize and panel minimum.
  ShopsBox follows this principle with compact menus and 500px builder surfaces,
  retaining its existing manual resize preference. Small viewports cap the panel
  to preserve the canvas; mobile uses the existing full-width panel.
- A section owns background/media, section width, padding and other outer
  presentation settings. A row owns columns, layout, gaps and alignment. A
  column may have its own background/media and padding. Elements keep their own
  content and settings. The screenshots' right-hand hover tools address these
  different levels, not a single undifferentiated block.
- These nested settings are a reference for later design. The user explicitly
  did not request implementing all YOOtheme controls now. No vendor code, new
  editor framework or personal preset library is imported by this change.

## Header Composition Reference 2026-12-09

Studied the provided YOOtheme source and the public `https://roofperm.ru/` page
using GET-only browser inspection, with third-party requests blocked. No live
site settings, Joomla modules or ShopsBox runtime were changed by this study.

- `templates/header.php` composes module positions `logo`, `navbar`, `header`,
  plus split/push positions, into left/center/right layout regions. These are
  containers for independent modules, not one array of navigation links.
- `templates/toolbar.php` separately renders `toolbar-left` and `toolbar-right`.
  `templates/header-mobile.php` has `logo-mobile`, `navbar-mobile`,
  `header-mobile` and dialog positions. Desktop and mobile placement are distinct.
- `templates/menu/navbar.php` renders menu items and children, with item-specific
  subtitle/icon/dropdown settings. It does not insert a telephone module between
  navigation items. `header-logo.php` handles logo content independently.
- `theme-joomla-modules/src/ModulesListener.php` and `ModulesHelper.php` provide
  module types, content, position and ordering, with independent edit permissions.
  Header layout, menu content, logo content and module content are separate concerns.
- On the live RoofPerm desktop header, the logo is in `.uk-navbar-left`.
  `.uk-navbar-right` contains a `ul.uk-navbar-nav` and a separate sibling
  `div.uk-navbar-item` holding the telephone. The mobile logo and toggle use the
  mobile header, not the desktop navigation list. GET-only inspection screenshots
  are in ignored `backend/var/yootheme-reference/`.
- Confirmed ShopsBox mismatch: `_chrome_header.html.twig` currently puts phone
  and email inside `nav.storefront-menu`, followed by account/owner links.
  `_appearance_chrome_fields.html.twig` combines brand, layout, contacts, cart and
  menu settings and labels contacts as being in the menu. Moving or renaming a
  checkbox alone does not provide the composition model requested by the owner.

Future header work must separate layout/positions, logo, navigation items and
additional modules such as contacts and commerce tools, preserving existing
merchant content and independent mobile behavior. This is the basis for the
requested correction, not a claim that the modular header has been implemented.

## Sidebar Header Navigation Refresh 2026-12-09

Implemented the first scoped correction after studying the provided source and
the official Page Builder, Customizer, Menus, Modules and Header documentation:
`https://yootheme.com/docs/joomla/page-builder`,
`https://yootheme.com/docs/joomla/customizer`,
`https://yootheme.com/docs/joomla/menus`,
`https://yootheme.com/docs/joomla/widgets-and-modules`,
`https://yootheme.com/docs/joomla/header-and-navbar`.

- Layout -> Header is a compact submenu: layout/background, logo/name,
  navigation, contacts and shop buttons. Opening one part displays only its
  fields. Clicking the logo, navigation, contacts or commerce group in the
  preview opens that corresponding part. Header-wide clicks open the submenu.
- Header and footer navigation are compact item lists. Selecting an item opens
  its own fields; adding, reordering and deleting keep existing link validation
  and serialization. Invalid hidden items are opened before native form
  validation focuses them. Back navigation preserves in-memory unsaved values.
- Logo/name/size and contact controls have moved, not been duplicated. Existing
  persisted `chrome` fields remain the storage contract, with no new migration,
  default-content replacement or forced reapplication of a starter kit.
- Contacts now render outside `nav.storefront-menu`, separately from cart and
  favorites tools. The responsive menu accounts for independent module widths.
  On small screens the brand/toggle and contact/tools occupy separate rows.
  Demo numbers remain non-actionable. Existing menu destinations and phones
  are preserved.
- The left panel uses more horizontal inset and clearer spacing between field
  groups. Menus remain compact while item/part editing uses the contextual
  wider panel. No personal library, module marketplace, mega-menu builder or
  arbitrary position editor is claimed as implemented by this change.

Current browser checks: `header-navigation.cjs`, `header-style-matrix.cjs`,
`editor-panel-width.cjs` and `manual-appearance-save.cjs`. They cover focused
editing, preservation/save, validation, header/footer links, mobile navigation
and all 15 styles. Production release evidence is recorded separately in
`docs/releases/thematic-start-20261209.md` after deployment.

## Landing Constructor Refresh 2026-12-04

Current published runtime: `030b129b79810aee586b0c9f20e8854067487ed2`, at
`2026-12-04T14:18:04Z`, from `firstAfterRuphp/landing-builder-refresh-20261204`.
The production Git reference and deployed-release manifest agree. Later
documentation-only commits do not change the published runtime.

- Updated only `#launch` copy and two constructor illustrations, in agreement
  with the SEO chat. Available sections/rows/columns/elements, page and catalog
  templates, shared styles, preview, draft and publication replace the obsolete
  description. Title, H1, canonical, hero/brand, other sections and social preview
  remain unchanged. This is content maintenance, not evidence of ranking growth.
- Replaced both invented HTML interface mockups with actual 1600x1000 editor
  captures: `shopsbox-builder-structure-20261204.jpg` and
  `shopsbox-builder-style-20261204.jpg`. Captures use an isolated local demo store
  without personal information or production customer data. Captions, descriptive
  alt text, dimensions, lazy loading and full-size links are provided.
- Installed exactly four runtime files: the homepage Twig, its existing scoped
  CSS and two versioned JPEG assets. All 591 deployed tracked runtime files match
  Git byte-for-byte, apart from the deliberately absent test services config.
  No migration, process restart, environment or commerce-data change was made.
- Local and real production Playwright checks passed at 320/390/768/1440px,
  including loaded captures, full-size link, no overflow/JavaScript errors and
  preserved title/H1/canonical/hero. All seven public Twig templates pass lint.
  The existing production read-only help verifier still passes nine catalogs,
  account snapshots and guest/role/CSRF guards. Schema remains at 42 versions.
- Source and PostgreSQL backups are retained in
  `/root/shopsbox-landing-030b129b7981` and downloaded with verified SHA256 to
  ignored `backend/var/private/landing-release/030b129b7981`. The scoped release
  script can restore the previous Twig/CSS without broad database restoration;
  versioned image assets remain available to cached clients after rollback.

## Owner Help Integration Checkpoint

Work branch: `firstAfterRuphp/owner-help-tours-20261204`. Help introduced in runtime
`fb950d3329c6fc8b67e5a8419408f0ac95bc633c`, at `2026-12-04T13:42:04Z`.
Feature defaults remain disabled in source; production explicitly enables them.
No new SiteWidget account/project/key or quota change was made. The integration
uses the existing ShopsBox project, public key 14, with overview tour ID 5.
The public landing retains feedback/support and SMS; owner instructions/tours
are for the authorized workspace, not a second floating chat on the landing.

- Stable non-input `data-help` targets cover nine canonical page contexts.
  Actual product IDs, URL query/hash, form values and contact details are not
  catalog context. The overview navigation target is the visible desktop menu
  or mobile menu button, never a required hidden drawer target.
- A distinct seven-step interface overview explains navigation without asking
  the user to create, save or publish anything. Practical first steps and
  task-specific guides remain separate. The dashboard has a direct overview
  command when its actual tour ID is configured, with repeatable Help entry
  points in the desktop sidebar, mobile topbar and editor.
- SiteWidget supplies its own self-hosted help-only engine. The pinned account
  artifact is SDK source `2194e4312ba9581e18c6a389e75a256f2ba11daf`, SHA256
  `a24ac6dea56325de1280d1c4b704d818c957575497da94f0f898a0266820735a`.
  Its manifest/license are beside the asset. No standard widget, ads, Metrika or
  tour scripts are restored inside canvas/preview frames. Editor CSP is not
  relaxed. Account-history capability is checked explicitly before launch.
- Reviewed generic SiteWidget content contains nine articles, nine hints and
  ten tours. Fixtures are pinned to backend source
  `fe90b817f40582abae1e4c9c2bde3353d31167a3` with per-file checksums under
  `tests/Support/owner-help-catalogs`. Constructor navigation and local undo vs
  server version-history wording were reviewed against the actual interface.
- The authenticated `/owner/help/catalog` gateway accepts only a canonical
  pathname. It uses a fixed HTTPS endpoint without client headers/identity,
  bounds response bytes/time/redirects and validates exact v1 schema,
  references, page-specific selectors and inert HTML before returning no-store
  JSON. Unsupported contexts such as authentication/service/canvas do not embed
  help. No tour creates products/orders, saves/publishes or fills fields.

The owner subsequently requested account-linked history. This supersedes the
initial anonymous-only progress boundary, not the restrictions against leaking
query/DOM/fields or loading the public widget inside the editor.
The local v2 gateway derives canonical user/store UUIDs from the current server
session, active owner role and selected tenant/store, never from browser IDs.
Fixed server-to-server read/event POST requests use a dedicated private scoped
credential. Browser events require CSRF and the current snapshot context hash;
that hash is a stale-session guard, not proof of authorization. Exact object,
step, revision and optimistic state-version validation prevents cross-context
or stale updates. Credentials and history do not fall back to anonymous success.

`SHOPSBOX_HELP_PUBLIC_KEY`, `SHOPSBOX_HELP_INTRO_TOUR_ID` and
`SHOPSBOX_HELP_HISTORY_ENABLED` default to 0. `SHOPSBOX_HELP_TOKEN_FILE` defaults
to `var/private/sitewidget-help-token`, outside Git/webroot. No actual credential
is part of these sources. The account-capable SDK and provider deployment were
verified before production account history was enabled.
An older cached SDK cannot silently fall back to anonymous progress.

Account integration QA uses the real authorized owner UI with an intercepted
provider fixture at 390/1440px. It verifies server resume in a fresh browser,
completion ACK/retry with the same event ID, explicit replay of completed tours,
readable articles on receipt failure, stale-session rejection, canceled direct
overview startup and capability fail-closed. No browser identity, URL query/hash,
form values or contact details enter help requests. These local checks were
followed by the production checks below.

Checkpoint verification: 478 unit tests / 1423 assertions, container/Twig lint,
unique visible anchors on all nine contexts, launcher failures/privacy and
320/390/1440px checks. The reviewed content browser run completed 18 article
views, 20 tours and 94 steps across desktop/mobile; before/after hashes of
stores, pages, appearance revisions, media, products, variants and orders agree.
These initial checks used a local fixture provider.

## Owner Help Production Release 2026-12-04

- Installed the exact 31-file allowlist from `fb950d3` against `cdef7d2`.
  All 589 deployed tracked runtime files match Git byte-for-byte, excluding the
  deliberately absent test-only `config/services_test.yaml`. The production Git
  reference and `var/deployed-release.json` agree. ShopsBox schema stays at 42
  migrations; no commerce, merchant-page or appearance data writes were made.
- Production flags use key14, actual overview ID5 and account history. The new
  `.env.prod.local` contains only these three nonsecret flags. Existing
  `.env.local`, public templates/SEO/brand assets, Sales code and private service
  information retain their protected hashes. No standard widget or analytics
  was added to the authorized workspace or canvas frames.
- The real production kernel verified guest 401, unassigned-role 403, missing
  CSRF rejection, strict query validation, all nine catalogs and account
  snapshots, and the configured seven-step overview. Verification ran inside a
  read-only ShopsBox database transaction without business or history events.
  Authorized UI behavior was checked locally with the same pinned SDK; this
  kernel verification is not a production browser login.
- Production public browser checks passed at 390/1440px for platform, demo home
  and catalog: own images loaded, no horizontal overflow or JavaScript errors,
  no private help embed, guest help APIs rejected access, and the downloaded SDK
  matches its pinned SHA256. Third-party scripts were blocked in this check.
- SiteWidget partner release `8b31f64dfca7860ff3f9dcc28787bb78f6969c76`
  installed only its 12 runtime paths and one explicit additive history
  migration. Its real API checks cover nine catalogs, scoped credentials,
  persistent resume, actor isolation, stale-state conflicts, article receipts
  and idempotent retries. Synthetic history rows were removed by exact namespace.
  Public before/after configuration is equal with support-only modules; existing
  project count, plan, params, support and SMS settings are unchanged. No test
  SMS or real chat messages were sent for this release.
- Preflight and post-drain cutover source/database backups are retained under
  `/root/shopsbox-help-fb950d3329c6` and downloaded with verified SHA256 to the
  ignored local `backend/var/private/help-release/fb950d3329c6` directory.
  Provider source/database/seed receipts are also backed up and downloaded by
  the SiteWidget chat. Secrets, backups and production records are not in Git.
  `deploy-owner-help.sh --rollback` restores only known source/flags and retains
  provider history data. It never performs a broad database restore.

## Visual Editor Production Release 2026-12-04

Published runtime: `cdef7d205715846e87f3d7fd97edad09433cd4b7`, from
`firstAfterRuphp/visual-editor-navigation-20261203`, at `2026-12-04T11:12:52Z`.
The production Git reference and `backend/var/deployed-release.json` agree.
Later documentation-only commits on that branch do not change this runtime SHA.
Earlier statements below that production was unchanged describe their individual
implementation checkpoints, not the current deployment state.

- Installed the exact 140-file allowlist against baseline
  `eec6ebfe9904d7b11ac94d1f48c5264024f0376e`. Post-deploy comparison verifies all
  572 deployed tracked runtime files against the release, excluding the same
  deliberately absent test-only `config/services_test.yaml`.
- Applied the three additive migrations, advancing production from 39 to 42
  versions. Container and all 53 owner/storefront Twig templates pass lint.
  FPM is running, the maintenance flag is absent and both public hosts return 200.
- Landing/SEO templates, platform/brand assets, Sales code and the private
  service profile retain their protected checksums. No CRM, payment activation,
  shipping-provider changes or merchant content publication accompanied this
  release. Existing storefront themes are not converted to composed layouts.
- The exact release passed 378 unit tests / 1189 assertions plus the local
  `owner-navigation.cjs`, `page-composition.cjs`, `media-folders.cjs` and
  `checkout-delivery.cjs` scenarios. These cover private/public draft separation,
  owner navigation, media classification, component rendering, checkout/replay,
  tenant/CSRF guards and 320-1440px layouts without production orders or SMS.
- The production read-only kernel verifier exercised an existing authorized
  owner's editor and catalog/product previews, guest/unassigned/CSRF rejection,
  isolated HTML and bounded fragment pagination. Its before/after snapshots
  confirm unchanged stores, appearance revisions, products, variants and orders.
  This is internal authorized-route verification, not a real browser login.
- Public production browser checks passed for the platform, demo home, catalog
  and product at 1440/390px: own images load, no horizontal overflow or script
  errors, guest owner/service redirects and private API 401/no-store responses.
  GET-only QA requests identify as a bot to avoid product-view counters;
  third-party scripts are blocked. Desktop and mobile screenshots were inspected.
- A pre-existing external landing image from `images.unsplash.com` failed in
  both browser viewports with `net::ERR_CONNECTION_CLOSED`. It is outside the
  release allowlist and was not replaced. This warning does not mean every
  external image or third-party widget was verified successfully.
- Source/database snapshots exist on the server and this computer; archive
  catalogs and SHA256 were verified, including the fresh post-drain cutover
  snapshot. Private evidence is under
  `backend/var/private/editor-release/cdef7d205715846e87f3d7fd97edad09433cd4b7/`.
  These remain release rollback snapshots, not full VPS/media/offsite backups.

The first attempt (`9e75ece7e902e3775619d71d76b42b61033c32df`) stopped before
copying code or migrating because the first request after nginx's graceful
reload still reached an old worker. Automatic recovery restored service on the
baseline. The committed fix waits for both maintenance responses before
stopping FPM; seven isolated lifecycle cases, including that delayed reload,
passed before the successful deployment. No uncommitted runtime hotfix was used.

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
- [x] Per-element content/style and inherited responsive alignment/text/spacing.
- [x] Undo/redo, autosaved drafts, revision history and concurrent-edit protection.
- [x] Editable header/footer with store-scoped ordered navigation.
- [x] Catalog/product templates with mandatory commerce components and optional
  composed sections above or below them.
- [x] Additional-page template composition.
- [x] Read-only content preflight for composed layout elements.
- [ ] Full SEO/accessibility/responsive auditing of document structures.

## Current boundary

This is a constrained section/row/column builder, not an arbitrary free-layout
editor or a replacement for the catalog data model. Existing theme JSON, public storefront rendering and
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

## Layout Content Preflight

- A compact Check button/count opens an on-demand dialog. It scans the current
  unsaved composed layout: home/catalog/product together for theme editing,
  or the active informational page independently. Disabled sections are omitted.
  It reports empty headings/text/images/button labels/HTML, missing image alt
  and unsupported button-link syntax. Empty button URLs retain the catalog
  fallback and are not errors. Built-in blocks and HTML-frame contents are not
  inspected; this is not a complete SEO, accessibility or responsive audit.
- Selecting a finding opens its surface, section ancestry, content tab and exact
  field. Labels are rendered as text. Checks never save/publish, perform remote
  link requests or block existing draft/publication actions. Server validation
  remains authoritative. Counts update after ordinary edits, page structural
  changes, section toggles, undo/redo and switching page/theme scopes.
- Image elements have an optional boolean decorative flag. Their saved alt is
  retained but disabled while decorative; preview and public output use empty
  alt. Unchecking restores the saved description. Legacy documents omit the
  false flag canonically. Theme/page/library share normalizer and renderer;
  malformed flag types are rejected. No migration is needed.
- Existing disabled theme layout sections now receive unchecked controls on
  initial render instead of being re-created as enabled by the editor core.
  This preserves their state through reopening, draft saving and publication.
- Verification: 377 unit tests / 1173 assertions; pure scan tests and real
  browser checks for theme/page isolation, no-write checks, field/surface focus,
  hidden sections, escaped labels, decorative alt, undo/redo, advisory save and
  publication, unchanged unsafe-link rejection and 320-1440px dialogs.
  This stage is local/release-branch only; production is unchanged.

## Section/column stage

- [x] Opt-in `layout_document` version 1. Existing stores are not converted.
- [x] Section background/padding; rows with 1-4 columns and equal/2:1 presets.
- [x] Plain heading (H2-H4), text, own media image/alt, button and existing
  product collection elements; inherited theme colors and explicit overrides.
- [x] Add/copy/remove/reorder, cross-column mouse drag in sidebar/canvas and
  a keyboard-accessible destination select. Changing column count keeps items.
- [x] Mobile columns stack in DOM reading order. Narrow product columns use
  one card. Optional HTML uses the isolated scriptless frame described below;
  it does not grant parent-page CSS or JavaScript execution.
- [x] Layout images remain protected in both saved draft and published theme.
- [x] Stale clients cannot silently discard a stored nonempty layout.
- [x] Independent per-breakpoint element alignment, text size and spacing.
- [x] Responsive row wrapping and gaps, without changing physical columns.
- [x] Custom column widths using the existing 12-share row model.
- [ ] Further element-specific controls.
- [x] Common style drill-down menu inspired by the supplied YOOtheme reference:
  one settings group at a time, Back navigation and wide actual canvas.
- [x] Optional inherited design tokens: section/mobile spacing, gaps, card
  padding, separate card/image/button/input radii, typography, colors,
  button padding, field height, card border/shadow and header/footer padding.
- [x] Undo/redo, history and concurrent edit protection.
- [x] Catalog/product template composition around protected commerce components.
- [x] Additional-page template editing.

Limits: 128 KiB JSON, 8 sections per surface (24 total), 6 rows/section, 4 columns/row, 12 elements/column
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

Next: custom column widths and broader native element presets.
The database/history adapter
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

No arbitrary header widgets, new contact database or platform-home changes are
included in the header/footer stage. Additional-page composition and independent
breakpoint controls remain later work.

## Composed Commerce Templates

- One section/row/column/element model serves home, catalog and product surfaces.
  Each surface permits eight extra sections, sharing the overall 100-element and
  128 KiB document limits. Existing unmarked sections remain on the homepage.
- Catalog and product commerce components are always rendered and cannot be
  hidden, removed or dragged away. Catalog products, prices, variant selection,
  quantity and purchase retain their server-owned behavior.
- Extra sections have before/after placement. Catalog sections default
  to first-page-only and can instead remain on every page. Side areas are
  deliberately excluded to keep templates straightforward.
- The same editor handles columns, text, H2-H4, own media, buttons, product
  collections, dividers and optional sandboxed HTML. HTML has no scripts, event
  handlers, forms, same-origin privilege or top navigation. Custom CSS stays
  within that isolated frame; native semantic elements remain preferable for
  content that should participate directly in page SEO. Height is 80-1200px.
- Catalog settings: desktop 2-5 columns, mobile 1-2, page size 12/24/36, image
  ratio/fit and optional card metadata. Responsive column reduction prevents
  narrow layouts from squeezing cards beyond usable widths.
- Product settings: gallery proportions/position, thumbnail position and
  description/attribute placement. Prices, variants and galleries are unchanged.
- Owner-only preview switches between actual home/catalog/product templates,
  with published products scoped to the current store and no view-counter/cart
  writes. The same draft, undo, revision and conflict protections apply.

## Catalog Pagination

- Database count and bounded page query use store/publication/category scope
  and deterministic created_at/id ordering. Invalid/out-of-range pages are 404.
- Ordinary crawlable page links and full HTML work without JavaScript. Page one
  has the base canonical; later pages have their own ?page=N canonical/title.
- Progressive enhancement requests only the catalog fragment and metadata, not
  surrounding sections. The required catalog component alone is replaced; first
  page section visibility toggles without remounting its DOM. URL, Back/Forward,
  focus and scroll return to the catalog. Modified clicks remain native.
- Aborted/stale requests cannot win a newer navigation. Network/protocol failure
  falls back to normal full navigation. JSON responses are no-store/noindex and
  carry Vary: X-ShopsBox-Catalog to distinguish them from document responses.
- Direct later-page HTML omits first-page-only sections entirely. If a session
  starts there and later opens page one, normal navigation rebuilds the complete
  first page once; later-page transitions remain component-only. Sessions that
  start on page one keep and toggle those original section nodes in memory.
- No production store themes are rewritten on deployment; owners opt into
  composition through draft/publication. No new migration is needed.

## Navigation Rework Plan

The editor is being reorganized around separate left-panel screens and one
wide live preview, following the YOOtheme interaction reference. The catalog
and product composition work is local only until this interface is verified.

- [x] Preserve the catalog/product implementation in an isolated working tree.
- [x] Commit a local checkpoint before changing editor navigation.
- [x] Full-height editor shell, root navigation, Back/Close, persistent save and
  device controls, independent sidebar scrolling and adjustable sidebar width.
- [x] Compact section/row/column/element overview. Open one settings screen at
  a time, with content/settings separation and preview selection in both directions.
- [x] Separate global styles, home editing, catalog/product templates and
  header/footer menu editing. Keep current controls and stored values intact.
- [x] Bring additional-page editing and metadata dialogs into this navigation;
  the existing protected merchant-page editor remains available as a fallback.
- [x] Preserve undo/revisions/autosave/explicit publication and stale-edit guards.
- [x] Verify desktop/mobile, keyboard navigation, pointer editing, old themes,
  required commerce components, component pagination and failure recovery.
- [x] Review the local interface before a scoped Git production release.
- [x] Compose additional pages with the shared section/row/column elements.
- [x] Store-private reusable section library, independent copies across surfaces.
- [x] Own-image picker with search, previews and direct upload for native elements.
- [x] Separate ready icon/avatar tabs in the ordinary media library.
- [x] Inherited responsive element alignment, text size and vertical spacing.
- [x] Responsive row wrapping/gaps with original column proportions or equal tracks.
- [x] Custom column widths with balanced shares and preset recognition.
- [ ] Further native elements and controls.

Do not duplicate Joomla internals or import the supplied YOOtheme package into
the application. The archive and official documentation are interaction and
architecture references. No sidebar content areas around commerce components.

Checkpoint: `1034860` retains the previous catalog/product work, not a production
release. Navigation is developed in `firstAfterRuphp/visual-editor-navigation-20261203`.
The current isolated local stand is port 18102; the older user stand is not replaced.

Navigation verification: 298 PHPUnit tests / 1023 assertions; actual browser
checks cover root/back navigation, global style panels, catalog/product tree,
one-object tabs, sidebar cross-column mouse drag, canvas selection, hover,
undo/redo, draft isolation, restored save context, autosave/stale conflicts,
sidebar resizing/hiding and 320-1440px viewports. Separate runtime browser checks
cover component pagination, first/all sections, direct/no-JS pages, URL/canonical,
Back navigation, stale/network fallback, host/category scope and sandboxed HTML.
Twig and container lint plus a read-only kernel verifier pass on the local stand.

The old all-fields-at-once browser scenarios need navigation-aware adaptations
before the production release gate. `layout-builder.cjs` now uses the visible
page tree, object tabs and media picker on the current isolated stand, preserving
its real canvas drag, malicious/foreign/stale input, draft/publication, tenant
isolation and responsive storefront checks. `catalog-templates.cjs` now uses
the visible Templates menu, section/object tabs and product selector, with an
explicit private draft checkpoint before switching from catalog to product.
It retains mandatory components, first/all-page sections, scriptless HTML,
undo/redo, draft/publication, fragment-only pagination, stable surrounding DOM,
URL/canonical/history, stale/network fallback, category/host scoping, no-JS and
320-1440px public checks. Both navigation-aware scenarios pass on the current
isolated stand. Older all-fields-at-once harnesses are not claimed to pass
unchanged against the drill-down interface. Their remaining adaptation is test
maintenance; the final scoped regression and its exact source revision are
recorded in the production release section above, alongside the newer focused
implementation checks documented here.
The checkpoint deployment script is not the
deployment path for this branch; its base, branch and runtime manifest must be
updated after interface review. No code from the reference archive is bundled.

## YOOtheme Comparison And Release Boundary

Reviewed against official documentation on 2026-12-04. This is a prioritized
proposal, not a statement that the missing controls are implemented or a new
set of blockers for the current editor release.

| Candidate | Current ShopsBox boundary | Proposed follow-up |
| --- | --- | --- |
| Linked images and anchors | Native images have no link field; fragment links have no owner-defined target control | Small first enhancement for category/promotion links |
| Accordion and tabs | Home FAQ exists; no reusable native accordion/tab element on arbitrary pages | Delivery/care/FAQ content; product facts must come from catalog fields |
| Responsive table | Product attributes exist; no native content-table editor | Size charts and structured reference information |
| General photo gallery | Product/variant galleries exist; no standalone page-gallery element | Store interiors, packaging and examples |
| Device visibility | Device typography/grid overrides exist; no per-device element visibility | Optional presentation control, never a way to remove commerce essentials |
| Panel and video elements | Text/images/rows and sandboxed HTML exist; no dedicated panel/video element | Later convenience, with accessible media controls and privacy review |

Reference capabilities: [basic elements](https://yootheme.com/docs/joomla/basic-elements),
[multiple-item elements](https://yootheme.com/docs/joomla/multiple-items-elements),
[shared settings](https://yootheme.com/docs/joomla/elements),
[dynamic content](https://yootheme.com/docs/joomla/dynamic-content).
The priorities and store-specific boundaries above are engineering judgment,
not recommendations or compatibility guarantees from YOOtheme.

Do not rebuild existing product collections/carousels, curated testimonials,
benefits, FAQ, product/variant galleries, section-library copies, styles or
responsive grid controls just to match reference element names. Preserve the
mandatory catalog/product component and its authoritative catalog data rather
than enabling manual copies of live price, stock or purchase controls.

Catalog search, sorting and filters are a separate commerce milestone. The
current catalog component provides categories and internal pagination, not
these tools. These buyer workflows take priority over decorative animation,
parallax, mega menus, infinite nesting or a universal arbitrary-data binder.

The current release boundary is unchanged: finish navigation-aware regression
checks and the local interface review, inventory the migrations/runtime files,
then prepare a new Git deployment against a freshly verified production base,
with source/database backup, explicit rollback and post-deploy checks. Do not
run the older fixed-base deployment script against this multi-commit branch.
An initial local test pass is not production verification or release approval.
New element types and broad automated accessibility auditing remain follow-ups;
discovered accessibility/security regressions in current controls are release
blockers and must not be postponed under that label.

### Production Release Gates

- [x] Adapt the original composed-layout browser scenario to visible navigation.
- [x] Adapt catalog/product composition and pagination coverage without hidden
  control interaction or bypassing unsaved-change protection.
- [x] Verify the local migration state: 42 executed/available, no missing or new
  versions; current version is `Version20261203050000`. This is local evidence,
  not a production schema check.
- [x] Validate the local service container after the accumulated DI changes.
- [x] Review the legacy-harness boundary and run the final scoped regression on
  exact release `cdef7d205715846e87f3d7fd97edad09433cd4b7`: 378 unit tests plus
  owner navigation, page composition, flat media folders and checkout/delivery.
  Do not describe every older all-fields-at-once harness as rerun or passing.
- [x] On 2026-12-04, verify the current production Git reference and runtime
  manifest as `eec6ebfe9904d7b11ac94d1f48c5264024f0376e`; compare all 507 deployed
  tracked runtime files byte-for-byte with that commit, with no drift. The only
  omitted tracked file is `backend/config/services_test.yaml`, a test-only
  configuration not deployed to production. Production has 39 migrations,
  current `Version20261203020000`; the three new versions are absent.
- [x] Prepare and run the new multi-commit inventory/preparation script against
  production; verify exactly 140 runtime files and reject unexpected paths,
  drift, new-file collisions and schema differences. Protected landing/SEO,
  brand, Sales and private-profile fingerprints remain unchanged.
- [x] Back up source/database on the server and this computer, verify SHA256,
  restore the database into an isolated local instance and rehearse the three
  additive migrations: `Version20261203030000` (page draft/public layout),
  `Version20261203040000` (section library) and `Version20261203050000` (flat media
  folders). Rehearsal advances 39 to 42 versions, preserves every existing row
  across 28 application tables (new columns excluded from old-field comparison),
  keeps default page layouts/empty folders/library, and passes read-only
  catalog/product preview, access and fragment-pagination checks.
- [x] Prepare the apply/code-rollback script and verify a ShopsBox-only
  maintenance gate with real nginx, file operations and an old-code/migrated-DB
  rehearsal. Seven isolated mocked lifecycle cases cover success/manual rollback,
  a delayed graceful nginx reload,
  failures after migration/cache/verifier/readiness and failed automatic recovery
  followed by operator retry. This is not a production cutover rehearsal.
  Migration `down` methods delete new stored data; automatic schema rollback
  after writes is not an acceptable default.
- [x] Run production cutover check-only mode with no maintenance/code/schema
  changes; validate the inherited lock, source/baseline/nginx guards and one-off
  CLI service invocation. CLI reports PHP 8.4.27, expected working directory and
  readable application configuration; no secret values are printed.
- [x] Deploy the exact Git release with a maintenance/compatibility window for
  code and schema, then verify production source/schema/access, read-only
  authorized previews and public storefront/media/mobile output. Draft saves,
  publication and checkout mutations are verified locally, not repeated against
  real production store data. See the release section for the external-image
  warning and the distinction between kernel access checks and browser login.

The branch also changes `config/services.yaml` for application wiring; it cannot
be treated as an unchanged protected file by blindly reusing the earlier
commerce-template deployment script. Review its exact changes against the live
configuration before deployment. No production command is part of these local
browser checks, and passing them does not mark the final production gate done.

`ops/releases/visual-editor-files.txt` lists exactly 140 changed runtime paths.
The reviewed DI difference adds only the section-library and media-folder
repository bindings. `prepare-visual-editor.sh` verifies a Git bundle and its
exact branch/commit, baseline reference/manifest, every changed path and existing
file, all 507 baseline runtime files, protected files and the complete expected
39-version schema history. It rejects new-file collisions and unexpected paths.
It stages metadata only; it cannot install application files, run migrations,
update the production reference or restart a service.

The optional `--backup` mode creates an operator-private source archive, baseline
Git bundle and PostgreSQL custom-format dump, plus checksums and restore/source
catalogs. Archive listing is not a restore rehearsal; the 2026-12-04 run also
performed the separate isolated restore/migration/read-only application
rehearsal described above. The backup is a release
rollback snapshot, not a full VPS/media disaster-recovery backup. Existing file
URLs, uploads, private service profile, landing/brand assets and live database
remain untouched by preparation. Re-run all drift/schema checks at apply time;
a preparation pass is not permission to apply against a changed production base.

### Cutover Implementation

`deploy-visual-editor.sh` has explicit check/apply/code-rollback modes. The
initial preparation and subsequent operations share one inherited file lock.
The script rejects changed Git/runtime/nginx bases, verifies its own/helper
source against Git and uses the exact runtime inventory. Application writes
use checked regular files, reject protected paths/symlink traversal and replace
each file atomically. Recovery validates the backup archive's exact file list
and removes only the new release files, never uploaded media or directories.

The maintenance include applies only to the existing ShopsBox virtual host.
The external listener returns 503 with Retry-After/no-store; the existing
127.0.0.1:8082 listener remains available for readiness. Forwarded headers do
not select that exception. The nginx file insertion is pinned to its reviewed
hash and tested before graceful reload. No unrelated virtual host is modified.

Apply then drains/stops only the ShopsBox PHP container using its configured
SIGQUIT, takes a fresh source/database snapshot, installs code and runs offline
one-off CLI commands without dependencies or published service ports. Migrations
have bounded database lock/statement timeouts. Cache/container/template checks,
read-only application verification and bounded internal readiness retries
precede the production-reference update and opening of external traffic.

Failures restore the old source/reference without schema down or automatic
database restore. Failed recovery retains maintenance. Operator code rollback
can also recover known partial installs, but rejects foreign source edits.
Its journal records the retained schema. The old UI will not expose newly added
features until the code is upgraded again; retention is not feature parity.

Local evidence: real nginx maintenance/private-port/other-host probes;
atomic install, partial failure and archive/path protections; baseline code
booted against a restored 42-version schema containing new folder/library data,
with owner/editor/media/catalog/guest guards and all table data unchanged.
The six mocked lifecycle cases and a production check-only run also pass. The
failure tests exposed and fixed duplicate recovery from inherited subshell ERR
traps: only the main shell may initiate rollback. Other release gates above
remain independent; these results do not mean application code was deployed.

Implementation references: [Docker one-off service execution](https://docs.docker.com/reference/cli/docker/compose/run/)
and [nginx rewrite conditions](https://nginx.org/en/docs/http/ngx_http_rewrite_module.html).

## Editing Sessions And Card Collections

- Breadcrumbs follow the actual section/row/column ancestry, not previously
  visited settings. Returning to an ancestor preserves the current form.
- Leaving an edited surface for its menu or closing the editor prompts to stay
  or discard. Autosave is recovery, not an explicit manual save. Confirmed
  discard restores the draft captured on entry and removes that session's
  recovery revisions. Published settings and earlier manual versions are kept.
- Per-tab editing tokens are scoped to the authenticated session, store and
  tenant. Discard requires CSRF and a matching locked theme version; concurrent
  changes block rollback rather than overwriting another tab. Manual saving
  ends that editing token. Session records expire after six hours and are
  bounded to eight tabs; recovery and manual histories have separate limits.
- Review photo shape/rating controls use equal-width columns independently of
  the photo preview/button row. Labels and selected values fit at sidebar
  widths 280, 320 and 520px.
- Benefits and reviews each support grid or horizontal carousel, independent
  desktop/tablet/phone column counts, spacing, optional arrows and autoplay.
  Empty content is still omitted. Collections reuse the product carousel
  controller, with native touch scrolling, keyboard access, pause on hover or
  focus, reduced-motion support and no arrows when everything fits.
- Existing themes keep a default grid and require no data migration. Settings
  use the same preview, manual draft, autosave and publication validation path.
  No production store settings are changed by this local work.

Verification for this stage adds session unit tests, a synthetic repository
discard/retention/race check and browser scenarios for cancellation, discard,
CSRF/token/guest protection, stale-tab rollback, responsive review fields,
grid/carousel settings, autoplay and reduced motion. Production review and
navigation-aware adaptation of older browser suites remain separate gates.

## Informational Pages In The Editor

- Pages now lists the five existing store-information documents and custom
  pages. Opening a title edits that page in the left panel with the actual
  storefront draft preview on the right. The settings icon opens page details
  without replacing the currently previewed surface.
- New pages, draft saving, explicit publication, unpublication and draft
  deletion reuse the existing merchant-page use case, 30-page limit, owner
  authorization and locked optimistic revision check. Existing URLs, plain-text
  content, public rendering and legal content hints remain intact.
- Page forms are separate from the appearance form. Saving/publishing a page
  never saves/publishes the store theme. Theme undo/autosave controls are hidden
  while editing page text; native textarea undo remains available. Leaving an
  unsaved page asks before dropping only its local edits.
- The private page API and POST canvas require authentication, store-owner
  scope and CSRF for writes/previews. GET/list and canvas do not write content.
  Canvas escapes text, disables third-party integrations and blocks navigation
  and form submissions. Older/stale preview responses cannot replace a newer
  page or a resumed appearance preview.
- Conflicting page edits stay local and can explicitly reload the saved
  revision after confirmation. Unpublishing preserves unsaved local text.
  Page and properties views are checked at 320/390/768/1440px.
- The initial page integration retained the text editor. Composed layouts are
  now implemented below; independent per-page SEO fields remain future work.

## Composed Informational Pages

- Each informational page has its own draft/published layout, independent of
  the store theme and other pages. Migration `Version20261203030000` adds JSONB
  columns only; existing titles, text, URLs and publication state are untouched.
- The main title/text component remains present. Up to eight optional sections
  sit before/after it, each using the same row/column renderer, validated native
  elements and HTML sandbox as home/catalog/product. A page has at most 100
  elements and 128 KiB of layout JSON. Enabled flags and ordering are page-local.
- The existing layout editor core is mounted with a page adapter, not copied.
  A shared object-fields helper serves content/settings/advanced tabs. The page
  tree supports ancestor navigation, pointer column/section ordering, hiding,
  copying and bounded in-memory layout undo/redo. Body text retains native undo.
- The ordinary page list and the legacy text editor link directly to the
  requested page in the visual editor; the legacy text route remains available.
- Save/publication snapshots the entire page atomically under its existing
  revision lock. Preview validates the same document and performs no writes.
  Old text-only clients preserve a stored layout when omitting the new field.
  Unpublish/delete ignore unsaved layout payloads and retain revision protection.
- Published pages use only the published layout. Visible custom layout content
  can replace the old plain-text body; the five seller-information documents
  still require their body text before publication. The main H1 cannot vanish.
- Media is resolved from the current store; submitted image URLs are ignored.
  Draft and published page references protect files in the shared media library.
  Product elements use the store's published collections and scoped products;
  text-only pages do not load the product catalog. HTML stays scriptless in an
  opaque-origin iframe with navigation/forms blocked.
- Local verification covers draft/public isolation, legacy preservation, read-
  only preview, stale and malformed/foreign-media rejection, media protection,
  drag and undo/redo, subdomains, no-JS output and 320-1440px layouts. This remains
  local/release-branch work; no production migration or publication was run.

## Reusable Section Library

- Owners can snapshot a composed section into their store's private library,
  search/rename/delete saved entries and insert independent copies on home,
  catalog, product and informational pages. Inserts renew every node ID, adopt
  the destination surface and pass the destination's existing limits. This is
  copy semantics, not linked/global content: changing or deleting a library
  entry never rewrites existing page copies.
- Library saves do not save or publish the source theme/page. Discarding that
  editor session does not delete an explicitly saved library entry. Inserts
  remain unsaved page/theme edits, with the usual undo/draft/publication rules.
- Migration `Version20261203040000` adds a separate store/tenant-scoped table.
  The owner API is private/no-store/noindex, with CSRF for mutations, revision
  guards for rename/delete and an advisory-locked cap of 50 entries per store.
- Snapshots reuse the layout normalizer, including own-media resolution, HTML
  limits and published/saved-draft product collection references. Contextual
  placement/visibility flags are stripped. Destination imports reject unavailable
  image/collection references rather than silently altering the section.
- Library media references protect shared files from deletion. Deleting an
  entry releases only that reference; copied drafts/publications still protect
  their own media. No JSON export, cross-store sharing or automatic linked
  updates are included in this stage.
- Unit/repository/browser checks cover neutral snapshots, independent IDs and
  edits, library-only media usage, role/store/CSRF isolation, stale mutations,
  the 50-entry cap, source discard, surviving published copies and mobile dialogs.
  This stage is local/release-branch only; production is unchanged.

## Ready Media Tabs

- The ordinary media library separates own uploads from Ready Icons and Ready
  Avatars. Both tabs use the existing shared SystemMediaCatalog (ten assets per
  group), without copying protected files into stores or charging their quota.
- Native URL filters, active state and wrapping labels work without JavaScript.
  The former duplicate system gallery below uploaded files is removed. Upload
  and deletion controls stay with own files; the prepared collections are read-only.
- Browser verification covers both sets, actual image loading, unchanged store
  records/storage and 320-1440px layouts. Production is unchanged.

## Native Element Media Picker

- Native image elements open a store-scoped dialog with actual thumbnails,
  filename search, current selection, clearing and direct computer upload.
  Home/catalog/product/page layouts reuse the same picker and image registry;
  uploads are ordinary entries in the existing shared store media library.
- The private JSON endpoint uses active-owner/store/tenant access, explicit
  expected-store headers, CSRF for upload and no-store/noindex responses. Raster
  uploads reuse the existing MIME, 5 MiB and account quota rules. No SVG upload,
  arbitrary remote image URL or cross-store selection is introduced.
- Picking/clearing is a normal undoable layout change; uploading alone does not
  save/publish a theme or page. Existing media references and deletion guards
  remain in force. Newly uploaded files remain in the library after undo.
- Cancel, search, retry and Russian network/upload errors preserve the previous
  element image. Upload controls block accidental duplicate submissions while
  a request is pending. History restoration rebinds the dialog lifecycle.
- Browser checks cover actual local uploads and public files, 320-1440px
  dialogs, independent page/theme changes, draft/public isolation, undo/redo,
  list failures/retry, bad/oversized files, role/CSRF/store-context guards and
  own-store listing. Existing page/library scenarios use the picker instead of
  the former select. Production is unchanged.

## Owner Workspace Navigation

- The ordinary owner workspace has a grouped sidebar: Overview; Sales (orders,
  products); Storefront (appearance, pages, media, publication); Settings (store
  details, delivery, platform service/payment). All existing routes, role/phone
  guards, storefront target and CSRF-protected logout remain unchanged.
- The active section follows both list and nested edit URLs. The fullscreen
  visual editor remains independent, without a second sidebar. Group headings
  have full-width background bands, not link styling. Private platform service
  pages retain the same owner shell with a local document subnavigation.
- Phone confirmation entered by an authenticated active owner retains the owner
  shell and publication selection on both initial/error responses. Guest phone
  registration retains its public layout. CSRF, phone checks, SMS providers and
  verification redirects are unchanged. Public pricing and private service
  documents remain separate templates/content; no tariff/financial change is made.
- At widths below 1000px the sidebar becomes a button-operated drawer, with
  backdrop, Escape, focus containment/return and background scroll/inert locking.
  Resizing restores ordinary desktop navigation. Without JavaScript the mobile
  navigation remains visible and usable. No per-user navigation state is saved.
- Browser checks cover every destination/guard, nested product editing,
  320-1440px layouts, keyboard/backdrop/resize, small-height scrolling and logout.
  This stage is local/release-branch only; production is unchanged.

## Flat Owner Media Folders

- Owners create/rename/delete their own folders independently for images, video
  and documents. There is one level, no nested folders. Names normalize to
  lowercase Latin letters/digits/hyphens, start with a letter, end with a letter
  or digit and have at most 48 characters. Dots, spaces and path separators are
  rejected. A locked cap permits 50 folders per store/media type.
- Folders are logical classification, not filesystem paths. Moving a file only
  changes its folder ID; storage keys, public URLs, data, quota and product/theme
  references remain unchanged. Deleting a folder sends its files to No Folder,
  including soft-deleted references, and does not delete media. Used-file deletion
  protection remains unchanged. The long usage paragraph becomes a collapsed,
  counted list with a bounded scrollable expansion.
- Migration `Version20261203050000` adds the folder table and nullable file
  reference. Existing media starts unfiled. A store-scoped composite foreign key
  prevents cross-store attachment; server checks enforce media type, active-owner
  scope, CSRF, unique names and revision guards. Ready system assets are excluded.
- Native URL filters and HTML forms support All/No Folder/specific folder,
  upload to the current image folder and per-file movement without JavaScript.
  The constructor picker lists the same image folders, filters own files and
  uploads into the selected folder without saving/publishing the layout.
- Verification covers folder names, per-type uniqueness/cap, stale/foreign/type
  rejection, create/upload/move/rename/delete-to-root, unchanged URLs and usage
  guards, no-write browsing, no-JS/mobile forms and constructor folder uploads.
  The full unit suite passes 373 tests / 1164 assertions, with separate repository
  and actual-browser checks. Existing upload MIME/size/quota rules are unchanged.
  This migration and release remain local only; production is unchanged.

## Responsive Row Grids

### Custom Column Proportions

- Desktop row settings expose one numeric share per physical column, with the
  percentage alongside it. Each column keeps at least one of the 12 shares.
  Increasing a share takes available space from the nearest columns (right
  before left when equally close); decreasing it gives space to the nearest
  neighbor. The sum stays 12 and column/element identities and content stay put.
- Existing equal/2:1 presets remain quick structural choices. Nonpreset spans
  display Custom Proportions instead of incorrectly displaying One Column.
  Numeric edits update that selector and sibling fields without replacing the
  focused input, preserving ordinary keyboard Tab navigation. A single-column
  row has no redundant width controls. Existing structural reduction/transfer
  and responsive-count clamping rules are unchanged.
- These are the existing validated v1 column spans, not arbitrary CSS or a new
  document schema. No migration or renderer change is needed. Tablet/phone
  original-proportion inheritance uses the saved spans; explicit equal-track
  device grids override the visual proportions without deleting desktop values.
- Shared controls work for home/catalog/product/page layouts and section-library
  copies, with normal undo/redo and independent private draft/publication.
  Verification covers every allowed share on each column of 2-4-column rows,
  content retention, keyboard/invalid input, preset recognition, undo/redo,
  reopening, library/catalog reuse, proportional/equal responsive output,
  actual images, no-write preview, draft/public separation, no-JS output and
  320-1440px screenshots. Unit suite: 378 tests / 1189 assertions.
  This stage remains local/release-branch only; production is unchanged.

### Device Grids

- Rows retain their ordered physical columns and desktop spans. Optional tablet
  and phone settings choose how many existing columns appear per visual line,
  with independent 8/16/24/32px gaps. Device changes never move or remove content.
- Tablet inherits the original desktop proportions when its count is unset.
  Phone keeps the previous one-column default; owners can explicitly inherit
  the tablet grid, including original unequal proportions, or choose 1-4 equal
  tracks up to the number of physical columns. Gaps cascade desktop to tablet
  to phone. Resets remove only the selected device's overrides.
- Changing the shared row structure keeps the previous element-transfer rules
  and clamps saved device counts to the remaining columns. Undo restores both
  structure and responsive settings. CSS uses the same 1024/680px breakpoints as
  element controls, preserves DOM order and works without JavaScript.
- Optional row fields extend layout version 1; no migration is required. The
  shared normalizer rejects malformed settings, excessive counts and CSS input.
  Existing home/catalog/product/page layouts retain their prior appearance.
- The common row controls, public renderer and library snapshots are reused
  across surfaces. Draft saving remains private and publication explicit. The
  catalog commerce component is not part of the optional grid and stays present.
- Verification: 357 unit tests / 1143 assertions, row UI reset/undo/reduction,
  preview write isolation, draft/public separation, library snapshots, real own
  images, 320-1440px grids and proportional no-JavaScript inheritance. Changes
  remain local/release-branch work; production is unchanged.

## Responsive Element Settings

- A compact device selector in element settings opens desktop, tablet or phone
  alignment, heading/text size and before/after spacing. Selecting a device also
  selects the corresponding actual canvas width. Tablet inherits desktop, phone
  inherits tablet; each field can inherit independently. Reset removes only the
  selected device's overrides, including explicit zero-spacing values.
- Optional `responsive.tablet` and `responsive.mobile` fields extend document
  version 1 without migrating existing themes/pages/library entries. Unset
  values preserve prior rendering. Sizes and spacing use fixed validated presets,
  not arbitrary CSS or viewport-scaled fonts. Breakpoints are <=1024px for tablet
  and <=680px for phone, matching the existing narrow layout boundary.
- The shared layout renderer emits validated CSS variables. Home, catalog,
  product and informational-page sections use the same public/preview styles,
  including no-JavaScript rendering. Existing mobile large-heading size remains
  28px; other font presets keep their previous fixed values.
- Changes participate in normal undo/redo, private drafts, explicit publication
  and section library snapshots. Server normalization rejects malformed device
  objects, unsupported values and CSS injection; zero is distinct from inheriting.
- Unit and actual-browser checks cover inheritance, reset, explicit zero,
  keyboard-safe field focus, undo/redo, draft/public isolation, saved values,
  1024/680 boundaries, 320-1440px output and shared informational-page rendering.
  The device switch stays synchronized across elements without collapsing the
  narrow settings panel. The element-stage checkpoint passed 346 tests / 1127
  assertions; the current full suite passes 357 tests / 1143 assertions.
  Row wrapping/gaps are documented above; custom widths and device-specific
  visibility remain future work.
  This stage is local/release-branch only; production is unchanged.
