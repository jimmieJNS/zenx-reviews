<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
$define = [
    'NAVBAR_TITLE' => 'Reviews',
    'HEADING_TITLE' => 'Customer Reviews',
];
return $define;
