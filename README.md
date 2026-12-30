# zenX Reviews v1.0.5

**Compatibility:** Zen Cart 2.0.0–2.2.3 (v1.0.2, 2026-12-23). Zen Cart 2.0.0-2.2.3 compatibility: installer configuration group/key helpers wrapped for 2.0.0 (helpers arrived in 2.0.1) and the 2.0.1 group signature; admin page now closes body/html on every version.

Product reviews that collect, show, moderate, and ask.

- **Collect:** star rating, headline, recommend yes/no, camera or upload
  photos (re-encoded, moderated), guest reviews with honeypot/time/spam
  controls, verified-purchase badge auto-matched from orders, one review
  per customer/product with an edit window, first-name + last-initial
  privacy.
- **Show:** product-page panel with average, 5→1 distribution bars,
  % recommend, sort (newest/highest/lowest/most helpful), filter (with
  photos / verified), helpful votes, report button, owner replies,
  listing-card stars, latest-reviews homepage widget, hide-empty-stars
  so 0-review products do not look broken.
- **Moderate:** Customers > zenX Reviews — Pending / Approved / Reported /
  Requests / Settings tabs. Approve, hide, edit, owner-reply, delete,
  dismiss reports, photo check.
- **Ask:** post-delivery request emails (off by default) with a signed
  write link (no login friction), one reminder, opt-out, and the Google
  review link beside it. Everyone is asked the same way; no incentives
  tied to stars.

Reviews live in the stock `reviews` tables, so template stars, stock
admin, and zenX Structured Data (the single schema source) keep working.
zenX-only data lives in `zenx_review_*` tables. Encapsulated, no core
edits. Uninstall keeps review data and photos.

v1.0.2: product-page panel styling (cards, distribution bars, gold
stars, badges, bubble buttons, dark/light, mobile). Stylesheet is
inlined by the observer so encapsulated installs are styled.


## v1.0.3 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
- Uninstall now removes the plugin's Configuration section once its settings are deleted (a shared section is kept while another plugin still uses it), so no empty section is left behind.

## v1.0.4 (2026-12-30)

Branded review-request/reminder email (product table, write-a-review button, Google/opt-out links kept) and branded new-review admin notice; plain-text part unchanged. Ask/notify require SEND_EMAILS=true. No settings or data changes.

## v1.0.5 (2026-12-30)

Hardcoded-settings audit: review-request subject, reminder subject, and email body opening are now settings with placeholders (blank = general default); the Google-link fallback configuration key is itself a setting. Existing values/behavior unchanged; ask emails remain off unless enabled.
