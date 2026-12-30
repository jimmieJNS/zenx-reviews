<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Reviews manager.
 *
 * Reviews live in the stock Zen Cart reviews / reviews_description tables
 * so the template stars, stock admin and zenX Structured Data (the single
 * schema source) keep working unchanged. zenX-only data (title, photos,
 * verified purchase, recommend, owner reply, helpful/report counts) lives
 * in zenx_review_ext keyed by reviews_id.
 */
class ZenxReviewsManager
{
    public static function setting(string $key, string $default = ''): string
    {
        return defined($key) ? (string)constant($key) : $default;
    }

    /** Editable wording; blank setting = general default. */
    public static function wording(string $key, string $default, array $vars = []): string
    {
        $v = trim(self::setting($key, ''));
        if ($v === '') $v = $default;
        return $vars ? strtr($v, $vars) : $v;
    }
    public static function enabled(): bool
    {
        return self::setting('ZENX_REVIEWS_ENABLED', 'true') === 'true';
    }
    public static function flag(string $key, bool $default = false): bool
    {
        $v = self::setting($key, $default ? 'true' : 'false');
        return $v === 'true' || $v === '1';
    }
    public static function e($v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
    private static function db()
    {
        global $db;
        return $db;
    }
    private static function table(string $name): string
    {
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        return $p . $name;
    }
    public static function extTable(): string { return self::table('zenx_review_ext'); }
    public static function tableExists(string $name): bool
    {
        $r = self::db()->Execute("SHOW TABLES LIKE '" . zen_db_input(self::table($name)) . "'");
        return $r && !$r->EOF;
    }
    public static function stars(float $rating): string
    {
        $full = max(0, min(5, (int)round($rating)));
        return '<span class="zenx-rev-stars" role="img" aria-label="Rated '
            . number_format($rating, 1) . ' out of 5">'
            . str_repeat('★', $full) . str_repeat('☆', 5 - $full) . '</span>';
    }
    public static function displayName(string $name): string
    {
        $name = trim($name);
        if (!self::flag('ZENX_REVIEWS_PRIVACY_NAME', true) || $name === '') return $name;
        $parts = preg_split('/\s+/', $name);
        if (count($parts) < 2) return $parts[0];
        return $parts[0] . ' ' . strtoupper(substr(end($parts), 0, 1)) . '.';
    }

    /** Aggregate for one product (approved only). */
    public static function summary(int $productsId): array
    {
        $out = ['count' => 0, 'avg' => 0.0, 'dist' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0],
                'recommend_pct' => null, 'recommend_total' => 0];
        if ($productsId <= 0) return $out;
        $db = self::db();
        $r = $db->Execute("SELECT reviews_rating, COUNT(*) AS c FROM " . TABLE_REVIEWS
            . " WHERE products_id = " . $productsId . " AND status = 1 GROUP BY reviews_rating");
        $sum = 0;
        while ($r && !$r->EOF) {
            $rating = max(1, min(5, (int)$r->fields['reviews_rating']));
            $c = (int)$r->fields['c'];
            $out['dist'][$rating] += $c;
            $out['count'] += $c;
            $sum += $rating * $c;
            $r->MoveNext();
        }
        if ($out['count'] > 0) $out['avg'] = $sum / $out['count'];
        if (self::tableExists('zenx_review_ext')) {
            $r = $db->Execute("SELECT SUM(CASE WHEN x.recommend = 1 THEN 1 ELSE 0 END) AS yes,"
                . " SUM(CASE WHEN x.recommend IS NOT NULL THEN 1 ELSE 0 END) AS total"
                . " FROM " . TABLE_REVIEWS . " r JOIN " . self::extTable() . " x ON x.reviews_id = r.reviews_id"
                . " WHERE r.products_id = " . $productsId . " AND r.status = 1");
            if ($r && !$r->EOF && (int)$r->fields['total'] > 0) {
                $out['recommend_total'] = (int)$r->fields['total'];
                $out['recommend_pct'] = (int)round(100 * (int)$r->fields['yes'] / (int)$r->fields['total']);
            }
        }
        return $out;
    }

    /** Batch summaries for listing cards. */
    public static function summaries(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $out = [];
        if ($ids === []) return $out;
        $r = self::db()->Execute("SELECT products_id, COUNT(*) AS c, AVG(reviews_rating) AS a FROM "
            . TABLE_REVIEWS . " WHERE status = 1 AND products_id IN (" . implode(',', $ids) . ") GROUP BY products_id");
        while ($r && !$r->EOF) {
            $out[(int)$r->fields['products_id']] = ['count' => (int)$r->fields['c'], 'avg' => round((float)$r->fields['a'], 1)];
            $r->MoveNext();
        }
        return $out;
    }

    public static function reviews(int $productsId, string $sort = 'newest', string $filter = '', int $limit = 50): array
    {
        $db = self::db();
        $lang = isset($_SESSION['languages_id']) ? (int)$_SESSION['languages_id'] : 1;
        $hasExt = self::tableExists('zenx_review_ext');
        $where = "r.products_id = " . $productsId . " AND r.status = 1";
        if ($hasExt && $filter === 'photos') $where .= " AND x.photos IS NOT NULL AND x.photos <> '' AND x.photos <> '[]'";
        if ($hasExt && $filter === 'verified') $where .= " AND x.verified = 1";
        $order = [
            'newest' => 'r.date_added DESC',
            'highest' => 'r.reviews_rating DESC, r.date_added DESC',
            'lowest' => 'r.reviews_rating ASC, r.date_added DESC',
            'helpful' => ($hasExt ? 'x.helpful_count DESC, ' : '') . 'r.date_added DESC',
        ][$sort] ?? 'r.date_added DESC';
        $sql = "SELECT r.reviews_id, r.customers_name, r.reviews_rating, r.date_added, rd.reviews_text"
            . ($hasExt ? ", x.title, x.recommend, x.verified, x.photos, x.owner_reply, x.owner_reply_date, x.helpful_count" : "")
            . " FROM " . TABLE_REVIEWS . " r"
            . " JOIN " . TABLE_REVIEWS_DESCRIPTION . " rd ON rd.reviews_id = r.reviews_id AND rd.languages_id = " . $lang
            . ($hasExt ? " LEFT JOIN " . self::extTable() . " x ON x.reviews_id = r.reviews_id" : "")
            . " WHERE " . $where . " ORDER BY " . $order . " LIMIT " . max(1, min(200, $limit));
        $rows = [];
        $r = $db->Execute($sql);
        while ($r && !$r->EOF) { $rows[] = $r->fields; $r->MoveNext(); }
        return $rows;
    }

