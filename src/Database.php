<?php
declare(strict_types=1);

/**
 * Runtime configuration is supplied through environment variables.
 * Use a dedicated database account with only necessary privileges.
 */
function openDatabase(): mysqli
{
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $name = getenv('DEMO_DB_NAME');
    $user = getenv('DEMO_DB_USER');
    $pass = getenv('DEMO_DB_PASSWORD');
    if ($name === false || $name === '' || $user === false || $user === '' || $pass === false) {
        throw new RuntimeException('Set DEMO_DB_NAME, DEMO_DB_USER and DEMO_DB_PASSWORD.');
    }

    $db = new mysqli(getenv('DEMO_DB_HOST') ?: '127.0.0.1', $user, $pass, $name);
    $db->set_charset('utf8mb4');
    return $db;
}
