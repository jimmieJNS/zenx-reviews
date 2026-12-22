# zenX Reviews — Instructions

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

v1.0.1: product-page panel styling (cards, distribution bars, gold
stars, badges, bubble buttons, dark/light, mobile). Stylesheet is
inlined by the observer so encapsulated installs are styled.
