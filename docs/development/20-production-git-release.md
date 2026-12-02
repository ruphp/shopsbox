# Git release, 2026-12-02

## Source and scope

Branch: `firstAfterRuphp/production-20261202`. No merge into master.
Baseline: actual production source at the start of this release, with the private
service provider profile replaced by a runtime JSON parameter.

Release changes: order statuses/history, checkout idempotency, immutable price
and delivery snapshots, private receipts, manual delivery settings and verified
merchant-owned ApiShip checkout rates. Includes focused test coverage.

Already present in the baseline: standalone ApiShip settings, editable merchant
pages, favicon v4 and explicit banner-based Open Graph/Twitter images.

No platform homepage, pricing, SEO copy, shared owner stylesheet or CRM changes
are deployed by this release. SEO work must be merged on top of this branch,
not copied over the application directory. Shared services and owner navigation
require a real merge preserving both changes.

## Private runtime data

`backend/var/private/service-information.json` contains the existing provider
profile for closed service pages. The deployment extracts it from the previous
server configuration before installing the new configuration. Never commit this
file, `.env`, encryption keys, backups, uploads or database snapshots.

## Deployment

`ops/releases/deploy-commerce.sh` accepts an absolute stage path, exact feature
commit and baseline commit. It verifies the pre-deployment source checksum,
imports a Git bundle into `/srv/repos/shopsbox.git`, derives the runtime file
list from the Git diff and rejects unrelated paths. Runtime files come only
from `git archive` of that commit.

The release creates a database/source/key backup, executes five explicit additive
migrations, checks the container, mapping, Twig and authenticated access, and
tests checkout replay and order transitions inside a rolled-back transaction.
Protected homepage/assets/System hashes must remain unchanged. A failed check
restores previous code; additive migrations remain. Restoring the database is
never automatic, to avoid losing orders created during deployment.

After success, `backend/var/deployed-release.json` and the server Git `production`
ref record the exact commit. Expired checkout offers are purged every five
minutes through a locked cron job. Orders are not affected by that purge.

## Verification

- 253 PHPUnit tests, 787 assertions on the production-derived release tree.
- Container DI and Doctrine mapping validation.
- Browser checkout: server totals, concurrent/repeated submissions, stale cart,
  frozen variant prices and delivery, private receipts, CSRF and store isolation.
- Browser merchant pages: private drafts, explicit publication, revisions,
  escaping, tenant isolation, alias hosts, canonical URLs and responsive views.
- ApiShip browser suite uses a guarded fake provider and synthetic local stores.
  A real merchant live token and real shipment creation are not tested here.

## Not included

No acquiring, real charges, receipts pipeline, shipment creation, labels,
tracking or carrier cancellations. Live checkout rates require the merchant's
own verified ApiShip account and valid package settings. Sandbox credentials
are not exposed to buyer checkout. Legal page content is written and published
by each merchant, not represented as automatically provider-approved.
