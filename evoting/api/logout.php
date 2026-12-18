<?php
/**
 * Logout: POST only with a CSRF token.
 */
declare(strict_types=1);
require_once __DIR__ . '/../src/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    redirect_to('../index.php');
}
csrf_verify(false);

logout_current_user();
session_start();
session_regenerate_id(true);
flash_set('success', 'You have been signed out.');
redirect_to('../index.php');
