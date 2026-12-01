<?php

function db()
{
    static $pdo = null;

    if ($pdo === null) {
        $file = defined('APP_SQLITE') ? APP_SQLITE : (__DIR__ . '/../data/app.sqlite');
        if (!file_exists($file)) {
            $hint = defined('APP_SQLITE')
                ? 'php bin/reset-test-db.php'
                : 'php bin/reset-db.php';
            throw new RuntimeException('База не создана. Запустите: ' . $hint);
        }
        $pdo = new PDO('sqlite:' . $file);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON');
    }

    return $pdo;
}
