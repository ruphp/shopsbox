# Tea Account Reset

The owner explicitly confirmed deleting both the `tea.shopsbox.ru` / `ivan-tea` shop and its account to repeat registration and onboarding from zero.

The guarded scope check found one store, one tenant and one owner with only the store-owner role for that store. Private expected UUIDs stay outside Git. Existing registrations, platform roles and other shops were not in scope.

Before deletion, both commerce workers were drained and the maintenance guard enabled. A full PostgreSQL dump, the scoped uploaded-media folder, the target native session, exact database-row snapshots and restore metadata were archived. The archive was downloaded and SHA256-verified before any delete rehearsal or commit.

Backup SHA256: `18bd9622fda871b5ca7ccf6e350cda5ac8adfa632a31eeb13029a679204a42d8`.

A rollback rehearsal verified the exact row delta across every public application table. The committed operation removed the account/store/tenant and their project data, including six products, ten variants, one order, seven media references and the store launch state. The uploaded-media folder and one matching native session were quarantined privately. Every unrelated row was compared byte-for-byte in canonical JSON and remained unchanged. No global session flush, queue purge or external SiteWidget history reset was performed.

Post-reset checks confirmed:

- The old store, tenant and account no longer exist.
- The old email, verified phone and public address are free for registration.
- Real HTTPS requests using the old session cookie receive the phone-registration form, not the old owner cabinet.
- `tea` and `ivan-tea` availability checks return available.
- The old public tea host returns 404; `/register` returns 200.
- Both workers are active, maintenance is off, and runtime remains `7c1e2bde86ea600b148be906beaeb338326d6bc1`.
- No real SMS, email, support message or replacement production account was created during verification.

The starter-content release was already live before this requested reset. A separate optional demo-topic selector/checkbox in Appearance was discussed but is not part of this reset or a shipped UI claim.

Operator sources: `ops/releases/delete-tea-account-20261208.php` and `.sh`. The private scope, backup and receipt reside under the production `var/private/delete-tea-account-20261208` directory. Do not restore the full shared database over live data; any recovery must be scoped and rechecked for newly registered identities and addresses.
