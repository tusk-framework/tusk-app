<?php

use Tusk\Config\Env;
use Tusk\Foundation\Application;

$envPath = dirname(__DIR__).'/.env';
if (is_file($envPath)) {
    Env::load($envPath);
}

return Application::configure(dirname(__DIR__))
    ->withRouting(web: 'routes/web.php')
    ->withProviders(['bootstrap/providers.php'])
    ->create();
