# Guided Launch, Demo Controls And Media Fixes

Status: LIVE. Main runtime `3b87ea5e48e360c4179dd8aa8323f55ae12a3086`; metadata-only follow-up `6b23b1e4f8d58a4151992aa5857c481802cc4152`. Exact 920 runtime files, 118 production Twig templates, production cache clear and public registration/login/demo smoke passed.

## Scope

- New stores use launch version 3: one account/store data form after verified phone, theme/style and independent demo options, explicit publication. Theme selection returns to first steps; no editor jump. Historical v2/completed stores retain state.
- Sidebar remains disabled until completion, except first steps/help/logout. Server stage guard prevents opening unrelated owner sections directly. Existing published stores are not re-locked.
- Initial explicit publication opens the configured subdomain in a new tab; demo products require the publication checkbox. Moderator receives the normal notification and sees a new store in the queue. Owner saves cannot bypass an existing moderation block.
- New storefronts remain noindex until a separate indexing request is approved. Indexing rejection leaves the site available by link. This is not a content moderation system or a promise of search appearance. Google documents the need to leave crawling available for noindex to be read: https://developers.google.com/search/docs/crawling-indexing/block-indexing
- Demo controls hide all/one, show again, archive hidden examples with confirmation, and explicitly re-add thematic examples. Existing own/edited products are preserved; retries do not duplicate products. Archived examples can be replaced only on explicit add.
- Separate optional Sitewidget tour 25 replaces the old four-step tour for new launches. Server claim/first-publication eligibility, exact menu anchors and beforeStep/mobile reveal remain. No transfer or deletion of previous tour history.
- Header/footer background modes style/custom/transparent do not change inherited text color. Transparent header does not make dropdowns transparent.
- Full media library and image picker share the same system folder catalog and current thematic banners. Shared demo aliases/empty demo-only folders are excluded from personal uploads. System locks are not affected by folder thumbnail padding. Old abstract files are retained for existing references, not offered as new selections.

## Verification

- Final PHPUnit: 741 tests, 4297 assertions. Includes pending branch SEO tests; SEO runtime/migration is excluded from this release.
- Twig: 122 branch templates valid; container injection lint passed.
- `guided-registration.cjs`: local dev-flash phone verification, one initial form, persisted data, theme as next stage; no external SMS.
- `guided-launch.cjs`: three steps, sidebar/server guards, no editor jump, explicit publication/demo/new tab, moderator notification, tour metadata, demo visibility/retry/CSRF, indexing request/reject/approve. 1440/390/320 px.
- `guided-tour.cjs`: actual provider SDK fixture25, Chrome1440/390/320 and Firefox390 at height700. Invitation, three steps, viewport bounds and no target overlap. External business writes intercepted, not sent.
- `demo-restoration-check.php`: opted-out store can explicitly add examples, edited and own products survive, hidden preview exclusion, archive/add retry safety, zero shared-media quota, unchanged appearance.
- `chrome-background-modes.cjs`: dark style/custom/transparent, independent inherited text, save/reload and published page.
- `visual-media-workflow.cjs`: unified tree, current banners, lock geometry, own uploads, auth/CSRF and responsive full/picker views.
- `owner-overview-intro.unit.cjs`: one-time claim, capability gates, support deferral and safe tour/URL selection.

## Release Isolation

55 explicit runtime files, 7 new paths, 920 resulting runtime files. No schema migration, dependency package or worker change. Three new application classes require two generated authoritative Composer maps. Offline generation verified exactly those additions, all old mappings and every dependency code file unchanged. Pending Product/Offer, SEO forms and sitemap remain unstaged. Partial staging preserves pending SEO lines in the shared product repository and templates.

Account restart was separately confirmed and applied for ruphp@mail.ru / store 01a25b38-98fe-773a-b798-07eb9331570b. Full database backup downloaded and SHA256-verified: `791bb80a032c073ab58c8ea8054b40b6b8385cb0b956f266b0307204793dcfb9`. Restore/restart rehearsal passed on a separate temporary database, which was removed. Reset preserved user/password/verified phone, tenant/roles, plan and physical uploaded files; cleared target storefront content and launch state only. The guard refused orders, buyers or inventory documents and verified other accounts unchanged. Post-apply read-only check: publication draft, launch version3, 0 products/orders/buyers/stock documents, verified phone retained. No Sitewidget history reset.

## Production Receipts

- First source attempt `1000bfd` rolled back fully when production's authoritative autoloader rejected new classes. Baseline913 files and working cache restored; no business data changed. The corrected preparation builds and verifies the two Composer maps offline before apply.
- Main source/autoload backup downloaded SHA256 `b0af1d00aa8324425e44d8cf0980cb37b4f5d399bfb62744d3420930edc23cd1`. Receipt `backend/var/shopsbox-guided-launch-release/receipt.txt` verifies main commit, source hashes and cache.
- Follow-up backup SHA256 `2c9a5a40a859c6fb372db3908a2f979490b4e42b83cd772d8696b5a0a8d71aaf`. Three child templates now inherit the shared robots decision instead of outputting contradictory index meta tags. Targeted template test: 1 test/9 assertions.
- Production HTTP verification: all 8 changed public asset bodies equal Git bytes, register/login/demo home/catalog200, demo noindex header AND meta, correct catalog menu label. No owner production login was forged and no synthetic production account was created; owner workflow was exercised in isolated local QA, exact runtime verified on prod.
- Sitewidget paired cutover: 25 active, 6 inactive, 5 unchanged; exactly two active flags changed, whole-history hash unchanged. Provider backup SHA256 `2b701db38766ca1cc023df30ff077f5e49b19fc88563dece9a2800873b59059c`; provider actual read-only API checks passed. SDK files unchanged.
- Remaining: content automoderation/AI and separate unfinished SEO Product/Offer/category fields/sitemap work. Indexing permission is not content approval and cannot guarantee search results.
