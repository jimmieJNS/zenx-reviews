<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

/**
 * zenX Reviews installer (v1.0.0).
 * Reviews stay in the stock reviews tables (Structured Data remains the
 * single schema source); zenX extension tables hold title/photos/verified/
 * recommend/owner-reply/helpful/reports/requests/opt-outs.
 * Uninstall deregisters the admin page and removes settings; review data
 * and photos are retained so nothing shoppers wrote is destroyed.
 */
class ScriptedInstaller extends ScriptedInstallBase
{
    public static function settingDefs(): array
    {
        $bool = "zen_cfg_select_option(['true', 'false'], ";
        return [
            'ZENX_REVIEWS_ENABLED' => ['Reviews Enabled', 'true', 'Master switch for zenX Reviews storefront features.', $bool],
            'ZENX_REVIEWS_REQUIRE_APPROVAL' => ['Require Approval', 'true', 'New reviews wait in Pending until approved.', $bool],
            'ZENX_REVIEWS_GUEST' => ['Allow Guest Reviews', 'true', 'Guests may review with name + email (spam controls + approval still apply). Signed ask-links always work.', $bool],
            'ZENX_REVIEWS_PRIVACY_NAME' => ['First Name + Last Initial', 'true', 'Show reviewer names as e.g. "Jane D." instead of the full name.', $bool],
            'ZENX_REVIEWS_MIN_LENGTH' => ['Minimum Review Length', '20', 'Minimum characters in the review text.', null],
            'ZENX_REVIEWS_EDIT_DAYS' => ['Edit Window (days)', '30', 'One review per customer/product; it can be edited (and re-approved) inside this window.', null],
            'ZENX_REVIEWS_PHOTOS' => ['Allow Review Photos', 'true', 'Camera/upload photos on the write form (moderated with the review).', $bool],
            'ZENX_REVIEWS_MAX_PHOTOS' => ['Maximum Photos', '3', 'Maximum photos per review.', null],
            'ZENX_REVIEWS_HIDE_EMPTY' => ['Hide Empty Stars', 'true', 'Hide the star summary by the price when a product has no reviews yet.', $bool],
            'ZENX_REVIEWS_LISTING_STARS' => ['Listing Card Stars', 'true', 'Show average stars + count on category/listing cards.', $bool],
            'ZENX_REVIEWS_WIDGET' => ['Latest Reviews Widget', 'true', 'Latest approved reviews on the homepage (and any #zenxReviewsWidget placeholder). Hidden while there are none.', $bool],
            'ZENX_REVIEWS_WIDGET_HEADING' => ['Widget Heading', 'Latest Customer Reviews', 'Heading above the latest-reviews widget.', null],
            'ZENX_REVIEWS_WIDGET_LIMIT' => ['Widget Reviews Shown', '6', 'How many latest reviews the widget shows.', null],
            'ZENX_REVIEWS_NOTIFY_ADMIN' => ['Email Admin on New Review', 'true', 'Email the store when a review is submitted.', $bool],
            'ZENX_REVIEWS_ADMIN_EMAIL' => ['Admin Notification Email', '', 'Where new-review notices go. Blank = store owner email.', null],
            'ZENX_REVIEWS_SPAM_WORDS' => ['Spam Words', 'casino,viagra,crypto giveaway,seo service', 'Comma-separated words that block a submission.', null],
            'ZENX_REVIEWS_MAX_LINKS' => ['Maximum Links', '1', 'Maximum links allowed in a review before it is blocked as spam.', null],
            'ZENX_REVIEWS_MAX_PER_DAY' => ['Maximum Reviews Per Day', '5', 'Per email address, per day.', null],
            'ZENX_REVIEWS_ASK_ENABLED' => ['Send Review Request Emails', 'false', 'Post-delivery ask emails with a signed write link + Google link. Off until you turn it on; preview in the Requests tab first.', $bool],
            'ZENX_REVIEWS_ASK_DELAY_DAYS' => ['Ask After (days)', '7', 'Days after purchase before the first request.', null],
            'ZENX_REVIEWS_ASK_REMINDER_DAYS' => ['Reminder After (days)', '7', 'One reminder this many days after the first request. 0 in practice means next run; keep at least 1.', null],
            'ZENX_REVIEWS_ASK_LOOKBACK_DAYS' => ['Ask Lookback (days)', '90', 'Only ask about orders newer than this.', null],
            'ZENX_REVIEWS_ASK_STATUSES' => ['Eligible Order Status IDs', '3,5,6', 'Comma-separated order status IDs that count as delivered/completed for asking. Check Configuration > Order Status for your IDs.', null],
            'ZENX_REVIEWS_GOOGLE_LINK' => ['Google Review Link', '', 'Shown beside the store review link in ask emails and on the reviews page. Blank = use the zenX Google Reviews link if set.', null],
            'ZENX_REVIEWS_ASK_SUBJECT' => ['Ask Email Subject', '', 'Blank = default "How did your {product_name} work out?". Placeholders: {first_name} {store_name} {product_name} {review_link}.', null],
            'ZENX_REVIEWS_ASK_SUBJECT_REMINDER' => ['Ask Reminder Subject', '', 'Blank = default "Quick reminder: How did your {product_name} work out?". Same placeholders as Ask Email Subject.', null],
            'ZENX_REVIEWS_ASK_BODY' => ['Ask Email Body Opening', '', 'Blank = the general default opening (greeting, thanks, review link). Placeholders: {first_name} {store_name} {product_name} {review_link}. The Google/opt-out lines still follow.', null],
            'ZENX_REVIEWS_GOOGLE_LINK_FALLBACK_KEY' => ['Google Link Fallback Setting Key', 'ZENX_TPL_GREVIEWS_URL', 'If Google Review Link is blank, read the link from this other configuration key (e.g. a template setting). Blank = no fallback. Default: ZENX_TPL_GREVIEWS_URL', null],
            'ZENX_REVIEWS_SECRET' => ['Signed Link Secret', '', 'Auto-generated on install. Changing it invalidates outstanding ask links.', null],
        ];
    }

