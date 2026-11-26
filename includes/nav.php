<?php
/**
 * Backwards-compatible include — delegates to the Soft UI app shell.
 * Prefer setting $pageTitle / $pageEyebrow then including layout_start.php.
 */
if (!isset($pageTitle)) {
    $pageTitle = 'IKWorx';
}
require __DIR__ . '/layout_start.php';
