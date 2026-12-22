# zenX Reviews v1.0.0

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

v1.0.1: product-page panel styling (cards, distribution bars, gold
stars, badges, bubble buttons, dark/light, mobile). Stylesheet is
inlined by the observer so encapsulated installs are styled.