    public static function latest(int $limit = 6): array
    {
        $db = self::db();
        $lang = isset($_SESSION['languages_id']) ? (int)$_SESSION['languages_id'] : 1;
        $hasExt = self::tableExists('zenx_review_ext');
        $sql = "SELECT r.reviews_id, r.products_id, r.customers_name, r.reviews_rating, r.date_added, rd.reviews_text,"
            . " pd.products_name"
            . ($hasExt ? ", x.title, x.verified, x.photos" : "")
            . " FROM " . TABLE_REVIEWS . " r"
            . " JOIN " . TABLE_REVIEWS_DESCRIPTION . " rd ON rd.reviews_id = r.reviews_id AND rd.languages_id = " . $lang
            . " JOIN " . TABLE_PRODUCTS_DESCRIPTION . " pd ON pd.products_id = r.products_id AND pd.language_id = " . $lang
            . ($hasExt ? " LEFT JOIN " . self::extTable() . " x ON x.reviews_id = r.reviews_id" : "")
            . " WHERE r.status = 1 ORDER BY r.date_added DESC LIMIT " . max(1, min(50, $limit));
        $rows = [];
        $r = $db->Execute($sql);
        while ($r && !$r->EOF) { $rows[] = $r->fields; $r->MoveNext(); }
        return $rows;
    }

    public static function writeUrl(int $productsId, string $token = ''): string
    {
        $params = 'zr_action=write&products_id=' . $productsId . ($token !== '' ? '&token=' . urlencode($token) : '');
        return zen_href_link('zenx_reviews', $params);
    }

    public static function reviewCard(array $review, bool $showProduct = false): string
    {
        $rating = (int)$review['reviews_rating'];
        $photos = [];
        if (!empty($review['photos'])) {
            $decoded = json_decode((string)$review['photos'], true);
            if (is_array($decoded)) $photos = $decoded;
        }
        $name = self::displayName((string)$review['customers_name']);
        $initial = strtoupper(substr(trim($name), 0, 1));
        $html = '<article class="zenx-rev-card" data-review-id="' . (int)$review['reviews_id'] . '">'
            . '<div class="zenx-rev-head"><span class="zenx-rev-avatar" aria-hidden="true">'
            . self::e($initial !== '' ? $initial : '★') . '</span>'
            . '<span class="zenx-rev-who"><strong>' . self::e($name) . '</strong>'
            . '<span class="zenx-rev-date">' . self::e(date('F j, Y', strtotime((string)$review['date_added']))) . '</span></span>';
        if (!empty($review['verified'])) $html .= ' <span class="zenx-rev-badge">✓ Verified Purchase</span>';
        $html .= self::stars($rating) . '</div>';
        if (!empty($review['title'])) $html .= '<div class="zenx-rev-title">' . self::e($review['title']) . '</div>';
        if ($showProduct && !empty($review['products_name'])) {
            $html .= '<div class="zenx-rev-product"><a href="'
                . self::e(zen_href_link(zen_get_info_page((int)$review['products_id']), 'products_id=' . (int)$review['products_id']))
                . '">' . self::e($review['products_name']) . '</a></div>';
        }
        $html .= '<p class="zenx-rev-text">' . nl2br(self::e($review['reviews_text'])) . '</p>';
        if (isset($review['recommend']) && $review['recommend'] !== null && $review['recommend'] !== '') {
            $rec = (int)$review['recommend'] === 1;
            $html .= '<div><span class="zenx-rev-recommend' . ($rec ? '' : ' zenx-rev-recommend-no') . '">'
                . ($rec ? '✓ Recommends this product' : 'Does not recommend this product') . '</span></div>';
        }
        if ($photos !== []) {
            $html .= '<div class="zenx-rev-photos">';
            foreach ($photos as $photo) {
                $photo = basename((string)$photo);
                if ($photo === '') continue;
                $url = (defined('DIR_WS_CATALOG') ? DIR_WS_CATALOG : '/') . 'images/zenx_reviews/' . rawurlencode($photo);
                $html .= '<a href="' . self::e($url) . '" target="_blank" rel="noopener"><img src="' . self::e($url)
                    . '" alt="Customer review photo" loading="lazy"></a>';
            }
            $html .= '</div>';
        }
        if (!empty($review['owner_reply'])) {
            $html .= '<div class="zenx-rev-reply"><strong>Response from '
                . self::e(self::setting('STORE_NAME', 'the store')) . ':</strong><p>'
                . nl2br(self::e($review['owner_reply'])) . '</p></div>';
        }
        $helpful = isset($review['helpful_count']) ? (int)$review['helpful_count'] : 0;
        $html .= '<div class="zenx-rev-actions">'
            . '<button type="button" class="zenx-rev-helpful" data-review="' . (int)$review['reviews_id'] . '">Helpful (' . $helpful . ')</button>'
            . '<button type="button" class="zenx-rev-report" data-review="' . (int)$review['reviews_id'] . '">Report</button>'
            . '</div></article>';
        return $html;
    }

