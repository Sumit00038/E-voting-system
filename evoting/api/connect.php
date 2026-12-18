<?php
/**
 * Legacy compatibility file.
 * New code should require src/bootstrap.php directly.
 */
declare(strict_types=1);
require_once __DIR__ . '/../src/bootstrap.php';
$connect = db();
