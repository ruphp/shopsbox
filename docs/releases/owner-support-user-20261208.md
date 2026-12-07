# Standard Owner Support User

## Scope

This followup starts at production runtime `e1aecee647a225eadd40e8a5cee2a5068cc51e7e`. Exactly three runtime files change: the existing Twig extension adds persisted `users.id`, the existing embed prepares standard `_user` after SDK load/capability verification, and its Twig include receives a cache version. No new classes, vendor/autoload changes, migrations, credential changes or storefront embeds.

Before SDK load `_user` remains anonymous. Only `supportContextUser === true`, existing `setSupportContext` and existing `update` permit the persisted active-owner UUID/name/email/verified-phone profile to be applied. `supportUser` is not created. The opaque actor/tenant/store context and scoped support history remain. Unsupported cached SDKs receive no profile and cannot send the automatic publication question. The publication ACK/close/claim/intro order and once guards are preserved.

The provider separately published common SDK `d51140479ee77fcb401f66e7de63ddb88e39b995ea5e8ffb76202b315fbe4163`, enabled its existing UUID setting for project14, and fixed existing UUID mapping concurrency. These provider operations are not performed by the ShopsBox release. UUID/profile metadata is not SSO or authentication proof. No legacy conversations are imported, relinked or backfilled.

## Verification

Local full PHPUnit: 596 tests/2104 assertions. VM cases cover ready-before-load, load-before-ready, synchronous ready during update, missing load/API/capability, damaged UUID/context, failure, one update and one publication send. Existing overview/ACK/manual-order unit cases pass.

Actual local SSR with an HTTPS-downloaded and SHA-verified SDK passed Chrome 320/390/1440 and Firefox390: standard UUID and contacts, UUID-bearing refreshed catalog query, A -> B -> A, two real stores for one owner, separate support visitors/history, no repeated known-contact prompts, XSS protection, public/guest exclusion and unsupported-SDK fail-closed. All provider HTTP/WS requests are intercepted; no real messages or UUID mappings are written by QA.

Production source/database backup, actual read-only SSR verification and final live results are recorded after guarded publication.
