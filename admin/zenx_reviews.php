<?php
if (!defined('IS_ADMIN_FLAG') && !is_file('includes/application_top.php')) { die('Illegal Access'); }
/**
 * zenX Reviews — admin.
 * Tabs: Pending / Approved / Reported / Requests / Settings.
 * Approve, reject (hide), edit, owner-reply, delete; report handling;
 * review-request preview/run; sectioned settings with search and a
 * sticky save bar. Reviews live in the stock tables, so zenX Structured
 * Data stays the single schema source.
 */
require 'includes/application_top.php';
require_once __DIR__ . '/includes/classes/ZenxReviewsManager.php';

function zrv_e($v) { return ZenxReviewsManager::e($v); }
function zrv_url($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8', false); }
$tab = (string)($_GET['tab'] ?? 'pending');
if (!in_array($tab, ['pending', 'approved', 'reported', 'requests', 'settings'], true)) $tab = 'pending';
$action = (string)($_GET['action'] ?? '');
$search = trim((string)($_GET['q'] ?? ''));

$settingDefs = [
    'General' => [
        'ZENX_REVIEWS_ENABLED' => ['Reviews enabled', 'Master switch for zenX Reviews storefront features.', 'bool'],
        'ZENX_REVIEWS_REQUIRE_APPROVAL' => ['Require approval', 'New reviews wait in Pending until approved.', 'bool'],
        'ZENX_REVIEWS_GUEST' => ['Allow guest reviews', 'Guests review with name + email; spam controls and approval still apply. Signed ask-links always work.', 'bool'],
        'ZENX_REVIEWS_PRIVACY_NAME' => ['First name + last initial', 'Show reviewers as e.g. "Jane D."', 'bool'],
        'ZENX_REVIEWS_MIN_LENGTH' => ['Minimum review length', 'Minimum characters in the review text.', 'number'],
        'ZENX_REVIEWS_EDIT_DAYS' => ['Edit window (days)', 'One review per customer/product, editable (re-approved) inside this window.', 'number'],
    ],
    'Photos & display' => [
        'ZENX_REVIEWS_PHOTOS' => ['Allow review photos', 'Camera/upload photos on the write form, moderated with the review.', 'bool'],
        'ZENX_REVIEWS_MAX_PHOTOS' => ['Maximum photos', 'Maximum photos per review.', 'number'],
        'ZENX_REVIEWS_HIDE_EMPTY' => ['Hide empty stars', 'Hide the star summary by the price when a product has no reviews.', 'bool'],
        'ZENX_REVIEWS_LISTING_STARS' => ['Listing card stars', 'Average stars + count on category/listing cards.', 'bool'],
        'ZENX_REVIEWS_WIDGET' => ['Latest reviews widget', 'Latest approved reviews on the homepage. Hidden while there are none.', 'bool'],
        'ZENX_REVIEWS_WIDGET_HEADING' => ['Widget heading', 'Heading above the latest-reviews widget.', 'text'],
        'ZENX_REVIEWS_WIDGET_LIMIT' => ['Widget reviews shown', 'How many latest reviews the widget shows.', 'number'],
    ],
    'Spam & notices' => [
        'ZENX_REVIEWS_SPAM_WORDS' => ['Spam words', 'Comma-separated words that block a submission.', 'text'],
        'ZENX_REVIEWS_MAX_LINKS' => ['Maximum links', 'Maximum links in a review before it is blocked as spam.', 'number'],
        'ZENX_REVIEWS_MAX_PER_DAY' => ['Maximum reviews per day', 'Per email address, per day.', 'number'],
        'ZENX_REVIEWS_NOTIFY_ADMIN' => ['Email admin on new review', 'Email the store when a review is submitted.', 'bool'],
        'ZENX_REVIEWS_ADMIN_EMAIL' => ['Admin notification email', 'Blank = store owner email.', 'text'],
    ],
    'Ask (request emails)' => [
        'ZENX_REVIEWS_ASK_ENABLED' => ['Send review request emails', 'Post-delivery ask with signed write link + Google link. Preview in Requests before turning on.', 'bool'],
        'ZENX_REVIEWS_ASK_DELAY_DAYS' => ['Ask after (days)', 'Days after purchase before the first request.', 'number'],
        'ZENX_REVIEWS_ASK_REMINDER_DAYS' => ['Reminder after (days)', 'One reminder this many days after the first request.', 'number'],
        'ZENX_REVIEWS_ASK_LOOKBACK_DAYS' => ['Ask lookback (days)', 'Only ask about orders newer than this.', 'number'],
        'ZENX_REVIEWS_ASK_STATUSES' => ['Eligible order status IDs', 'Comma-separated IDs that count as delivered/completed (see Configuration > Order Status).', 'text'],
        'ZENX_REVIEWS_GOOGLE_LINK' => ['Google review link', 'Shown beside the store link in ask emails. Blank = fallback setting below if set.', 'text'],
        'ZENX_REVIEWS_ASK_SUBJECT' => ['Ask email subject', 'Default: How did your {product_name} work out? Blank uses the default.', 'text'],
        'ZENX_REVIEWS_ASK_SUBJECT_REMINDER' => ['Ask reminder subject', 'Default: Quick reminder: How did your {product_name} work out? Blank uses the default.', 'text'],
        'ZENX_REVIEWS_ASK_BODY' => ['Ask email body opening', 'Default opening with {first_name} {store_name} {product_name} {review_link}. Blank uses the default.', 'text'],
        'ZENX_REVIEWS_GOOGLE_LINK_FALLBACK_KEY' => ['Google link fallback setting key', 'Default: ZENX_TPL_GREVIEWS_URL. Blank = no fallback.', 'text'],
    ],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST['securityToken']) || !isset($_SESSION['securityToken'])
        || $_POST['securityToken'] !== $_SESSION['securityToken']) {
        $messageStack->add_session('Security token mismatch', 'error');
        zen_redirect(zen_href_link(FILENAME_ZENX_REVIEWS, 'tab=' . $tab));
    }
    if ($action === 'settings') {
        foreach ($settingDefs as $section) {
            foreach ($section as $key => $def) {
                if (!isset($_POST[$key])) continue;
                $val = trim((string)$_POST[$key]);
                if ($def[2] === 'bool') $val = $val === 'true' ? 'true' : 'false';
                if ($def[2] === 'number') $val = (string)max(0, (int)$val);
                $db->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value = '"
                    . zen_db_input($val) . "', last_modified = NOW() WHERE configuration_key = '" . $key . "'");
            }
        }
        $messageStack->add_session('zenX Reviews settings saved', 'success');
        zen_redirect(zen_href_link(FILENAME_ZENX_REVIEWS, 'tab=settings'));
    }
    if ($action === 'run_requests') {
        $dry = !empty($_POST['dry_run']);
        $result = ZenxReviewsManager::runRequests($dry, !$dry);
        $messageStack->add_session($dry
            ? 'Preview: ' . $result['due'] . ' request(s) due. Nothing sent.'
            : 'Requests run: ' . $result['sent'] . ' sent, ' . $result['reminders']
                . ' reminder(s), ' . $result['skipped'] . ' skipped.', 'success');
        zen_redirect(zen_href_link(FILENAME_ZENX_REVIEWS, 'tab=requests'));
    }
    $reviewsId = (int)($_POST['reviews_id'] ?? 0);
    if ($reviewsId > 0) {
        $ext = ZenxReviewsManager::extTable();
        if ($action === 'approve') {
            $db->Execute("UPDATE " . TABLE_REVIEWS . " SET status = 1, last_modified = NOW() WHERE reviews_id = " . $reviewsId);
            $messageStack->add_session('Review approved and live.', 'success');
        } elseif ($action === 'reject') {
            $db->Execute("UPDATE " . TABLE_REVIEWS . " SET status = 0, last_modified = NOW() WHERE reviews_id = " . $reviewsId);
            $messageStack->add_session('Review hidden (back to Pending).', 'success');
        } elseif ($action === 'delete') {
            $r = $db->Execute("SELECT photos FROM " . $ext . " WHERE reviews_id = " . $reviewsId);
            if ($r && !$r->EOF && !empty($r->fields['photos'])) {
                foreach ((array)json_decode((string)$r->fields['photos'], true) as $photo) {
                    $path = DIR_FS_CATALOG . 'images/zenx_reviews/' . basename((string)$photo);
                    if (is_file($path)) @unlink($path);
                }
            }
            $db->Execute("DELETE FROM " . TABLE_REVIEWS_DESCRIPTION . " WHERE reviews_id = " . $reviewsId);
            $db->Execute("DELETE FROM " . TABLE_REVIEWS . " WHERE reviews_id = " . $reviewsId);
            $db->Execute("DELETE FROM " . $ext . " WHERE reviews_id = " . $reviewsId);
            $db->Execute("DELETE FROM " . DB_PREFIX . "zenx_review_helpful WHERE reviews_id = " . $reviewsId);
            $db->Execute("DELETE FROM " . DB_PREFIX . "zenx_review_reports WHERE reviews_id = " . $reviewsId);
            $messageStack->add_session('Review deleted.', 'success');
        } elseif ($action === 'save_review') {
            $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
            $db->Execute("UPDATE " . TABLE_REVIEWS . " SET reviews_rating = " . $rating
                . ", customers_name = '" . zen_db_input(trim((string)($_POST['customers_name'] ?? '')))
                . "', last_modified = NOW() WHERE reviews_id = " . $reviewsId);
            $db->Execute("UPDATE " . TABLE_REVIEWS_DESCRIPTION . " SET reviews_text = '"
                . zen_db_input(trim((string)($_POST['reviews_text'] ?? ''))) . "' WHERE reviews_id = " . $reviewsId);
            $reply = trim((string)($_POST['owner_reply'] ?? ''));
            $db->Execute("INSERT INTO " . $ext . " (reviews_id, title, owner_reply, owner_reply_date, date_added)"
                . " VALUES (" . $reviewsId . ", '" . zen_db_input(trim((string)($_POST['title'] ?? ''))) . "', "
                . ($reply === '' ? 'NULL, NULL' : "'" . zen_db_input($reply) . "', NOW()") . ", NOW())"
                . " ON DUPLICATE KEY UPDATE title = VALUES(title), owner_reply = VALUES(owner_reply),"
                . " owner_reply_date = VALUES(owner_reply_date), date_updated = NOW()");
            $messageStack->add_session('Review saved.', 'success');
        } elseif ($action === 'dismiss_reports') {
            $db->Execute("UPDATE " . DB_PREFIX . "zenx_review_reports SET status = 'dismissed' WHERE reviews_id = " . $reviewsId);
            $messageStack->add_session('Reports dismissed.', 'success');
        }
    }
    zen_redirect(zen_href_link(FILENAME_ZENX_REVIEWS, 'tab=' . $tab));
}