    /** Full product-page panel (summary, distribution, sort/filter, cards). */
    public static function panelHtml(int $productsId, string $sort = 'newest', string $filter = ''): string
    {
        $s = self::summary($productsId);
        $html = '<div class="zenx-rev-panel" id="zenxReviewsPanel" data-count="' . $s['count'] . '">';
        if ($s['count'] > 0) {
            $html .= '<div class="zenx-rev-summary"><div class="zenx-rev-avg"><strong>'
                . number_format($s['avg'], 1) . '</strong>' . self::stars($s['avg'])
                . '<div><span class="zenx-rev-count">' . $s['count'] . ' review' . ($s['count'] === 1 ? '' : 's') . '</span></div>';
            if ($s['recommend_pct'] !== null) {
                $html .= '<div class="zenx-rev-recommend-pct">✓ ' . $s['recommend_pct'] . '% recommend this product</div>';
            }
            $html .= '</div><div class="zenx-rev-dist">';
            for ($star = 5; $star >= 1; $star--) {
                $pct = $s['count'] > 0 ? (int)round(100 * $s['dist'][$star] / $s['count']) : 0;
                $html .= '<div class="zenx-rev-dist-row"><span class="zenx-rev-dist-label">' . $star
                    . ' <span class="zenx-rev-star">★</span></span>'
                    . '<span class="zenx-rev-bar" role="img" aria-label="' . $pct . '% ' . $star . '-star reviews">'
                    . '<span style="width:' . $pct . '%"></span></span>'
                    . '<span class="zenx-rev-dist-count">' . $s['dist'][$star] . ' · ' . $pct . '%</span></div>';
            }
            $html .= '</div></div>';
            $base = zen_href_link(zen_get_info_page($productsId), 'products_id=' . $productsId);
            $html .= '<form method="get" class="zenx-rev-tools" action="' . self::e(html_entity_decode($base, ENT_QUOTES, 'UTF-8')) . '">'
                . '<input type="hidden" name="main_page" value="' . self::e(zen_get_info_page($productsId)) . '">'
                . '<input type="hidden" name="products_id" value="' . $productsId . '">'
                . '<label>Sort <select name="zr_sort">'
                . self::options(['newest' => 'Newest', 'highest' => 'Highest rated', 'lowest' => 'Lowest rated', 'helpful' => 'Most helpful'], $sort)
                . '</select></label> <label>Show <select name="zr_filter">'
                . self::options(['' => 'All reviews', 'photos' => 'With photos', 'verified' => 'Verified purchases'], $filter)
                . '</select></label> <button type="submit" class="btn btn-primary zenx-rev-apply">Apply</button></form>';
            $rows = self::reviews($productsId, $sort, $filter);
            if ($rows === []) $html .= '<p class="zenx-rev-empty">No reviews match that filter yet.</p>';
            foreach ($rows as $row) $html .= self::reviewCard($row);
        } else {
            $html .= '<p class="zenx-rev-empty">No reviews yet for this product. Be the first to share how it worked for you.</p>';
        }
        $html .= '<a class="btn btn-primary zenx-rev-write" href="' . self::e(self::writeUrl($productsId)) . '">★ Write a Review</a></div>';
        return $html;
    }
    private static function options(array $opts, string $selected): string
    {
        $html = '';
        foreach ($opts as $value => $label) {
            $html .= '<option value="' . self::e($value) . '"' . ($value === $selected ? ' selected' : '') . '>'
                . self::e($label) . '</option>';
        }
        return $html;
    }

    public static function widgetHtml(int $limit = 6): string
    {
        $rows = self::latest($limit);
        if ($rows === []) return '';
        $html = '<section class="zenx-rev-widget"><h2>'
            . self::e(self::setting('ZENX_REVIEWS_WIDGET_HEADING', 'Latest Customer Reviews')) . '</h2><div class="zenx-rev-widget-grid">';
        foreach ($rows as $row) $html .= self::reviewCard($row, true);
        $html .= '</div><p><a href="' . self::e(zen_href_link('zenx_reviews')) . '">Read all reviews</a></p></section>';
        return $html;
    }

    // ---- submission ----------------------------------------------------

