<?php
return [
    'pluginVersion' => 'v1.0.5',
    'pluginName' => 'zenX Reviews',
    'pluginDescription' => 'Product reviews for Zen Cart 2.2.x: collect (star rating, headline, recommend, camera/upload photos, guest reviews with spam controls, verified-purchase badges, one review per customer/product), show (average, distribution bars, % recommend, sort/filter, helpful votes, owner replies, listing-card stars, latest-reviews widget, hide-empty-stars), moderate (Pending/Approved/Reported tabs with photo check and owner reply), and ask (post-delivery request emails with signed write links, one reminder, opt-out, Google review link beside it). Reviews stay in the stock tables so template stars and zenX Structured Data schema keep working — Structured Data remains the single schema source. Encapsulated, no core edits.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v200', 'v201', 'v210', 'v221', 'v222', 'v223'],
    'changelog' => 'v1.0.5 2026-12-30: Hardcoded-settings audit: review-request subject, reminder subject, and email body opening are now settings with placeholders (blank = general default); the Google-link fallback configuration key is itself a setting. Existing values/behavior unchanged; ask emails remain off unless enabled. v1.0.4 2026-12-30: Branded review-request/reminder email (product table, write-a-review button, Google/opt-out links kept) and branded new-review admin notice; plain-text part unchanged. Ask/notify require SEND_EMAILS=true. No settings or data changes. v1.0.3 2026-12-30: direct-access guards on plugin PHP files (typing a plugin file URL now shows Illegal Access instead of a server error); uninstall configuration-group cleanup. v1.0.2 2026-12-23: Zen Cart 2.0.0-2.2.3 compatibility: installer configuration group/key helpers wrapped for 2.0.0 (helpers arrived in 2.0.1) and the 2.0.1 group signature; admin page now closes body/html on every version; v1.0.1 2026-12-21: product panel styling — summary/distribution/review cards, gold stars, badges, bubble buttons, dark/light + mobile; stylesheet inlined (template-path CSS was not served for encapsulated installs). v1.0.0 2026-12-21: initial release — collect/show/moderate/ask.',
    'github_repo' => '',
    'pluginGroups' => [],
    'removesOldVersions' => true,
];