    /** ScriptedInstallHelpers arrived in Zen Cart 2.0.1, and
     *  addConfigurationGroup changed signature in 2.1.0:
     *  2.0.0 has neither helper (direct table writes below),
     *  2.0.1 is addConfigurationGroup(string $title, array $properties),
     *  2.1.0+ is addConfigurationGroup(array $properties).
     *  Existing group (by title) is reused on every version so
     *  upgrades never create duplicate groups. */
    private function zenxAddConfigurationGroup(array $properties): int
    {
        global $db;
        $title = (string)($properties['configuration_group_title'] ?? '');
        $existing = $db->Execute("SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP
            . " WHERE configuration_group_title = '" . $db->prepare_input($title) . "' LIMIT 1");
        if (!$existing->EOF) {
            return (int)$existing->fields['configuration_group_id'];
        }
        if (empty($properties['sort_order'])) {
            // Zen Cart 2.0.1's addConfigurationGroup() fatals (double
            // WHERE) when sort_order is empty, so always pass one:
            // the next group id, matching what core would set.
            $max = $db->Execute("SELECT MAX(configuration_group_id) AS m FROM " . TABLE_CONFIGURATION_GROUP);
            $properties['sort_order'] = (int)($max->fields['m'] ?? 0) + 1;
        }
        if (method_exists($this, 'addConfigurationGroup')) {
            $ref = new ReflectionMethod($this, 'addConfigurationGroup');
            if ($ref->getNumberOfParameters() >= 2) {
                return (int)$this->addConfigurationGroup($title, $properties);
            }
            return (int)$this->addConfigurationGroup($properties);
        }
        $data = [];
        foreach (['configuration_group_title', 'configuration_group_description',
                  'sort_order', 'visible'] as $field) {
            if (isset($properties[$field])) $data[$field] = $properties[$field];
        }
        zen_db_perform(TABLE_CONFIGURATION_GROUP, $data);
        $groupId = (int)$db->insert_ID();
        if (empty($properties['sort_order'])) {
            $db->Execute("UPDATE " . TABLE_CONFIGURATION_GROUP
                . " SET sort_order = " . $groupId
                . " WHERE configuration_group_id = " . $groupId);
        }
        return $groupId;
    }