    public static function csrfToken(): string
    {
        if (empty($_SESSION['zenx_reviews_csrf'])) {
            $_SESSION['zenx_reviews_csrf'] = bin2hex(random_bytes(16));
        }
        return $_SESSION['zenx_reviews_csrf'];
    }
    public static function csrfOk(): bool
    {
        return !empty($_POST['zr_csrf']) && !empty($_SESSION['zenx_reviews_csrf'])
            && hash_equals($_SESSION['zenx_reviews_csrf'], (string)$_POST['zr_csrf']);
    }
    private static function secret(): string
    {
        $s = self::setting('ZENX_REVIEWS_SECRET');
        return $s !== '' ? $s : 'zenx-reviews';
    }
    /** Signed ask-link token: order + product + email, no login friction. */
    public static function makeToken(int $ordersId, int $productsId, string $email): string
    {
        $payload = $ordersId . '.' . $productsId . '.' . strtolower(trim($email));
        return rtrim(strtr(base64_encode($payload), '+/', '-_'), '=')
            . '.' . hash_hmac('sha256', $payload, self::secret());
    }
    public static function parseToken(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) return null;
        $payload = base64_decode(strtr($parts[0], '-_', '+/'), true);
        if ($payload === false) return null;
        if (!hash_equals(hash_hmac('sha256', $payload, self::secret()), $parts[1])) return null;
        $bits = explode('.', $payload, 3);
        if (count($bits) !== 3) return null;
        return ['orders_id' => (int)$bits[0], 'products_id' => (int)$bits[1], 'email' => $bits[2]];
    }

    public static function verifiedOrder(int $customersId, string $email, int $productsId): int
    {
        $db = self::db();
        $cond = [];
        if ($customersId > 0) $cond[] = "o.customers_id = " . $customersId;
        if ($email !== '') $cond[] = "LOWER(o.customers_email_address) = '" . zen_db_input(strtolower(trim($email))) . "'";
        if ($cond === []) return 0;
        $r = $db->Execute("SELECT o.orders_id FROM " . TABLE_ORDERS . " o"
            . " JOIN " . TABLE_ORDERS_PRODUCTS . " op ON op.orders_id = o.orders_id"
            . " WHERE op.products_id = " . $productsId . " AND o.orders_status <> 8 AND (" . implode(' OR ', $cond) . ")"
            . " ORDER BY o.date_purchased DESC LIMIT 1");
        return ($r && !$r->EOF) ? (int)$r->fields['orders_id'] : 0;
    }

    private static function spamReason(string $title, string $text): string
    {
        $hay = strtolower($title . ' ' . $text);
        $words = array_filter(array_map('trim', explode(',', strtolower(self::setting('ZENX_REVIEWS_SPAM_WORDS', 'casino,viagra,crypto giveaway,seo service')))));
        foreach ($words as $w) {
            if ($w !== '' && strpos($hay, $w) !== false) return 'spam word';
        }
        $links = preg_match_all('#https?://|www\.#i', $title . ' ' . $text);
        if ($links > max(0, (int)self::setting('ZENX_REVIEWS_MAX_LINKS', '1'))) return 'too many links';
        return '';
    }

    /** Store uploaded photos re-encoded as JPEG. Returns [filenames, error]. */
    public static function storePhotos(array $files): array
    {
        $max = max(0, (int)self::setting('ZENX_REVIEWS_MAX_PHOTOS', '3'));
        if ($max === 0 || !self::flag('ZENX_REVIEWS_PHOTOS', true)) return [[], ''];
        $dir = (defined('DIR_FS_CATALOG') ? DIR_FS_CATALOG : '') . 'images/zenx_reviews/';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $saved = [];
        $list = [];
        foreach (['photos', 'photo_camera'] as $field) {
            if (empty($files[$field]) || !is_array($files[$field]['tmp_name'] ?? null)) continue;
            foreach ($files[$field]['tmp_name'] as $i => $tmp) {
                if (($files[$field]['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
                $list[] = ['tmp' => $tmp, 'error' => $files[$field]['error'][$i], 'size' => $files[$field]['size'][$i] ?? 0];
            }
        }
        foreach (array_slice($list, 0, $max) as $file) {
            if ($file['error'] !== UPLOAD_ERR_OK) return [$saved, 'A photo did not upload. Please try again.'];
            if ($file['size'] > 5 * 1024 * 1024) return [$saved, 'Photos must be 5 MB or smaller.'];
            $info = @getimagesize($file['tmp']);
            $types = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng',
                      IMAGETYPE_GIF => 'imagecreatefromgif'];
            if (defined('IMAGETYPE_WEBP')) $types[IMAGETYPE_WEBP] = 'imagecreatefromwebp';
            if (!$info || !isset($types[$info[2]]) || !function_exists($types[$info[2]])) {
                return [$saved, 'Photos must be JPG, PNG, WebP or GIF images.'];
            }
            $img = @$types[$info[2]]($file['tmp']);
            if (!$img) return [$saved, 'That photo could not be read. Please try another.'];
            // Cap dimensions at 1600px on the long side.
            $w = imagesx($img); $h = imagesy($img);
            if (max($w, $h) > 1600) {
                $scale = 1600 / max($w, $h);
                $resized = imagecreatetruecolor((int)($w * $scale), (int)($h * $scale));
                imagecopyresampled($resized, $img, 0, 0, 0, 0, (int)($w * $scale), (int)($h * $scale), $w, $h);
                imagedestroy($img);
                $img = $resized;
            }
            $name = bin2hex(random_bytes(12)) . '.jpg';
            if (!imagejpeg($img, $dir . $name, 85)) { imagedestroy($img); return [$saved, 'That photo could not be saved.']; }
            imagedestroy($img);
            @chmod($dir . $name, 0644);
            $saved[] = $name;
        }
        return [$saved, ''];
    }

    /**
     * Submit (or edit within the window) a review.
     * Returns ['ok'=>bool,'message'=>string,'reviews_id'=>int,'status'=>int]
     */
    public static function submit(array $in, array $files): array
    {
        $fail = static fn(string $m) => ['ok' => false, 'message' => $m, 'reviews_id' => 0, 'status' => 0];
        if (!self::enabled()) return $fail('Reviews are turned off right now.');
        $productsId = (int)($in['products_id'] ?? 0);
        $rating = (int)($in['rating'] ?? 0);
        $title = trim(strip_tags((string)($in['title'] ?? '')));
        $text = trim(strip_tags((string)($in['text'] ?? '')));
        $recommend = isset($in['recommend']) && $in['recommend'] !== '' ? (int)$in['recommend'] : null;
        if ($recommend !== null && !in_array($recommend, [0, 1], true)) $recommend = null;
        if ($productsId <= 0) return $fail('Please choose a product to review.');
        if ($rating < 1 || $rating > 5) return $fail('Please pick a star rating.');
        $min = max(1, (int)self::setting('ZENX_REVIEWS_MIN_LENGTH', '20'));
        if (strlen($text) < $min) return $fail('Please write at least ' . $min . ' characters so other shoppers get the full picture.');
        if (strlen($title) > 120) $title = substr($title, 0, 120);

        $customersId = isset($_SESSION['customer_id']) ? (int)$_SESSION['customer_id'] : 0;
        $name = trim(strip_tags((string)($in['name'] ?? '')));
        $email = strtolower(trim((string)($in['email'] ?? '')));
        $tokenData = !empty($in['token']) ? self::parseToken((string)$in['token']) : null;
        if ($tokenData && $tokenData['products_id'] === $productsId) {
            $email = $tokenData['email'];
        }
        if ($customersId > 0) {
            $r = self::db()->Execute("SELECT customers_firstname, customers_lastname, customers_email_address FROM "
                . TABLE_CUSTOMERS . " WHERE customers_id = " . $customersId . " LIMIT 1");
            if ($r && !$r->EOF) {
                if ($name === '') $name = trim($r->fields['customers_firstname'] . ' ' . $r->fields['customers_lastname']);
                if ($email === '') $email = strtolower(trim((string)$r->fields['customers_email_address']));
            }
        } elseif (!$tokenData && !self::flag('ZENX_REVIEWS_GUEST', true)) {
            return $fail('Please log in to write a review.');
        }
        if ($name === '') return $fail('Please add your name.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return $fail('Please add a valid email address (it is never shown).');
        if (self::spamReason($title, $text) !== '') {
            return $fail('That review looks like spam and was not posted. If that is wrong, please contact us.');
        }
        // Rate limit: max submissions per email/IP per day.
        $db = self::db();
        if (self::tableExists('zenx_review_ext')) {
            $r = $db->Execute("SELECT COUNT(*) AS c FROM " . self::extTable()
                . " WHERE customer_email = '" . zen_db_input($email) . "' AND date_added >= DATE_SUB(NOW(), INTERVAL 1 DAY)");
            if ($r && (int)$r->fields['c'] >= max(1, (int)self::setting('ZENX_REVIEWS_MAX_PER_DAY', '5'))) {
                return $fail('You have posted several reviews today. Please try again tomorrow.');
            }
        }
        $ordersId = $tokenData ? (int)$tokenData['orders_id'] : self::verifiedOrder($customersId, $email, $productsId);
        $verified = $ordersId > 0 ? 1 : 0;
        [$photos, $photoError] = self::storePhotos($files);
        if ($photoError !== '') return $fail($photoError);

        $status = self::flag('ZENX_REVIEWS_REQUIRE_APPROVAL', true) ? 0 : 1;
        $lang = isset($_SESSION['languages_id']) ? (int)$_SESSION['languages_id'] : 1;
        // One review per customer/product; editable inside the window.
        $existingId = 0;
        if (self::tableExists('zenx_review_ext')) {
            $cond = $customersId > 0
                ? "(r.customers_id = " . $customersId . " OR x.customer_email = '" . zen_db_input($email) . "')"
                : "x.customer_email = '" . zen_db_input($email) . "'";
            $r = $db->Execute("SELECT r.reviews_id, r.date_added FROM " . TABLE_REVIEWS . " r"
                . " LEFT JOIN " . self::extTable() . " x ON x.reviews_id = r.reviews_id"
                . " WHERE r.products_id = " . $productsId . " AND " . $cond . " ORDER BY r.date_added DESC LIMIT 1");
            if ($r && !$r->EOF) {
                $editDays = max(0, (int)self::setting('ZENX_REVIEWS_EDIT_DAYS', '30'));
                if (strtotime((string)$r->fields['date_added']) >= time() - $editDays * 86400) {
                    $existingId = (int)$r->fields['reviews_id'];
                } else {
                    return $fail('You have already reviewed this product. Thank you!');
                }
            }
        }
        if ($existingId > 0) {
            $db->Execute("UPDATE " . TABLE_REVIEWS . " SET customers_name = '" . zen_db_input($name)
                . "', reviews_rating = " . $rating . ", status = " . $status
                . ", last_modified = NOW() WHERE reviews_id = " . $existingId);
            $db->Execute("UPDATE " . TABLE_REVIEWS_DESCRIPTION . " SET reviews_text = '" . zen_db_input($text)
                . "' WHERE reviews_id = " . $existingId . " AND languages_id = " . $lang);
            $reviewsId = $existingId;
        } else {
            $db->Execute("INSERT INTO " . TABLE_REVIEWS
                . " (products_id, customers_id, customers_name, reviews_rating, date_added, status) VALUES ("
                . $productsId . ", " . ($customersId > 0 ? $customersId : 'NULL') . ", '" . zen_db_input($name)
                . "', " . $rating . ", NOW(), " . $status . ")");
            $reviewsId = (int)$db->insert_ID();
            $db->Execute("INSERT INTO " . TABLE_REVIEWS_DESCRIPTION
                . " (reviews_id, languages_id, reviews_text) VALUES (" . $reviewsId . ", " . $lang
                . ", '" . zen_db_input($text) . "')");
        }
        if (self::tableExists('zenx_review_ext')) {
            $ipHash = hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? '') . '|' . self::secret());
            $photoJson = $photos !== [] ? json_encode($photos) : null;
            $db->Execute("INSERT INTO " . self::extTable()
                . " (reviews_id, title, recommend, verified, orders_id, customer_email, photos, source, ip_hash, date_added, date_updated)"
                . " VALUES (" . $reviewsId . ", '" . zen_db_input($title) . "', "
                . ($recommend === null ? 'NULL' : $recommend) . ", " . $verified . ", " . $ordersId
                . ", '" . zen_db_input($email) . "', " . ($photoJson === null ? 'NULL' : "'" . zen_db_input($photoJson) . "'")
                . ", '" . ($tokenData ? 'request' : 'storefront') . "', '" . $ipHash . "', NOW(), NOW())"
                . " ON DUPLICATE KEY UPDATE title = VALUES(title), recommend = VALUES(recommend),"
                . " verified = GREATEST(verified, VALUES(verified)), orders_id = VALUES(orders_id),"
                . " customer_email = VALUES(customer_email),"
                . ($photoJson !== null ? " photos = VALUES(photos)," : "")
                . " date_updated = NOW()");
        }
        if ($ordersId > 0 && self::tableExists('zenx_review_requests')) {
            $db->Execute("UPDATE " . self::table('zenx_review_requests')
                . " SET status = 'completed', completed_at = NOW() WHERE orders_id = " . $ordersId
                . " AND products_id = " . $productsId);
        }
        self::notifyAdmin($reviewsId, $productsId, $name, $rating, $status);
        return ['ok' => true, 'reviews_id' => $reviewsId, 'status' => $status,
            'message' => $status === 1
                ? 'Thank you! Your review is live.'
                : 'Thank you! Your review was received and will show after a quick check.'];
    }

    private static function notifyAdmin(int $reviewsId, int $productsId, string $name, int $rating, int $status): void
    {
        if (!self::flag('ZENX_REVIEWS_NOTIFY_ADMIN', true)) return;
        if (defined('SEND_EMAILS') && SEND_EMAILS !== 'true') return;
        $to = trim(self::setting('ZENX_REVIEWS_ADMIN_EMAIL'));
        if ($to === '') $to = self::setting('STORE_OWNER_EMAIL_ADDRESS');
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !function_exists('zen_mail')) return;
        $product = function_exists('zen_get_products_name') ? zen_get_products_name($productsId) : ('Product ' . $productsId);
        $body = "A new " . $rating . "-star review from " . $name . " for " . $product . ".\n"
            . ($status === 1 ? "It is live now." : "It is waiting in Customers > zenX Reviews > Pending.") . "\n";
        $html = ['EMAIL_MESSAGE_HTML' => self::brandedEmailHtml(
            'New product review — ' . $rating . ' stars', explode("\n", trim($body)),
            [['name' => (string)$product, 'qty' => $rating . ' stars']])];
        @zen_mail(self::setting('STORE_NAME', 'Store'), $to, 'New product review (' . $rating . ' stars): ' . $product,
            $body, self::setting('STORE_NAME', 'Store'), self::setting('EMAIL_FROM', $to), $html, 'zenx_reviews');
    }

    public static function helpful(int $reviewsId): array
    {
        $db = self::db();
        if (!self::tableExists('zenx_review_helpful')) return ['ok' => false, 'count' => 0];
        $customersId = isset($_SESSION['customer_id']) ? (int)$_SESSION['customer_id'] : 0;
        $voter = $customersId > 0 ? 'c' . $customersId
            : 'i' . hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? '') . '|' . (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $db->Execute("INSERT IGNORE INTO " . self::table('zenx_review_helpful')
            . " (reviews_id, voter_key, date_added) VALUES (" . $reviewsId . ", '" . zen_db_input($voter) . "', NOW())");
        $added = $db->affectedRows() > 0;
        if ($added && self::tableExists('zenx_review_ext')) {
            $db->Execute("INSERT INTO " . self::extTable() . " (reviews_id, helpful_count, date_added) VALUES ("
                . $reviewsId . ", 1, NOW()) ON DUPLICATE KEY UPDATE helpful_count = helpful_count + 1");
        }
        $count = 0;
        $r = $db->Execute("SELECT COUNT(*) AS c FROM " . self::table('zenx_review_helpful') . " WHERE reviews_id = " . $reviewsId);
        if ($r && !$r->EOF) $count = (int)$r->fields['c'];
        return ['ok' => true, 'count' => $count, 'already' => !$added];
    }

    public static function report(int $reviewsId, string $reason): array
    {
        $db = self::db();
        if (!self::tableExists('zenx_review_reports')) return ['ok' => false];
        $customersId = isset($_SESSION['customer_id']) ? (int)$_SESSION['customer_id'] : 0;
        $reporter = $customersId > 0 ? 'c' . $customersId
            : 'i' . hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? '') . '|' . (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $db->Execute("INSERT IGNORE INTO " . self::table('zenx_review_reports')
            . " (reviews_id, reporter_key, reason, status, date_added) VALUES (" . $reviewsId . ", '"
            . zen_db_input($reporter) . "', '" . zen_db_input(substr(trim(strip_tags($reason)), 0, 255)) . "', 'open', NOW())");
        if ($db->affectedRows() > 0 && self::tableExists('zenx_review_ext')) {
            $db->Execute("INSERT INTO " . self::extTable() . " (reviews_id, reported_count, date_added) VALUES ("
                . $reviewsId . ", 1, NOW()) ON DUPLICATE KEY UPDATE reported_count = reported_count + 1");
        }
        return ['ok' => true];
    }

    // ---- ask (request emails) ------------------------------------------

    public static function googleLink(): string
    {
        $link = trim(self::setting('ZENX_REVIEWS_GOOGLE_LINK'));
        if ($link === '') {
            // Optional fallback: another plugin/theme setting that holds
            // the Google link. Key name is itself a setting (blank = none);
            // the package default names the zenX template key for shops
            // that already store it there.
            $fallbackKey = trim(self::setting('ZENX_REVIEWS_GOOGLE_LINK_FALLBACK_KEY', 'ZENX_TPL_GREVIEWS_URL'));
            if ($fallbackKey !== '') $link = trim(self::setting($fallbackKey));
            if ($link === '' && $fallbackKey !== 'JNS_TPL_GREVIEWS_URL') $link = trim(self::setting('JNS_TPL_GREVIEWS_URL'));
        }
        return $link;
    }
    public static function optOut(string $email): void
    {
        if (!self::tableExists('zenx_review_optouts')) return;
        self::db()->Execute("INSERT IGNORE INTO " . self::table('zenx_review_optouts')
            . " (email_hash, date_added) VALUES ('" . hash('sha256', strtolower(trim($email))) . "', NOW())");
    }
    public static function isOptedOut(string $email): bool
    {
        if (!self::tableExists('zenx_review_optouts')) return false;
        $r = self::db()->Execute("SELECT email_hash FROM " . self::table('zenx_review_optouts')
            . " WHERE email_hash = '" . hash('sha256', strtolower(trim($email))) . "' LIMIT 1");
        return $r && !$r->EOF;
    }

    /** Orders/products due a review request. Preview only; sends nothing. */
    public static function dueRequests(int $limit = 200): array
    {
        $db = self::db();
        $statuses = array_filter(array_map('intval', explode(',', self::setting('ZENX_REVIEWS_ASK_STATUSES', '3,5,6'))));
        if ($statuses === []) $statuses = [3];
        $delay = max(0, (int)self::setting('ZENX_REVIEWS_ASK_DELAY_DAYS', '7'));
        $lookback = max($delay + 1, (int)self::setting('ZENX_REVIEWS_ASK_LOOKBACK_DAYS', '90'));
        $sql = "SELECT o.orders_id, o.customers_id, o.customers_name, o.customers_email_address,"
            . " o.date_purchased, op.products_id, op.products_name"
            . " FROM " . TABLE_ORDERS . " o JOIN " . TABLE_ORDERS_PRODUCTS . " op ON op.orders_id = o.orders_id"
            . " WHERE o.orders_status IN (" . implode(',', $statuses) . ")"
            . " AND o.date_purchased <= DATE_SUB(NOW(), INTERVAL " . $delay . " DAY)"
            . " AND o.date_purchased >= DATE_SUB(NOW(), INTERVAL " . $lookback . " DAY)"
            . " AND o.customers_email_address <> ''"
            . " ORDER BY o.date_purchased ASC LIMIT " . max(1, min(1000, $limit * 3));
        $due = [];
        $seen = [];
        $r = $db->Execute($sql);
        while ($r && !$r->EOF && count($due) < $limit) {
            $row = $r->fields;
            $key = (int)$row['orders_id'] . '-' . (int)$row['products_id'];
            $r->MoveNext();
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $email = strtolower(trim((string)$row['customers_email_address']));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || self::isOptedOut($email)) continue;
            // Already reviewed this product?
            if (self::tableExists('zenx_review_ext')) {
                $chk = $db->Execute("SELECT r.reviews_id FROM " . TABLE_REVIEWS . " r"
                    . " LEFT JOIN " . self::extTable() . " x ON x.reviews_id = r.reviews_id"
                    . " WHERE r.products_id = " . (int)$row['products_id']
                    . " AND (r.customers_id = " . (int)$row['customers_id']
                    . " OR x.customer_email = '" . zen_db_input($email) . "') LIMIT 1");
                if ($chk && !$chk->EOF) continue;
            }
            // Already asked?
            if (self::tableExists('zenx_review_requests')) {
                $chk = $db->Execute("SELECT id, status, sent_at, reminded_at FROM " . self::table('zenx_review_requests')
                    . " WHERE orders_id = " . (int)$row['orders_id'] . " AND products_id = " . (int)$row['products_id'] . " LIMIT 1");
                if ($chk && !$chk->EOF) {
                    $row['request_status'] = $chk->fields['status'];
                    $row['sent_at'] = $chk->fields['sent_at'];
                    $row['reminded_at'] = $chk->fields['reminded_at'];
                    $reminderDays = max(1, (int)self::setting('ZENX_REVIEWS_ASK_REMINDER_DAYS', '7'));
                    $isReminder = $chk->fields['status'] === 'sent' && empty($chk->fields['reminded_at'])
                        && strtotime((string)$chk->fields['sent_at']) <= time() - $reminderDays * 86400;
                    if (!$isReminder) continue;
                    $row['kind'] = 'reminder';
                } else {
                    $row['kind'] = 'first';
                }
            } else {
                $row['kind'] = 'first';
            }
            $row['email'] = $email;
            $due[] = $row;
        }
        return $due;
    }

    /**
     * Send due request/reminder emails. Returns counts. Sends nothing
     * unless ZENX_REVIEWS_ASK_ENABLED is true (or $force for a manual
     * admin run) and store email is on. $dryRun counts only.
     */
    public static function runRequests(bool $dryRun = false, bool $force = false): array
    {
        $due = self::dueRequests();
        $result = ['due' => count($due), 'sent' => 0, 'reminders' => 0, 'skipped' => 0, 'dry_run' => $dryRun];
        if ($dryRun) return $result;
        if (!$force && !self::flag('ZENX_REVIEWS_ASK_ENABLED', false)) {
            $result['skipped'] = count($due);
            return $result;
        }
        if (defined('SEND_EMAILS') && SEND_EMAILS !== 'true') {
            $result['skipped'] = count($due);
            return $result;
        }
        $db = self::db();
        $store = self::setting('STORE_NAME', 'Our Store');
        $from = self::setting('EMAIL_FROM', self::setting('STORE_OWNER_EMAIL_ADDRESS'));
        $google = self::googleLink();
        foreach ($due as $row) {
            $token = self::makeToken((int)$row['orders_id'], (int)$row['products_id'], $row['email']);
            $link = self::writeUrl((int)$row['products_id'], $token);
            $optOut = zen_href_link('zenx_reviews', 'zr_action=optout&token=' . urlencode($token));
            $first = trim(explode(' ', trim((string)$row['customers_name']))[0]);
            $askVars = ['{first_name}' => ($first !== '' ? $first : 'there'), '{store_name}' => $store,
                        '{product_name}' => (string)$row['products_name'], '{review_link}' => $link];
            $body = self::wording('ZENX_REVIEWS_ASK_BODY',
                "Hi {first_name},\n\nThanks for your order from {store_name}. How did the {product_name} work out?\n\nA quick review helps other shoppers and helps us stock the right products:\n{review_link}\n",
                $askVars);
            if ($google !== '') {
                $body .= "\nPrefer Google? You can also review us there:\n" . $google . "\n";
            }
            $body .= "\nNo pressure either way — honest reviews, good or bad, are welcome.\n\n"
                . "Thanks,\n" . $store . "\n\n"
                . "Don't want review requests? Opt out here: " . $optOut . "\n";
            $subject = self::wording(
                $row['kind'] === 'reminder' ? 'ZENX_REVIEWS_ASK_SUBJECT_REMINDER' : 'ZENX_REVIEWS_ASK_SUBJECT',
                $row['kind'] === 'reminder' ? 'Quick reminder: How did your {product_name} work out?' : 'How did your {product_name} work out?',
                $askVars);
            $paras = ['Hi ' . ($first !== '' ? $first : 'there') . ',',
                'Thanks for your order from ' . $store . '. How did the ' . $row['products_name'] . ' work out?',
                'A quick review helps other shoppers and helps us stock the right products.'];
            if ($google !== '') $paras[] = 'Prefer Google? You can also review us there: ' . $google;
            $paras[] = 'No pressure either way — honest reviews, good or bad, are welcome.';
            $paras[] = "Don't want review requests? Opt out here: " . $optOut;
            $html = ['EMAIL_MESSAGE_HTML' => self::brandedEmailHtml(
                'How did your ' . $row['products_name'] . ' work out?', $paras,
                [['name' => (string)$row['products_name'], 'qty' => '1']],
                ['Write a review' => $link])];
            $sent = false;
            if (function_exists('zen_mail')) {
                $sent = (bool)@zen_mail((string)$row['customers_name'], $row['email'], $subject, $body,
                    $store, $from, $html, 'zenx_reviews');
            }
            if (!$sent) { $result['skipped']++; continue; }
            if (self::tableExists('zenx_review_requests')) {
                if ($row['kind'] === 'reminder') {
                    $db->Execute("UPDATE " . self::table('zenx_review_requests')
                        . " SET reminded_at = NOW() WHERE orders_id = " . (int)$row['orders_id']
                        . " AND products_id = " . (int)$row['products_id']);
                    $result['reminders']++;
                } else {
                    $db->Execute("INSERT INTO " . self::table('zenx_review_requests')
                        . " (orders_id, products_id, customers_id, customer_email, status, sent_at, date_added)"
                        . " VALUES (" . (int)$row['orders_id'] . ", " . (int)$row['products_id'] . ", "
                        . (int)$row['customers_id'] . ", '" . zen_db_input($row['email']) . "', 'sent', NOW(), NOW())"
                        . " ON DUPLICATE KEY UPDATE status = 'sent', sent_at = NOW()");
                    $result['sent']++;
                }
            }
        }
        return $result;
    }

    /* ---- Branded customer email/form header (shared zenX design) ----
     * Light background, store name/address/phone at left, logo or navy
     * title banner at right, navy #173f63 headings and product table.
     * Store-neutral: every value comes from store constants/settings.
     * The store email template shell already carries the identity/logo
     * header above zen_mail() messages, so those fragments start at the
     * navy title (no duplicate header); direct mail and print slips
     * pass $withLogo = true for the full header. */
    public static function brandedStoreInfo(): array
    {
        $name = defined('STORE_NAME') && trim((string)STORE_NAME) !== ''
            ? trim((string)STORE_NAME) : 'Store';
        $phone = '';
        foreach (['STORE_PHONE', 'STORE_TELEPHONE_CUSTSERVICE', 'STORE_TELEPHONE_CUST_SERVICE'] as $const) {
            if (defined($const) && trim((string)constant($const)) !== '') {
                $phone = trim((string)constant($const));
                break;
            }
        }
        $address = [];
        if (defined('STORE_NAME_ADDRESS')) {
            $raw = str_replace(['<br>', '<br/>', '<br />'], "\n", (string)STORE_NAME_ADDRESS);
            foreach (preg_split('/\R/', strip_tags($raw)) ?: [] as $line) {
                $line = trim($line);
                if ($line === '') continue;
                // Drop the store-name line and any phone-only line; both
                // are shown separately in the header.
                if ($address === [] && !preg_match('/\d/', $line)) continue;
                if ($phone !== '' && preg_replace('/\D+/', '', $line) === preg_replace('/\D+/', '', $phone)) continue;
                if (preg_match('/^[\d\s()+\-.]+$/', $line) && strlen(preg_replace('/\D+/', '', $line)) >= 7) {
                    if ($phone === '') $phone = $line;
                    continue;
                }
                $address[] = $line;
            }
        }
        return ['name' => $name, 'address' => $address, 'phone' => $phone];
    }

    public static function brandedLogoUrl(): string
    {
        $base = '';
        foreach (['HTTPS_CATALOG_SERVER', 'HTTP_CATALOG_SERVER', 'HTTPS_SERVER', 'HTTP_SERVER'] as $const) {
            if (defined($const) && trim((string)constant($const)) !== '') {
                $base = rtrim(trim((string)constant($const)), '/');
                break;
            }
        }
        if ($base === '') return '';
        $catalog = defined('DIR_WS_CATALOG') ? (string)DIR_WS_CATALOG : '/';
        $file = defined('EMAIL_LOGO_FILENAME') && trim((string)EMAIL_LOGO_FILENAME) !== ''
            ? trim((string)EMAIL_LOGO_FILENAME) : 'header.jpg';
        $prefix = trim($catalog, '/');
        return $base . '/' . ($prefix !== '' ? $prefix . '/' : '') . 'email/' . $file;
    }

    public static function brandedHeaderHtml(string $title, bool $withLogo = false): string
    {
        $info = self::brandedStoreInfo();
        $e = static function ($v): string {
            return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        };
        $left = '<div style="font-size:20px;font-weight:bold;color:#173f63;line-height:1.2">'
            . $e($info['name']) . '</div>';
        foreach ($info['address'] as $line) {
            $left .= '<div style="font-size:12px;color:#555555;line-height:1.45">' . $e($line) . '</div>';
        }
        if ($info['phone'] !== '') {
            $left .= '<div style="font-size:12px;color:#555555;line-height:1.45">' . $e($info['phone']) . '</div>';
        }
        $logo = $withLogo ? self::brandedLogoUrl() : '';
        if ($logo !== '') {
            $right = '<img src="' . $e($logo) . '" alt="' . $e($info['name'])
                . '" style="max-width:220px;max-height:64px;border:0">';
        } else {
            $right = '<div style="display:inline-block;background:#173f63;color:#ffffff;'
                . 'font-size:13px;font-weight:bold;letter-spacing:1px;padding:8px 14px;border-radius:4px">'
                . $e(strtoupper($title)) . '</div>';
        }
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" '
            . 'style="border-collapse:collapse;background:#ffffff"><tr>'
            . '<td align="left" valign="top" style="font-family:Arial,Helvetica,sans-serif;padding:0 12px 10px 0">'
            . $left . '</td>'
            . '<td align="right" valign="top" style="font-family:Arial,Helvetica,sans-serif;padding:0 0 10px 0">'
            . $right . '</td></tr></table>'
            . '<div style="border-top:3px solid #173f63;margin:0 0 16px 0"></div>';
    }

    /**
     * Branded HTML body. $paragraphs: plain-text paragraphs (URLs are
     * linkified). $items: rows with name/model/qty/amount keys (model and
     * amount columns appear only when a row carries them). $links:
     * label => URL navy buttons.
     */
    public static function brandedEmailHtml(string $title, array $paragraphs, array $items = [], array $links = [], bool $withLogo = false): string
    {
        $e = static function ($v): string {
            return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        };
        $html = '<div style="font-family:Arial,Helvetica,sans-serif;color:#222222;'
            . 'background:#ffffff;max-width:680px;margin:0 auto;padding:8px 4px">'
            . ($withLogo ? self::brandedHeaderHtml($title, true) : '')
            . '<h2 style="font-size:18px;color:#173f63;margin:0 0 12px 0">' . $e($title) . '</h2>';
        foreach ($paragraphs as $para) {
            $para = trim((string)$para);
            if ($para === '') continue;
            $safe = nl2br($e($para));
            $safe = preg_replace_callback('#https?://[^\s<]+#', static function ($m) {
                $url = rtrim($m[0], '.,)');
                return '<a href="' . $url . '" style="color:#173f63">' . $url . '</a>'
                    . substr($m[0], strlen($url));
            }, $safe);
            $html .= '<p style="font-size:14px;line-height:1.55;margin:0 0 12px 0">' . $safe . '</p>';
        }
        if ($items !== []) {
            $hasModel = false;
            $hasAmount = false;
            foreach ($items as $it) {
                if (trim((string)($it['model'] ?? '')) !== '') $hasModel = true;
                if (trim((string)($it['amount'] ?? '')) !== '') $hasAmount = true;
            }
            $th = 'background:#173f63;color:#ffffff;font-size:12px;text-align:left;padding:8px 10px';
            $html .= '<table width="100%" cellpadding="0" cellspacing="0" '
                . 'style="border-collapse:collapse;border:1px solid #d7e0ea;margin:4px 0 16px 0"><tr>'
                . '<th style="' . $th . '">Item</th>'
                . ($hasModel ? '<th style="' . $th . '">Model</th>' : '')
                . '<th style="' . $th . ';text-align:right">Qty</th>'
                . ($hasAmount ? '<th style="' . $th . ';text-align:right">Amount</th>' : '')
                . '</tr>';
            $i = 0;
            foreach ($items as $it) {
                $bg = ($i++ % 2 === 1) ? 'background:#f2f6fa;' : '';
                $td = $bg . 'font-size:13px;padding:8px 10px;border-top:1px solid #d7e0ea;vertical-align:top';
                $html .= '<tr><td style="' . $td . '">' . $e($it['name'] ?? '') . '</td>'
                    . ($hasModel ? '<td style="' . $td . '">' . $e($it['model'] ?? '') . '</td>' : '')
                    . '<td style="' . $td . ';text-align:right">' . $e($it['qty'] ?? '') . '</td>'
                    . ($hasAmount ? '<td style="' . $td . ';text-align:right">' . $e($it['amount'] ?? '') . '</td>' : '')
                    . '</tr>';
            }
            $html .= '</table>';
        }
        foreach ($links as $label => $url) {
            if (trim((string)$url) === '') continue;
            $html .= '<p style="margin:0 0 12px 0"><a href="' . $e($url) . '" '
                . 'style="display:inline-block;background:#173f63;color:#ffffff;text-decoration:none;'
                . 'font-size:14px;font-weight:bold;padding:10px 18px;border-radius:4px">'
                . $e($label) . '</a></p>';
        }
        $info = self::brandedStoreInfo();
        $html .= '<div style="border-top:1px solid #d7e0ea;margin-top:18px;padding-top:10px;'
            . 'font-size:12px;color:#666666">Thank you,<br>' . $e($info['name'])
            . ($info['phone'] !== '' ? ' &middot; ' . $e($info['phone']) : '')
            . '</div></div>';
        return $html;
    }

}