// Daily ask check on admin load (only sends when enabled in settings).
if (ZenxReviewsManager::flag('ZENX_REVIEWS_ASK_ENABLED', false)) {
    $last = (int)($_SESSION['zenx_reviews_ask_check'] ?? 0);
    if (time() - $last > 3600) {
        $_SESSION['zenx_reviews_ask_check'] = time();
        ZenxReviewsManager::runRequests(false, false);
    }
}

function zrv_count($db, string $sql): int
{
    $r = $db->Execute($sql);
    return ($r && !$r->EOF) ? (int)$r->fields['c'] : 0;
}
$counts = [
    'pending' => zrv_count($db, "SELECT COUNT(*) AS c FROM " . TABLE_REVIEWS . " WHERE status = 0"),
    'approved' => zrv_count($db, "SELECT COUNT(*) AS c FROM " . TABLE_REVIEWS . " WHERE status = 1"),
    'reported' => zrv_count($db, "SELECT COUNT(DISTINCT reviews_id) AS c FROM " . DB_PREFIX . "zenx_review_reports WHERE status = 'open'"),
];

?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<meta charset="<?php echo CHARSET; ?>">
<title>zenX Reviews</title>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
.zrv-tabs{display:flex;gap:.5rem;flex-wrap:wrap;position:sticky;top:0;z-index:5;padding:.5rem 0;background:inherit}
.zrv-tabs a{border:1px solid #888;border-radius:999px;padding:.35rem 1rem;text-decoration:none}
.zrv-tabs a.active{background:#0d6efd;color:#fff;border-color:#0d6efd}
.zrv-card{border:1px solid #8884;border-radius:1rem;padding:1rem;margin-bottom:1rem}
.zrv-badge{border-radius:999px;padding:.1rem .6rem;font-size:.8rem;background:#e6f4ea;color:#137333;font-weight:600}
.zrv-badge.warn{background:#fdecea;color:#b3261e}
.zrv-photos img{width:96px;height:96px;object-fit:cover;border-radius:.5rem;margin-right:.5rem}
.zrv-settings .row{display:flex;gap:1rem;padding:.6rem 0;border-bottom:1px solid #8883}
.zrv-settings .lbl{flex:0 0 34%}.zrv-settings .fld{flex:1}
.zrv-savebar{position:sticky;bottom:0;padding:.75rem 0;background:inherit}
.zrv-unsaved{color:#b26a00;font-weight:700;display:none}
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<h1>zenX Reviews</h1>
<nav class="zrv-tabs">
  <?php foreach (['pending' => 'Pending', 'approved' => 'Approved', 'reported' => 'Reported',
                  'requests' => 'Requests', 'settings' => 'Settings'] as $key => $label) { ?>
    <a class="<?= $tab === $key ? 'active' : '' ?>"
       href="<?= zrv_url(zen_href_link(FILENAME_ZENX_REVIEWS, 'tab=' . $key)) ?>"><?= $label ?><?= isset($counts[$key]) ? ' (' . $counts[$key] . ')' : '' ?></a>
  <?php } ?>
</nav>

<?php if (in_array($tab, ['pending', 'approved', 'reported'], true)) { ?>
  <form method="get" class="mb-3">
    <input type="hidden" name="cmd" value="<?= FILENAME_ZENX_REVIEWS ?>">
    <input type="hidden" name="tab" value="<?= zrv_e($tab) ?>">
    <input type="search" name="q" value="<?= zrv_e($search) ?>" placeholder="Search name, product, review text…">
    <button type="submit" class="btn btn-sm btn-primary">Search</button>
  </form>
  <?php
    $lang = (int)$_SESSION['languages_id'];
    $where = $tab === 'pending' ? 'r.status = 0' : 'r.status = 1';
    if ($tab === 'reported') {
        $where = "r.reviews_id IN (SELECT reviews_id FROM " . DB_PREFIX . "zenx_review_reports WHERE status = 'open')";
    }
    if ($search !== '') {
        $s = zen_db_input($search);
        $where .= " AND (r.customers_name LIKE '%" . $s . "%' OR pd.products_name LIKE '%" . $s
            . "%' OR rd.reviews_text LIKE '%" . $s . "%' OR x.title LIKE '%" . $s . "%')";
    }
    $sql = "SELECT r.*, rd.reviews_text, pd.products_name, x.title, x.recommend, x.verified,"
        . " x.customer_email, x.photos, x.owner_reply, x.helpful_count, x.reported_count, x.source"
        . " FROM " . TABLE_REVIEWS . " r"
        . " JOIN " . TABLE_REVIEWS_DESCRIPTION . " rd ON rd.reviews_id = r.reviews_id AND rd.languages_id = " . $lang
        . " LEFT JOIN " . TABLE_PRODUCTS_DESCRIPTION . " pd ON pd.products_id = r.products_id AND pd.language_id = " . $lang
        . " LEFT JOIN " . ZenxReviewsManager::extTable() . " x ON x.reviews_id = r.reviews_id"
        . " WHERE " . $where . " ORDER BY r.date_added DESC LIMIT 200";
    $rows = $db->Execute($sql);
    $any = false;
    while ($rows && !$rows->EOF) {
        $any = true;
        $row = $rows->fields;
        $rows->MoveNext();
        $photos = !empty($row['photos']) ? (array)json_decode((string)$row['photos'], true) : [];
  ?>
  <div class="zrv-card">
    <div><?= ZenxReviewsManager::stars((float)$row['reviews_rating']) ?>
      <strong><?= zrv_e($row['customers_name']) ?></strong>
      <?php if (!empty($row['verified'])) { ?><span class="zrv-badge">✓ Verified Purchase</span><?php } ?>
      <?php if ((int)($row['reported_count'] ?? 0) > 0) { ?><span class="zrv-badge warn"><?= (int)$row['reported_count'] ?> report(s)</span><?php } ?>
      <span class="zrv-badge"><?= zrv_e($row['source'] ?? 'storefront') ?></span>
    </div>
    <div><a href="<?= zrv_url(zen_href_link(zen_get_info_page((int)$row['products_id']), 'products_id=' . (int)$row['products_id'], 'NONSSL', false, true, true)) ?>" target="_blank" rel="noopener"><?= zrv_e($row['products_name'] ?? ('Product ' . $row['products_id'])) ?></a>
      · <?= zrv_e(date('M j, Y', strtotime((string)$row['date_added']))) ?>
      <?php if (!empty($row['customer_email'])) { ?>· <?= zrv_e($row['customer_email']) ?><?php } ?>
      · Helpful <?= (int)($row['helpful_count'] ?? 0) ?></div>
    <?php if ($photos !== []) { ?>
      <div class="zrv-photos"><?php foreach ($photos as $photo) { $photo = basename((string)$photo); ?>
        <a href="<?= zrv_e(DIR_WS_CATALOG . 'images/zenx_reviews/' . rawurlencode($photo)) ?>" target="_blank" rel="noopener">
          <img src="<?= zrv_e(DIR_WS_CATALOG . 'images/zenx_reviews/' . rawurlencode($photo)) ?>" alt="Review photo"></a>
      <?php } ?></div>
    <?php } ?>
    <form method="post" action="<?= zrv_url(zen_href_link(FILENAME_ZENX_REVIEWS, 'tab=' . $tab . '&action=save_review')) ?>">
      <input type="hidden" name="securityToken" value="<?= zrv_e($_SESSION['securityToken']) ?>">
      <input type="hidden" name="reviews_id" value="<?= (int)$row['reviews_id'] ?>">
      <p><label>Headline <input type="text" name="title" maxlength="120" value="<?= zrv_e($row['title'] ?? '') ?>" size="50"></label>
      <label>Rating <select name="rating"><?php for ($i = 5; $i >= 1; $i--) { ?>
        <option value="<?= $i ?>" <?= (int)$row['reviews_rating'] === $i ? 'selected' : '' ?>><?= $i ?> ★</option><?php } ?></select></label>
      <label>Name <input type="text" name="customers_name" value="<?= zrv_e($row['customers_name']) ?>"></label></p>
      <p><textarea name="reviews_text" rows="3" cols="90"><?= zrv_e($row['reviews_text']) ?></textarea></p>
      <p><label>Owner reply<br>
        <textarea name="owner_reply" rows="2" cols="90" placeholder="Thank them, answer a concern — shows under the review."><?= zrv_e($row['owner_reply'] ?? '') ?></textarea></label></p>
      <button type="submit" class="btn btn-sm btn-primary">Save</button>
    </form>
    <form method="post" style="display:inline" action="<?= zrv_url(zen_href_link(FILENAME_ZENX_REVIEWS, 'tab=' . $tab . '&action=' . ((int)$row['status'] === 1 ? 'reject' : 'approve'))) ?>">
      <input type="hidden" name="securityToken" value="<?= zrv_e($_SESSION['securityToken']) ?>">
      <input type="hidden" name="reviews_id" value="<?= (int)$row['reviews_id'] ?>">
      <button type="submit" class="btn btn-sm <?= (int)$row['status'] === 1 ? 'btn-warning' : 'btn-success' ?>">
        <?= (int)$row['status'] === 1 ? 'Hide (back to Pending)' : 'Approve' ?></button>
    </form>
    <?php if ($tab === 'reported') { ?>
    <form method="post" style="display:inline" action="<?= zrv_url(zen_href_link(FILENAME_ZENX_REVIEWS, 'tab=reported&action=dismiss_reports')) ?>">
      <input type="hidden" name="securityToken" value="<?= zrv_e($_SESSION['securityToken']) ?>">
      <input type="hidden" name="reviews_id" value="<?= (int)$row['reviews_id'] ?>">
      <button type="submit" class="btn btn-sm btn-secondary">Dismiss reports</button>
    </form>
    <?php } ?>
    <form method="post" style="display:inline" action="<?= zrv_url(zen_href_link(FILENAME_ZENX_REVIEWS, 'tab=' . $tab . '&action=delete')) ?>"
          onsubmit="return confirm('Delete this review and its photos for good?')">
      <input type="hidden" name="securityToken" value="<?= zrv_e($_SESSION['securityToken']) ?>">
      <input type="hidden" name="reviews_id" value="<?= (int)$row['reviews_id'] ?>">
      <button type="submit" class="btn btn-sm btn-danger">Delete</button>
    </form>
  </div>
  <?php }
    if (!$any) echo '<p>Nothing here yet.</p>';
  ?>
<?php } elseif ($tab === 'requests') { ?>
  <?php
    $due = ZenxReviewsManager::dueRequests(50);
    $sentCount = zrv_count($db, "SELECT COUNT(*) AS c FROM " . DB_PREFIX . "zenx_review_requests WHERE status = 'sent'");
    $doneCount = zrv_count($db, "SELECT COUNT(*) AS c FROM " . DB_PREFIX . "zenx_review_requests WHERE status = 'completed'");
    $optCount = zrv_count($db, "SELECT COUNT(*) AS c FROM " . DB_PREFIX . "zenx_review_optouts");
  ?>
  <p>Ask emails are <strong><?= ZenxReviewsManager::flag('ZENX_REVIEWS_ASK_ENABLED', false) ? 'ON' : 'OFF' ?></strong>
     (Settings tab). Everyone is asked the same way, with a signed write link and the Google link beside it —
     no incentives tied to stars. Opt-outs are honored automatically.</p>
  <p><span class="zrv-badge"><?= count($due) ?> due now</span>
     <span class="zrv-badge"><?= $sentCount ?> sent</span>
     <span class="zrv-badge"><?= $doneCount ?> completed</span>
     <span class="zrv-badge"><?= $optCount ?> opted out</span></p>
  <?php if ($due !== []) { ?>
  <table class="table"><thead><tr><th>Order</th><th>Customer</th><th>Product</th><th>Kind</th></tr></thead><tbody>
    <?php foreach ($due as $row) { ?>
      <tr><td>#<?= (int)$row['orders_id'] ?></td><td><?= zrv_e($row['customers_name']) ?> (<?= zrv_e($row['email']) ?>)</td>
      <td><?= zrv_e($row['products_name']) ?></td><td><?= zrv_e($row['kind']) ?></td></tr>
    <?php } ?>
  </tbody></table>
  <?php } else { ?><p>No requests due right now.</p><?php } ?>
  <form method="post" action="<?= zrv_url(zen_href_link(FILENAME_ZENX_REVIEWS, 'tab=requests&action=run_requests')) ?>">
    <input type="hidden" name="securityToken" value="<?= zrv_e($_SESSION['securityToken']) ?>">
    <button type="submit" name="dry_run" value="1" class="btn btn-secondary">Preview only (send nothing)</button>
    <button type="submit" class="btn btn-primary"
      onclick="return confirm('Send the due review request emails now?')">Send due requests now</button>
  </form>
<?php } else { ?>
  <form method="post" class="zrv-settings" id="zrvSettingsForm"
        action="<?= zrv_url(zen_href_link(FILENAME_ZENX_REVIEWS, 'tab=settings&action=settings')) ?>">
    <input type="hidden" name="securityToken" value="<?= zrv_e($_SESSION['securityToken']) ?>">
    <p><input type="search" id="zrvSettingsSearch" placeholder="Search settings…">
       <button type="button" class="btn btn-sm btn-secondary" id="zrvExpand">Expand all</button>
       <button type="button" class="btn btn-sm btn-secondary" id="zrvCollapse">Collapse all</button></p>
    <?php foreach ($settingDefs as $section => $defs) { ?>
    <details open class="zrv-section">
      <summary><strong><?= zrv_e($section) ?></strong></summary>
      <?php foreach ($defs as $key => [$label, $help, $type]) {
          $value = ZenxReviewsManager::setting($key);
      ?>
      <div class="row" data-search="<?= zrv_e(strtolower($label . ' ' . $help)) ?>">
        <div class="lbl"><label for="<?= $key ?>"><?= zrv_e($label) ?></label><div><small><?= zrv_e($help) ?></small></div></div>
        <div class="fld">
          <?php if ($type === 'bool') { ?>
            <select id="<?= $key ?>" name="<?= $key ?>">
              <option value="true" <?= $value === 'true' ? 'selected' : '' ?>>Yes</option>
              <option value="false" <?= $value !== 'true' ? 'selected' : '' ?>>No</option>
            </select>
          <?php } elseif ($type === 'number') { ?>
            <input type="number" min="0" id="<?= $key ?>" name="<?= $key ?>" value="<?= zrv_e($value) ?>">
          <?php } else { ?>
            <input type="text" id="<?= $key ?>" name="<?= $key ?>" value="<?= zrv_e($value) ?>" size="60">
          <?php } ?>
        </div>
      </div>
      <?php } ?>
    </details>
    <?php } ?>
    <div class="zrv-savebar">
      <span class="zrv-unsaved" id="zrvUnsaved">Unsaved changes</span>
      <button type="submit" class="btn btn-primary">Save settings</button>
    </div>
  </form>
  <script>
  (function(){
    var form = document.getElementById('zrvSettingsForm');
    form.addEventListener('input', function(){
      document.getElementById('zrvUnsaved').style.display = 'inline';
    });
    document.getElementById('zrvExpand').addEventListener('click', function(){
      form.querySelectorAll('details').forEach(function(d){ d.open = true; });
    });
    document.getElementById('zrvCollapse').addEventListener('click', function(){
      form.querySelectorAll('details').forEach(function(d){ d.open = false; });
    });
    document.getElementById('zrvSettingsSearch').addEventListener('input', function(){
      var q = this.value.toLowerCase();
      form.querySelectorAll('.row').forEach(function(row){
        row.style.display = row.dataset.search.indexOf(q) > -1 ? '' : 'none';
      });
      if (q) form.querySelectorAll('details').forEach(function(d){ d.open = true; });
    });
  })();
  </script>
<?php } ?>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
