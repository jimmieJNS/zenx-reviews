<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
if (!defined('FILENAME_ZENX_REVIEWS')) define('FILENAME_ZENX_REVIEWS', 'zenx_reviews');
if (!defined('TABLE_ZENX_REVIEW_EXT')) define('TABLE_ZENX_REVIEW_EXT', DB_PREFIX . 'zenx_review_ext');
if (!defined('TABLE_ZENX_REVIEW_HELPFUL')) define('TABLE_ZENX_REVIEW_HELPFUL', DB_PREFIX . 'zenx_review_helpful');
if (!defined('TABLE_ZENX_REVIEW_REPORTS')) define('TABLE_ZENX_REVIEW_REPORTS', DB_PREFIX . 'zenx_review_reports');
if (!defined('TABLE_ZENX_REVIEW_REQUESTS')) define('TABLE_ZENX_REVIEW_REQUESTS', DB_PREFIX . 'zenx_review_requests');
if (!defined('TABLE_ZENX_REVIEW_OPTOUTS')) define('TABLE_ZENX_REVIEW_OPTOUTS', DB_PREFIX . 'zenx_review_optouts');
