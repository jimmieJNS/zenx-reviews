<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Reviews storefront page: write a review (optionally via a signed
 * ask-link token), latest reviews landing, helpful/report JSON,
 * listing-card ratings JSON, widget HTML, and request opt-out.
 */
if (!class_exists('ZenxReviewsManager')) {
    require_once dirname(__DIR__, 3) . '/classes/ZenxReviewsManager.php';
}
$zr_action = isset($_GET['zr_action']) ? (string)$_GET['zr_action'] : '';
$zr_products_id = isset($_GET['products_id']) ? (int)$_GET['products_id'] : 0;
$zr_token = isset($_GET['token']) ? (string)$_GET['token'] : '';
$zr_message = '';
$zr_error = '';
$zr_done = false;

if ($zr_action === 'ratings') {
    $ids = isset($_GET['ids']) ? explode(',', (string)$_GET['ids']) : [];
    header('Content-Type: application/json');
    echo json_encode(ZenxReviewsManager::enabled() ? ZenxReviewsManager::summaries($ids) : []);
    exit;
}
if ($zr_action === 'panel') {
    header('Content-Type: text/html; charset=UTF-8');
    echo ZenxReviewsManager::enabled() && $zr_products_id > 0
        ? ZenxReviewsManager::panelHtml($zr_products_id,
            isset($_GET['zr_sort']) ? (string)$_GET['zr_sort'] : 'newest',
            isset($_GET['zr_filter']) ? (string)$_GET['zr_filter'] : '')
        : '';
    exit;
}
if ($zr_action === 'widget') {
    header('Content-Type: text/html; charset=UTF-8');
    echo ZenxReviewsManager::enabled()
        ? ZenxReviewsManager::widgetHtml(max(1, (int)ZenxReviewsManager::setting('ZENX_REVIEWS_WIDGET_LIMIT', '6')))
        : '';
    exit;
}
if ($zr_action === 'helpful' || $zr_action === 'report') {
    header('Content-Type: application/json');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !ZenxReviewsManager::csrfOk()) {
        echo json_encode(['ok' => false]);
        exit;
    }
    $reviewsId = (int)($_POST['reviews_id'] ?? 0);
    echo json_encode($zr_action === 'helpful'
        ? ZenxReviewsManager::helpful($reviewsId)
        : ZenxReviewsManager::report($reviewsId, (string)($_POST['reason'] ?? '')));
    exit;
}
if ($zr_action === 'optout') {
    $data = $zr_token !== '' ? ZenxReviewsManager::parseToken($zr_token) : null;
    if ($data) {
        ZenxReviewsManager::optOut($data['email']);
        $zr_message = 'You are opted out of review request emails. Thanks for letting us know.';
    } else {
        $zr_error = 'That opt-out link is not valid.';
    }
    $zr_done = true;
}

$zr_token_data = $zr_token !== '' ? ZenxReviewsManager::parseToken($zr_token) : null;
if ($zr_token_data && $zr_products_id === 0) $zr_products_id = (int)$zr_token_data['products_id'];
$zr_product_name = $zr_products_id > 0 && function_exists('zen_get_products_name')
    ? zen_get_products_name($zr_products_id) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $zr_action === 'write') {
    if (!ZenxReviewsManager::csrfOk()) {
        $zr_error = 'Your session expired. Please try again.';
    } elseif (!empty($_POST['zr_website'])) {
        $zr_error = 'That review could not be posted.'; // honeypot
    } elseif (!empty($_SESSION['zenx_reviews_form_time'])
        && time() - (int)$_SESSION['zenx_reviews_form_time'] < 3) {
        $zr_error = 'That was a little too fast. Please try again.';
    } else {
        $result = ZenxReviewsManager::submit([
            'products_id' => $zr_products_id,
            'rating' => $_POST['rating'] ?? 0,
            'title' => $_POST['title'] ?? '',
            'text' => $_POST['text'] ?? '',
            'recommend' => $_POST['recommend'] ?? '',
            'name' => $_POST['name'] ?? '',
            'email' => $_POST['email'] ?? '',
            'token' => $zr_token,
        ], $_FILES);
        if ($result['ok']) {
            $zr_message = $result['message'];
            $zr_done = true;
        } else {
            $zr_error = $result['message'];
        }
    }
}
$_SESSION['zenx_reviews_form_time'] = time();

$breadcrumb->add('Reviews', zen_href_link('zenx_reviews'));
if ($zr_action === 'write' && $zr_product_name !== '') {
    $breadcrumb->add($zr_product_name, zen_href_link(zen_get_info_page($zr_products_id), 'products_id=' . $zr_products_id));
    $breadcrumb->add('Write a Review');
}
