<?php

if (file_exists(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}

define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_PORT', (int) (getenv('DB_PORT') ?: 3306));
define('DB_USER', getenv('DB_USERNAME') ?: 'root');
define('DB_PASS', getenv('DB_PASSWORD') ?: '');
define('DB_NAME', getenv('DB_NAME') ?: 'smart_currency');

define('APP_BASE_URL', rtrim(getenv('APP_BASE_URL') ?: '', '/'));
define('MAIL_FROM', getenv('MAIL_FROM') ?: '');

date_default_timezone_set("Asia/Amman");

const CURRENCIES = [
    "USD" => ["US Dollar", "🇺🇸"],
    "EUR" => ["Euro", "🇪🇺"],
    "GBP" => ["British Pound", "🇬🇧"],
    "JPY" => ["Japanese Yen", "🇯🇵"],
    "CAD" => ["Canadian Dollar", "🇨🇦"],
    "JOD" => ["Jordanian Dinar", "🇯🇴"],
];