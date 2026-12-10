# Guided Launch, Demo Controls And Media Fixes

Status: verified candidate; production receipt will be appended after deployment.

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

- PHPUnit: 740 tests, 4288 assertions. Includes pending branch SEO tests; SEO runtime/migration is excluded from this release.
- Twig: 122 branch templates valid; container injection lint passed.
- `guided-registration.cjs`: local dev-flash phone verification, one initial form, persisted data, theme as next stage; no external SMS.
- `guided-launch.cjs`: three steps, sidebar/server guards, no editor jump, explicit publication/demo/new tab, moderator notification, tour metadata, demo visibility/retry/CSRF, indexing request/reject/approve. 1440/390/320 px.
- `guided-tour.cjs`: actual provider SDK fixture25, Chrome1440/390/320 and Firefox390 at height700. Invitation, three steps, viewport bounds and no target overlap. External business writes intercepted, not sent.
- `demo-restoration-check.php`: opted-out store can explicitly add examples, edited and own products survive, hidden preview exclusion, archive/add retry safety, zero shared-media quota, unchanged appearance.
- `chrome-background-modes.cjs`: dark style/custom/transparent, independent inherited text, save/reload and published page.
- `visual-media-workflow.cjs`: unified tree, current banners, lock geometry, own uploads, auth/CSRF and responsive full/picker views.
- `owner-overview-intro.unit.cjs`: one-time claim, capability gates, support deferral and safe tour/URL selection.

## Release Isolation

55 explicit runtime files, 7 new paths, 920 resulting runtime files. No schema migration, dependency or worker change. Pending Product/Offer, SEO forms and sitemap remain unstaged. Partial staging preserves pending SEO lines in the shared product repository and templates.

Account restart is a separate explicitly confirmed operation for ruphp@mail.ru / store 01a25b38-98fe-773a-b798-07eb9331570b. Full database backup downloaded and SHA256-verified: `791bb80a032c073ab58c8ea8054b40b6b8385cb0b956f266b0307204793dcfb9`. Restore/restart rehearsal passed on a separate temporary database, which was removed. Reset preserves user/password/verified phone, tenant/roles, plan and physical uploaded files; clears target storefront content and launch state only. It refuses orders, buyers or inventory documents and verifies other accounts unchanged. Production reset not yet applied at candidate time.
