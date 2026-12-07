# Standard Owner Support User

## Scope

This followup starts at production runtime `e1aecee647a225eadd40e8a5cee2a5068cc51e7e`. Exactly three runtime files change: the existing Twig extension adds persisted `users.id`, the existing embed prepares standard `_user` after SDK load/capability verification, and its Twig include receives a cache version. No new classes, vendor/autoload changes, migrations, credential changes or storefront embeds.

Before SDK load `_user` remains anonymous. Only `supportContextUser === true`, existing `setSupportContext` and existing `update` permit the persisted active-owner UUID/name/email/verified-phone profile to be applied. `supportUser` is not created. The opaque actor/tenant/store context and scoped support history remain. Unsupported cached SDKs receive no profile and cannot send the automatic publication question. The publication ACK/close/claim/intro order and once guards are preserved.

The provider separately published common SDK `d51140479ee77fcb401f66e7de63ddb88e39b995ea5e8ffb76202b315fbe4163`, enabled its existing UUID setting for project14, and fixed existing UUID mapping concurrency. These provider operations are not performed by the ShopsBox release. UUID/profile metadata is not SSO or authentication proof. No legacy conversations are imported, relinked or backfilled.

## Verification

Local full PHPUnit: 596 tests/2104 assertions. VM cases cover ready-before-load, load-before-ready, synchronous ready during update, missing load/API/capability, damaged UUID/context, failure, one update and one publication send. Existing overview/ACK/manual-order unit cases pass.

Actual local SSR with an HTTPS-downloaded and SHA-verified SDK passed Chrome 320/390/1440 and Firefox390: standard UUID and contacts, UUID-bearing refreshed catalog query, A -> B -> A, two real stores for one owner, separate support visitors/history, no repeated known-contact prompts, XSS protection, public/guest exclusion and unsupported-SDK fail-closed. All provider HTTP/WS requests are intercepted; no real messages or UUID mappings are written by QA.

The actual local first-publication flow passed Chrome390 and Firefox390 at height700: server ACK, one quick question, support ACK/close, one claim, invitation and the existing six-step guide. Invalid/duplicate submits, repeated ready events and reload did not repeat the question. All provider writes were intercepted.

## Production Receipt

Published runtime: `b7a954f1e6132d0d662c9ddad3949c27784caca3`. Source/database backup was downloaded and SHA-256 verified before apply: `5ef5d067f95d6fda83bfe194b9dd33e89f08652d26c5b6ae42ec01175b62ec1c`.

Guarded apply passed exact 693-file baseline and candidate manifests, 54 unchanged migrations, unchanged complete vendor/protected-configuration hashes and unchanged business/merchant-page/launch-state snapshots. Read-only verification checked 14 actual owner/public/preview responses, real persisted UUID and verified contacts, private/no-store/Vary and public/preview exclusion. Both workers resumed and maintenance was off.

Actual production SSR plus byte-verified HTTPS host bootstrap and SHA-verified HTTPS SDK passed Chrome320/390/1440 and Firefox390: A -> B -> A across three real owner contexts, public/logout exclusion and own-history restoration, standard UUID and catalog refresh, no duplicate `supportUser`, known contacts not requested again and unsupported cached SDK fail-closed. The two-store/same-owner case is separately covered by real local SSR and SQL-backed tests, not claimed as a production account mutation. All provider HTTP/WS requests were intercepted; no production message, contact, UUID mapping or intro progress was created by QA.

Independent final HTTPS checks returned 200 for the platform root, tea storefront, tea `/cookies` and demo storefront. The prior cookie/cart/UI runtime is preserved. Test-only followups make the isolated two-store fixture ordering deterministic when database timestamps tie and allow legitimately missing production contact fields without weakening known-field checks.
