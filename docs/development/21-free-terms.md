# Free and payment documents, 2026-12-02

Based on production `b7442401785db577ec00ee561b3432e5f98f1fc6`.
The homepage and its design are not part of this change.

## Current wording

- Free has no time limit within its features and quotas; no mandatory upgrade.
- Registration does not authorize payments or create a paid subscription.
- Paid features, final price, limits, period and activation must be disclosed
  before payment. Business starts at 990 RUB/month, not a universal fixed quote.
- Platform online payments, auto-charges and automatic custom-domain onboarding
  are not active. No new payment operations are enabled by this release.
- Refund requests are not restricted to outages and duplicate charges. The
  applicable law, specific order and actual performance determine the result;
  deductions require calculation and justification. No arbitrary percentage,
  universal refund period or blanket denial is introduced.
- The policy covers ShopsBox services, not purchases from independent sellers.
- Revised terms do not retrospectively alter previously agreed payments.

Public `/payments`, `/terms`, tariff details and activation pages are aligned
with closed `/service` and `/service/terms`. Privacy and cookie documents were
checked for outdated tariff references, not rewritten as a comprehensive audit.
Closed service/profile pages remain protected; private provider data stays in
runtime JSON outside Git. Seller-authored store documents are not overwritten.

## Implementation

New registrations retain the existing default `free` plan without starting a
10-day trial. Historical trial methods remain for history and compatibility.
The owner explicitly approved converting existing trials to indefinite Free.
Migration `Version20261202230000` changes only `plan=trial`, clears its expiry
and preserves the historical trial start. It does not alter paid plans, customer
content, orders or merchant documents. Existing production stores are the demo
and the owner's test store `beta-check`, not customer accounts. Automatic down
migration is intentionally prohibited: restoring expired trials needs an
explicit recovery decision and the pre-release backup.

## Legal review

The shared legal department supplied the replacement text on 2026-12-02.
Remaining before paid launch: exact quotas/features, paid period/activation,
refund calculation, consequences of downgrade and contractual SaaS model.
This release is not an approved acquiring offer or provider authorization.

Primary source consulted for mandatory consumer rights where applicable:
https://zpp.rospotrebnadzor.ru/npa/federal/192115
Business use does not automatically make a merchant a consumer.

## Checks

- 257 PHPUnit tests / 827 assertions, including Free registration and policy copy.
- Active and expired trial conversion checked in a rolled-back synthetic DB
  transaction. Paid row and unrelated store fields remain identical.
- Public and authenticated private pages checked in the browser; no obsolete
  10-day promises or blanket no-refund clauses remain in current documents.
- 320/390/1440px screenshots and horizontal overflow checks.
- Production release uses an exact Git parent, locked deployment, source/DB
  backup, isolated migration, protected hashes and post-deployment role checks.