    /** addConfigurationKey arrived in Zen Cart 2.0.1; on 2.0.0 do
     *  the same work directly (insert only when missing). */
    private function zenxAddConfigurationKey(string $key, array $properties): void
    {
        if (method_exists($this, 'addConfigurationKey')) {
            $this->addConfigurationKey($key, $properties);
            return;
        }
        global $db;
        $exists = $db->Execute("SELECT configuration_id FROM " . TABLE_CONFIGURATION
            . " WHERE configuration_key = '" . $db->prepare_input($key) . "' LIMIT 1");
        if (!$exists->EOF) return;
        $data = ['configuration_key' => $key, 'date_added' => 'now()'];
        foreach (['configuration_title', 'configuration_value', 'configuration_description',
                  'configuration_group_id', 'sort_order', 'use_function', 'set_function',
                  'val_function'] as $field) {
            if (isset($properties[$field])) $data[$field] = $properties[$field];
        }
        zen_db_perform(TABLE_CONFIGURATION, $data);
    }

    private function createTables(): void
    {
        global $db;
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        $db->Execute("CREATE TABLE IF NOT EXISTS " . $p . "zenx_review_ext (
            reviews_id int(11) NOT NULL,
            title varchar(160) NOT NULL DEFAULT '',
            recommend tinyint(1) DEFAULT NULL,
            verified tinyint(1) NOT NULL DEFAULT 0,
            orders_id int(11) NOT NULL DEFAULT 0,
            customer_email varchar(255) NOT NULL DEFAULT '',
            photos text,
            owner_reply text,
            owner_reply_date datetime DEFAULT NULL,
            helpful_count int(11) NOT NULL DEFAULT 0,
            reported_count int(11) NOT NULL DEFAULT 0,
            source varchar(32) NOT NULL DEFAULT 'storefront',
            ip_hash char(64) NOT NULL DEFAULT '',
            date_added datetime DEFAULT NULL,
            date_updated datetime DEFAULT NULL,
            PRIMARY KEY (reviews_id),
            KEY idx_email (customer_email), KEY idx_verified (verified)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        $db->Execute("CREATE TABLE IF NOT EXISTS " . $p . "zenx_review_helpful (
            id int(11) NOT NULL AUTO_INCREMENT,
            reviews_id int(11) NOT NULL DEFAULT 0,
            voter_key varchar(80) NOT NULL DEFAULT '',
            date_added datetime DEFAULT NULL,
            PRIMARY KEY (id), UNIQUE KEY idx_vote (reviews_id, voter_key)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        $db->Execute("CREATE TABLE IF NOT EXISTS " . $p . "zenx_review_reports (
            id int(11) NOT NULL AUTO_INCREMENT,
            reviews_id int(11) NOT NULL DEFAULT 0,
            reporter_key varchar(80) NOT NULL DEFAULT '',
            reason varchar(255) NOT NULL DEFAULT '',
            status varchar(16) NOT NULL DEFAULT 'open',
            date_added datetime DEFAULT NULL,
            PRIMARY KEY (id), UNIQUE KEY idx_report (reviews_id, reporter_key),
            KEY idx_status (status)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        $db->Execute("CREATE TABLE IF NOT EXISTS " . $p . "zenx_review_requests (
            id int(11) NOT NULL AUTO_INCREMENT,
            orders_id int(11) NOT NULL DEFAULT 0,
            products_id int(11) NOT NULL DEFAULT 0,
            customers_id int(11) NOT NULL DEFAULT 0,
            customer_email varchar(255) NOT NULL DEFAULT '',
            status varchar(16) NOT NULL DEFAULT 'sent',
            sent_at datetime DEFAULT NULL,
            reminded_at datetime DEFAULT NULL,
            completed_at datetime DEFAULT NULL,
            date_added datetime DEFAULT NULL,
            PRIMARY KEY (id), UNIQUE KEY idx_order_product (orders_id, products_id),
            KEY idx_status (status)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        $db->Execute("CREATE TABLE IF NOT EXISTS " . $p . "zenx_review_optouts (
            email_hash char(64) NOT NULL,
            date_added datetime DEFAULT NULL,
            PRIMARY KEY (email_hash)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        if (defined('DIR_FS_CATALOG')) {
            $dir = DIR_FS_CATALOG . 'images/zenx_reviews/';
            if (!is_dir($dir)) @mkdir($dir, 0755, true);
        }
    }

    private function installSettings(): void
    {
        global $db;
        $groupId = $this->zenxAddConfigurationGroup([
            'configuration_group_title' => 'zenX Reviews',
            'configuration_group_description' => 'Product reviews: collect, show, moderate, ask (Customers > zenX Reviews)',
            'visible' => 1,
        ]);
        $sort = 1;
        foreach (self::settingDefs() as $key => [$title, $default, $description, $setFunction]) {
            $properties = [
                'configuration_title' => $title,
                'configuration_value' => $default,
                'configuration_description' => $description,
                'configuration_group_id' => $groupId,
                'sort_order' => $sort++,
            ];
            if ($setFunction !== null) $properties['set_function'] = $setFunction;
            $this->zenxAddConfigurationKey($key, $properties);
        }
        // Generate the signed-link secret once.
        $check = $db->Execute("SELECT configuration_value FROM " . TABLE_CONFIGURATION
            . " WHERE configuration_key = 'ZENX_REVIEWS_SECRET' LIMIT 1");
        if (!$check->EOF && trim((string)$check->fields['configuration_value']) === '') {
            $db->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value = '"
                . bin2hex(random_bytes(24)) . "' WHERE configuration_key = 'ZENX_REVIEWS_SECRET'");
        }
    }

    private function registerAdminPage(): void
    {
        global $db;
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        if (function_exists('zen_register_admin_page') && function_exists('zen_page_key_exists')) {
            if (!zen_page_key_exists('zenxReviews')) {
                zen_register_admin_page('zenxReviews', 'BOX_ZENX_REVIEWS', 'FILENAME_ZENX_REVIEWS', '', 'customers', 'Y', 30);
            }
        } else {
            $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages"
                . " (page_key, language_key, main_page, page_params, menu_key, display_on_menu, sort_order)"
                . " VALUES ('zenxReviews','BOX_ZENX_REVIEWS','FILENAME_ZENX_REVIEWS','','customers','Y',30)");
        }
        $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages_to_profiles (profile_id, page_key) VALUES (1, 'zenxReviews')");
    }

    protected function executeInstall()
    {
        $this->createTables();
        $this->installSettings();
        $this->registerAdminPage();
        parent::executeInstall();
    }
    protected function executeUpgrade($oldVersion = null)
    {
        $this->createTables();
        $this->installSettings();
        $this->registerAdminPage();
        parent::executeUpgrade($oldVersion);
    }
    /** Remove this plugin's Configuration section once its keys are
     *  gone. Only deletes the group row when no configuration rows
     *  remain in it, so a shared group (e.g. the common "zenX"
     *  group) survives while another plugin still uses it. */
    private function zenxDeleteEmptyConfigurationGroup(string $title): void
    {
        global $db;
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $groupTable = defined('TABLE_CONFIGURATION_GROUP')
            ? TABLE_CONFIGURATION_GROUP : $prefix . 'configuration_group';
        $configTable = defined('TABLE_CONFIGURATION')
            ? TABLE_CONFIGURATION : $prefix . 'configuration';
        $db->Execute("DELETE FROM " . $groupTable
            . " WHERE configuration_group_title = '"
            . $db->prepare_input($title) . "'"
            . " AND NOT EXISTS (SELECT 1 FROM " . $configTable
            . " WHERE " . $configTable . ".configuration_group_id = "
            . $groupTable . ".configuration_group_id)");
    }

    /** Hide this plugin's Configuration section on uninstall while
     *  keeping its setting values for a reinstall (documented in
     *  README/INSTRUCTIONS, with purge SQL there). */
    private function zenxHideConfigurationGroup(string $title): void
    {
        global $db;
        $prefix = defined('DB_PREFIX') ? (string)DB_PREFIX : '';
        $groupTable = defined('TABLE_CONFIGURATION_GROUP')
            ? TABLE_CONFIGURATION_GROUP : $prefix . 'configuration_group';
        $db->Execute("UPDATE " . $groupTable . " SET visible = 0"
            . " WHERE configuration_group_title = '"
            . $db->prepare_input($title) . "'");
    }


    protected function executeUninstall()
    {
        global $db;
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        if (function_exists('zen_deregister_admin_pages')) {
            zen_deregister_admin_pages(['zenxReviews']);
        } else {
            $db->Execute("DELETE FROM " . $p . "admin_pages WHERE page_key = 'zenxReviews'");
        }
        $db->Execute("DELETE FROM " . $p . "admin_pages_to_profiles WHERE page_key = 'zenxReviews'");
        $configTable = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION : $p . 'configuration';
        $db->Execute("DELETE FROM " . $configTable . " WHERE configuration_key LIKE 'ZENX_REVIEWS_%'");
        // Tables, reviews and photos are retained on purpose.
        $this->zenxDeleteEmptyConfigurationGroup('zenX Reviews');
        parent::executeUninstall();
    }
}
