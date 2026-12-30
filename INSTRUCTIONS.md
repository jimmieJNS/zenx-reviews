# zenX Reviews — Instructions

**Compatibility:** Zen Cart 2.0.0–2.2.3 (v1.0.2, 2026-12-23). Zen Cart 2.0.0-2.2.3 compatibility: installer configuration group/key helpers wrapped for 2.0.0 (helpers arrived in 2.0.1) and the 2.0.1 group signature; admin page now closes body/html on every version.

## Install
Plugin Manager > zenX Reviews > Install. Then Customers > zenX Reviews.

## Daily use
- **Pending:** approve, hide, edit, add an owner reply, check photos, delete.
- **Approved:** everything live; hide or edit any time.
- **Reported:** reviews shoppers flagged; dismiss reports or hide/delete.
- **Requests:** preview who is due a review-request email, send due
  requests manually, or turn on automatic sending in Settings (checked
  when an admin page loads). Ask emails include a signed write link, the
  Google review link, and an opt-out. One reminder, then stop.
- **Settings:** sectioned, searchable, sticky save. Key switches:
  guest reviews, approval required, photos, hide empty stars, listing
  stars, widget, spam words, ask delay/statuses, Google link.

## Notes
- Verified Purchase only shows when the reviewer's account/email matches
  an order containing the product (signed ask-links count).
- Schema: this module emits none. zenX Structured Data reads the same
  approved stock reviews and remains the single schema source. Google /
  business reviews are never marked up as product ratings.
- Widget: homepage automatically, or put `<div id="zenxReviewsWidget"></div>`
  anywhere. Product panel replaces the template Reviews tab when present,
  or use `<div id="zenxReviewsPlaceholder"></div>`.
- Photos are stored re-encoded under `images/zenx_reviews/`.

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
