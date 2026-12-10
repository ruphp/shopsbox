# Initial Launch Guide - 2026-12-10

## Scope

Separate optional SiteWidget tour26 accompanies the native v3 launch: persisted details, chosen theme/style and explicit first publication. It does not replace server navigation guards, invent completion from clicks or require completion of a tour.

Exactly three hidden stage markers on root/forms carry persisted pending/done and the same opaque store context. Root CTA targets and compact form controls use beforeStep preparation, including mobile drawer handling and the style chooser. No profile identity/bootstrap changes.

First automatic opening uses a CSRF-protected atomic store-scoped claim in existing launch_setup metadata. Closing plus reload does not reopen it; the manual button remains available. Settings/theme saves preserve the claim. The informational overview25 is deferred to the next root visit after publication, not layered over the finishing launch guide. No provider history reset or counter transfer; tours5/6/25 stay unchanged.

## Verification

- Actual ordinary SDK JS SHA256: 41de90e5b43234ce3edcbabd23219b691406a679082b01e3b390bef9f64f4412.
- CSS SHA256: b3d308a87aefbd751c6418207acb58c7f4fbd094af2391476b7d5dd9767c71a7.
- Provider API fixture26 SHA256: df31546d40f763decefea863f737f025035429b6150f529aca6bb61371be9f23, 1642bytes, actual schema response from a rolled-back transaction. Test routes return its data array only.
- Browser QA uses isolated local business forms through an intercepted HTTPS origin. All provider responses/writes and websockets are intercepted, never production workflow POSTs.
- launch-tour.cjs covers 0/3 through 3/3, form navigation, reload/session continuation, close/manual repeat, once claim, target geometry, form value privacy and no overview collision.
- guided-launch.cjs covers invalid CSRF, simultaneous once claims, preservation across settings/style saves and native publication/demo/indexing regressions.
- Unit checks cover old SDK/no claim, bad URL/context/response, manual repeat, form beforeStep, atomic scope, opaque SSR state and unchanged legacy contracts.
- PASS actual SDK geometry and full native flow: Chrome1440/390/320 and Firefox390, all at height700. Screenshots in backend/var/launch-tour. PASS guided-launch.cjs, both bootstrap unit suites, full current-worktree PHPUnit743tests/4336assertions, Twig122 and container lint. PHPUnit only warns that its result cache is read-only. Pending SEO templates/tests are present locally but excluded from the runtime release.

## Release

Host deployed1546c4b6db11c29338376c8b9347458c29cb4376 from runtime baseline6b23b1e4f8d58a4151992aa5857c481802cc4152. Runtime stays920files; no migration, dependency or worker change. Exact runtime manifest checked before/after, PHP syntax/Twig118/prod cache clear/register200 PASS. Downloaded scoped backup SHA256: 09d0792fb3fe750a44270fc39ecb72bd9dad0d3a004b7402f890162ae0afe50e. Local receipt: backend/var/shopsbox-launch-tour-release/receipt.txt; server private backup: /root/shopsbox-launch-tour-1546c4b6db11/backup.tar.gz.

Actual HTTPS assets match committed bytes: embed a37fed5ee349402e08a1c716e274c0e939117c815765f6772d9ee28ea6ecf9e8; navigation22d5ef34549f1604b0f228cd4f4102d19d06b74c84dde29c6ad0197285975ea3. Register/login HTTPS200 PASS. No authenticated production workflow or provider progress POST made for QA. Read-only inspection found the test store still draft/version3, verified phone, no guide offer claim and no products/orders/buyers/stock documents.

SiteWidget activated only26.is_active=true after actual host readiness. Tour26 is interactive/auto_start=false/invitation=false/requires_before_step=true/is_blur=false, three steps. Other catalog rows, steps and history unchanged;5active/6inactive/25active. No positive provider request with a fresh visitor was made during production checks, avoiding a consumed owner launch before their test.

Provider pre-activation backup SHA256: 99a4d2f0970363390ecd69ca55642bee9bfcca2cdd6036d2dc52777af8c14e2c. Private server runtime/onboarding-activation-shopsbox-launch-v3-20261210-before.json; external provider outputs/shopsbox-launch-v3-activation-before-20261210.json. Receipt outputs/shopsbox-launch-v3-activation-receipt-20261210.json reports LIVE/onlyOneFlagChanged/otherToursUnchanged/historyUnchanged. Separate actual read-only checks PASS: active flags/three steps, old6 tooltip empty and old SDK cannot receive26. SDK/profile/bootstrap and account data were not modified by provider activation.

Unfinished SEO changes in the worktree are excluded. Existing account reset is not repeated; old SiteWidget history is preserved.
