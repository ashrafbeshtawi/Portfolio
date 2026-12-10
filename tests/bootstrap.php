<?php

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Filesystem\Filesystem;

require dirname(__DIR__).'/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}

// Login throttling keeps failed attempts in the filesystem cache pool for 15
// minutes, and a successful login does not reset them. Start every run with an
// empty pool so failed logins of earlier runs cannot lock the suite out.
$kernel = new Kernel($_SERVER['APP_ENV'], (bool) $_SERVER['APP_DEBUG']);
(new Filesystem())->remove(($kernel->getShareDir() ?? $kernel->getCacheDir()).'/pools');
unset($kernel);
