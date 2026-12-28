<?php
declare(strict_types=1);

require_once __DIR__ . '/../support/DbFixtures.php';
require_once __DIR__ . '/../support/HttpClient.php';

// Always start PHPUnit with a fresh isolated test database.
TestDatabase::reset();
TestDatabase::seed();
