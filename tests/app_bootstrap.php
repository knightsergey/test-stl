<?php

require __DIR__ . '/../vendor/autoload.php';

if (!defined('APP_SQLITE')) {
    define('APP_SQLITE', __DIR__ . '/../data/test.sqlite');
}

require __DIR__ . '/../lib/bootstrap.php';
