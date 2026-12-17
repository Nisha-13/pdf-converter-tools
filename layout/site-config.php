<?php
require_once __DIR__ . '/tools-data.php';
if (!defined('SITE_TOOL_COUNT')) {
    define('SITE_TOOL_COUNT', count($pdf_tools));
}
