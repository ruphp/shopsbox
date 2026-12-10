# Two-Stage Launch Without Startup Tour

## Scope

Supersedes account-first launch: registration keeps account data; v3 launch has only theme/style/demo choice, then store name/subdomain/publication. No repeated account form, identity mutation or data reset. Existing selected theme/style/demo configuration and historical completed-store state are preserved. Legacy v2 four-stage behavior remains separate.

Persisted first-stage products choice determines demo visibility on explicit first publication. Removed the duplicate publication demo checkbox; cached/forged publication checkbox input cannot override the stored choice. Public contact copying remains an explicit separate choice. Verified owner identity still comes from persisted account data during publication, not POST values.

Removed startup tour button, launch claim endpoint, bootstrap call, launch SSR tour markers and dead host claim methods. Standard SiteWidget/support profile and post-publication overview25 remain. Provider26 disabled with scoped backup/history unchanged. Draft27 was created during the design discussion but never activated; it remains inactive and is not called by host.

## Verification

- Full local registration -> two-stage launch without repeated account data: PASS.
- Native launch/demo hide/show/restore/indexing request/reject/approve regression: PASS.
- Independent full paths Chrome1440/390/320 and Firefox390,height700: PASS. Includes no-demo/empty content and demo-enabled choices, immutable owner profile, selection preserved over reload, no startup tour/claim, optional public contacts and explicit publication/notification.
- Unit VM: old cached launch metadata cannot trigger a startup guide or claim; existing overview bootstrap suite PASS.
- Current worktree PHPUnit747tests/4342assertions, Twig123 and container lint PASS. Pending SEO files remain excluded from deployment. No production business POST or test account reset required.

## Deployment

Published015c45e2bb5f74d4a67ad4cbddb007002faa4a3c from baseline07c51fb2f3b0a93af6bf99429e055c4176348939. Runtime921files unchanged in count,19scopedpaths. No schema/dependency/worker/new-class changes. Downloaded scoped source backup SHA25681d7747d78e536dd017ad7f9dffb15bd278822949c033da5645129f0df504085; private /root/shopsbox-two-step-015c45e2bb5f/backup.tar.gz; local backend/var/shopsbox-two-step-release/receipt.txt. Before/after manifest921, PHP syntax/Twig119/prod cache clear/register200 PASS.

HTTPS actual embed matches committed bytes, SHA25687a4547dc77304e138304164302e419a7c963938f1c8cd2e4b20122427596d0a; startup claim code absent. Register/login HTTPS200 PASS. Read-only target-store check after publication: draft, chosen cosmetics/petal, persisted demos=true,10products; no reset or owner input changes. Authenticated production workflow was not exercised; actual native forms were tested on the isolated backend using the exact candidate source.

Provider retirement backup SHA256abf5191782a81b502f9b53e141e3892386053e41824a20460ccbc639caffaa16. Private runtime/onboarding-activation-shopsbox-launch-v3-20261210-disable-before.json; external outputs/shopsbox-launch-v3-disable-before-20261210.json; receipt outputs/shopsbox-launch-v3-disable-receipt-20261210.json. Only26.is_active changed. Read-only check5active/6inactive/25active/26inactive/27inactive, tooltip6/26/27 empty. All provider history and identity preserved.
