# Native Storefront Lead Forms

Date: 2026-12-08. Status: local implementation, not a production release.
Branch: `firstAfterRuphp/storefront-lead-forms-20261208`.

## Scope

The existing layout editor now supports a native `form` element in home/catalog/product sections and merchant-page layouts. Three modes share one receiving mechanism: inquiry, product question and callback. Settings include title, description, submit label, visibility and the slugs of separately published policy/consent pages. No arbitrary scripts or extra constructor are introduced.

The merchant navigation contains Inquiries. Authorized owners see only the selected store's inquiries, 20 per page, with status filters and new/processing/closed updates. Source URLs are stored without query strings. Product questions currently identify their source page, not a validated product foreign key. Callback requests are stored, not automatically dialed.

The preview displays forms but never submits them. Draft changes do not become public until appearance publication. Public receiving requires an active published store, a published enabled form and nonempty published policy/consent pages. Documents are separate, consent starts unchecked, and an accepted submission stores a snapshot of the document titles, bodies, paths and timestamp. The merchant must supply suitable legal content; this is not a legal-compliance certification.

## Integrity And Privacy

- Store-scoped CSRF and same-origin checks, bounded request/input sizes and honeypot validation.
- Session actor identifiers are HMAC scoped to the store. IP addresses are used only through store-scoped HMAC rate buckets, not stored as raw addresses in inquiries.
- Fixed-hour ceilings: 30 endpoint attempts per peer/store and 500 per store. Accepted inquiries: three per actor per ten minutes and 100 per store per hour. Disabled inquiries are not a separate bypass path.
- Accepted receipt uniqueness is store/actor/receipt. A lost-response retry repeats the exact payload and receives the existing acknowledgement. Changed data under an accepted receipt is rejected.
- Unknown transport failures keep the pending payload frozen and offer verification. Confirmed validation errors retain input for correction. Only confirmed success resets the form.
- Pages containing forms and their responses are private/no-store. Visitor text is escaped in the inbox. No PII is placed in analytics or external chat/notification payloads by this package.
- Status changes require the existing owner write CSRF and store authorization. A foreign owner cannot read or change an inquiry.

## Database And Release Gate

`Version20261208020000` creates `store_inquiries`; `Version20261208030000` creates expiring rate buckets in `store_inquiry_limits`. Both use existing store IDs. There is no data import, history merge, background notification job or live-store content mutation. Rolling back the inquiries migration refuses to drop nonempty history.

Before production: back up the database, verify migrations against the target baseline, deploy new runtime/assets together and verify actual HTTPS responses and owner/public flows. No production migration, deployment, commit or push was performed in this implementation task.

## Local Verification

Isolated Docker project: `shopsbox-lead-forms`, HTTP port `18103`, separate database/vendor/files volumes. QA fixtures require `SHOPSBOX_LEADS_QA=1` and dev mode; local phone/email/SMS delivery is disabled. No real messages, OTPs, payments or production rows were created.

```powershell
make backend-exec COMPOSE="docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml" BACKEND_COMMAND="php bin/phpunit tests --cache-directory /tmp/lead-all-cache"
make backend-exec COMPOSE="docker compose -p shopsbox-lead-forms -f backend/var/lead-forms.compose.yaml" BACKEND_COMMAND="php bin/console lint:twig templates --env=dev"
node backend/tests/Browser/layout-preflight-scan.cjs
node backend/tests/Browser/lead-forms.cjs
```

Browser coverage at 320/390/1440: all three form modes, receipt retry after an intentionally lost response, CSRF, changed document rejection, old accepted receipt acknowledgement, actor-limit rejection without a new row, custom-page form namespace, owner isolation/status updates, closed-store rejection, light/dark screenshots and no horizontal overflow. Editor coverage includes adding/configuring the form, non-submitting preview, draft reload, private draft visibility and publication. A separate JavaScript-disabled browser passed native HTML submission and the success page.

Latest full PHP run: 634 tests, 2193 assertions, all passed. All 103 Twig templates and the service container passed linting; modified browser scripts passed syntax checks. The layout preflight scanner covers forms with missing documents, configured documents and disabled forms; the editor also warns for missing widget legal-page slugs. Both new migration files passed PHP syntax checks; a fresh isolated database applied the complete 57-migration chain.

Follow-up UI correction: cookie buttons now own their hover/focus colors instead of inheriting the global blue hover. Their 14px labels and narrower padding fit two columns at 320px. Form submit buttons have theme-colored hover/press states and keyboard focus; movement is disabled for reduced-motion preferences. `store-cookie-hover.cjs` checks all 14 preset palettes at 320/390/1440, including button fit and text contrast.

## Remaining Work

Behavioral popup triggers, merchant chat/reply history, Telegram/MAX bots, delivery notifications, coupons, timers, quizzes and 35 x 5 photographic kits remain outside this package. No new pricing or entitlements were introduced. A page chooser for legal documents and a retention/deletion workflow should precede broader CRM expansion. Existing inquiries are not silently deleted.

## Follow-up: Manual Popups And Store Contact Widget

Local only, same branch and receiving mechanism, no additional migration or external SDK.

- Native form settings support `display=inline|popup` and a separate plain-text `trigger_label`. Popup opening is explicit, never based on a timer or visit count.
- Appearance > Layout > Contact Widget configures one store-wide widget in `storefront_tools.feedback`. It is opt-in. It supports the existing three form modes, title/description/button, legal-page slugs, left/right placement and optional public store phone/email. Private owner profile fields are not used.
- The server resolves `widget:contact` only against that store's current published enabled widget definition. Disabling it rejects new submissions from old open pages. Cached appearance submissions lacking the new feedback subobject preserve the existing configuration; explicit disable is honored.
- One form is progressively enhanced from native `details` to native `dialog`; no duplicate hidden form, additional iframe or third-party library. JavaScript-disabled clients keep a normal disclosure form. Dialogs close by button, Escape or backdrop and restore focus. Closing does not discard entered data or the pending receipt after an uncertain response.
- The launcher is placed above the current cookie banner, honors safe-area, and hides while the header cart is expanded or the remaining viewport is too short. Native dialog top-layer behavior keeps it above normal floating elements. Keyboard focus, centered close icon, narrow screens and theme colors are covered by browser QA.
- The editor previews the dialog/widget without submitting an inquiry. Private drafts do not alter public widgets until appearance publication. Widget links use only configured public store contacts; there is no bot connection, live chat, automatic dialer or promise of a response time.

Additional checks: `ContactWidgetSettingsTest`, cached-payload preservation in the appearance use case, and `node backend/tests/Browser/lead-popups.cjs`. All browser requests are confined to the isolated local backend; no real messages, integrations or production changes are made. Clear only the isolated dev cache after Twig changes when running with `APP_DEBUG=0`; production deployment still requires its normal cache refresh.

Browser gates passed at 320/390/1440: light/dark dialogs, centered close icon, Escape/backdrop and focus restoration, cookie/cart collision handling, uncertain-response retry, disabled-widget rejection, global-page presence and private editor draft/publication. A separate public-subdomain run passed inquiry submission with host-specific routes/documents and no platform SDK; a JavaScript-disabled run passed the disclosure fallback. The selected local preview store was explicitly updated without deleting its existing inquiries.
