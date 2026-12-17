<?php

// PHPUnit's XML environment values do not reliably override all externally
// supplied process variables. Prevent tests from connecting to a real database.
foreach (['DB_URL', 'DATABASE_URL'] as $key) {
    putenv($key);
    unset($_ENV[$key], $_SERVER[$key]);
}
foreach (['APP_ENV' => 'testing', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('a', 32)), 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'MAIL_MAILER' => 'array'] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

require __DIR__.'/../vendor/autoload.php';
