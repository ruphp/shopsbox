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

Host deployed07c51fb2f3b0a93af6bf99429e055c4176348939. Before/after runtime920/921 manifest checks, PHP syntax/Twig119/prod cache clear/register200 PASS. Downloaded scoped source backup SHA25662f631516645184ff763af8c7478586bd2dee0437d2064161c4cc73a944a4407; server private /root/shopsbox-account-first-07c51fb2f3b0/backup.tar.gz; local backend/var/shopsbox-account-first-release/receipt.txt.

Actual HTTPS asset bytes match committed code: store-appearance70240d9ca182c7bb0e4797391315574561e527509b8566fa7639acf327606e0d; store-launcheb343a965b8b05cf08a976ee06e8c2de70d9f43caca01d0a4073ceb74473c44f. Register/login HTTPS200 PASS. No authenticated production workflow POST was used for QA.

Explicit reset applied after source publication and successful rehearsal. Private database backup /root/shopsbox-restart-tea-account-20261210-a8e99540/before.dump, verified external copy backend/var/restart-tea-account-20261210/before.dump. Receipt in the same local directory. Final read-only state: draft, launch_setup={version:3,account_review_required:true}, zero products/orders/buyers/stock documents, phone still verified. Account identity/password/roles/tenant/plan and other accounts preserved; private account still exists for login but old name/email are not prefilled into the explicit review form. SiteWidget history was not reset.

Provider text-only CAS111/113 completed after actual host readiness. Text111: «Укажите данные владельца аккаунта и сохраните их»;113: «Укажите название магазина, проверьте адрес и нажмите «Опубликовать»», exactly the candidate copy without final periods.112/IDs/ordinals/selectors/completion/flags/identity/history/other catalog unchanged; no appended step25.

Provider downloaded pre-apply backup SHA25628d0be1a25483d84835fa90066b03f47f1820c13f9d4fdc3b7535132421b352d; private runtime/onboarding-step-copy-shopsbox-account-first-20261210-before.json; external outputs/shopsbox-launch-v3-account-copy-before-20261210.json. Receipt outputs/shopsbox-launch-v3-account-copy-receipt-20261210.json reports LIVE/onlyTextChanged/historyUnchanged/otherCatalogUnchanged. Separate actual read-only checks PASS for111/112/113 and flags5active/6inactive/25active/26active. No provider positive visitor request/claim was used, preserving the owner's next automatic start. Existing raw viewed counts are not reset: interactive26 uses the three pending native SSR markers for the new UI pass.

Multiple physical locations and a complete automatic legal-document generator are not part of this package. The current single public address remains in post-launch settings; demo/user-authored page bodies are preserved for review.
