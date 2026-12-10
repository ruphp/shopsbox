# Account-First Launch - 2026-12-10

## Scope

Stage1 is private owner account data, not public store content. Fresh phone registration asks owner name/email/password/agreements only; a private temporary store slug is generated server-side. Existing test-store reset requests explicit fresh name/email review while keeping authenticated user UUID, verified phone and password. Account saves validate name/email, enforce uniqueness, CSRF and owner/tenant scope, atomically update the account and per-store account_saved marker, then continue the same session using the saved email. No personal-data fields are stored in public theme JSON.

Stage2 remains kit/style/demo selection. Stage3 asks store name, public subdomain, optional description, explicit public-contact copying and publication confirmation. Publication owner identity is read from the persisted account, never the submitted legacy fields. Refreshed row-lock publication rejects concurrent stale republishing. Historical launch completion is not reopened and legacy details_saved remains compatible.

Addresses and seller details remain in post-launch settings. Duplicate delivery/payment text inputs are replaced by links to the existing system pages; persisted legacy text is retained. Demo/user page bodies are not overwritten or auto-certified. Published v3 stores see a dismissible store-scoped editor reminder linking to /owner/store/pages. Tour25/history unchanged; only compatible copy111/113 in existing tour26 is coordinated separately.

## QA

- Phone verification/local dev code -> account-only registration -> saved account stage -> kit: PASS, no SMS provider.
- Actual local account form: duplicate-email rejection rolls back, preserves submitted form; another owner unchanged; changed email continues session and authenticates with the unchanged password, old email rejected: PASS.
- Native full launch: CSRF, simultaneous guide claims, no address/store fields on stage1, no owner fields on stage3, blank public subdomain, profile/store separation, demo publication/notification/indexing/demo reversibility: PASS.
- Actual SDK41de90/CSSb3d and verified fixture26 with candidate text111/113: all root/forms0/3..3/3, close/reload/manual, once-only, no25 collision, Chrome1440/390/320 and Firefox390 at height700: PASS.
- Editor legal reminder/settings page links, absence of duplicate inputs, notice bounds1440/390/320 and persistent dismissal: PASS.
- Full current worktree PHPUnit747tests/4369assertions; Twig123 and container lint PASS. Read-only PHPUnit result-cache warning only. Unfinished SEO files/tests remain excluded from deployment.

## Release

Runtime candidate23files from baseline1546c4b6db11c29338376c8b9347458c29cb4376. One new Twig file, runtime921files, no new classes/dependencies/migrations/workers.

Explicit test-store reset has a separate full database backup, downloaded SHA2569f0e2ec7e8eaf3dc2f7dc992ef4906d6b502d110297062f8a956499c7ef5ce62. Restored to an isolated scratch database and scoped reset rehearsed successfully before production changes. Guards reject non-demo products or commerce data. Other stores/users/tenants/roles have before/after fingerprints; physical files and all SiteWidget history are preserved. Reset version is opt-in --account-first with a separate stage/backup, not reuse of the previous reset.

Host deployment, provider copy CAS and actual test-store reset receipts pending.
