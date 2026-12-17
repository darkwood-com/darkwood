<?php

declare(strict_types=1);

use App\Kernel;

$directory = dirname(__DIR__) . '/var/fixture';
chdir(dirname(__DIR__, 2) . '/darkwood-portal');
require 'vendor/autoload.php';
foreach (simplexml_load_file('tools/phpunit/phpunit.xml')->php->env as $entry) {
    $_SERVER[(string) $entry['name']] = $_ENV[(string) $entry['name']] = (string) $entry['value'];
}
$_SERVER['DATABASE_URL'] = $_ENV['DATABASE_URL'] = 'sqlite:///' . $directory . '/api.sqlite';
$_SERVER['HTTP_HOST'] = 'api.darkwood.localhost';
$_SERVER['HTTP_ACCEPT'] = 'application/json';
$_SERVER['HTTPS'] = 'on';
foreach (['JWT_SECRET_KEY', 'JWT_PUBLIC_KEY', 'JWT_PASSPHRASE'] as $name) {
    $_ENV[$name] = $_SERVER[$name] = 'disabled';
}
unset($_SERVER['HTTP_AUTHORIZATION'],$_SERVER['HTTP_COOKIE']);
$kernel = new class('test', false) extends Kernel {
    public function getProjectDir(): string
    {
        return getcwd();
    }

    public function getCacheDir(): string
    {
        return dirname(__DIR__) . '/var/fixture/container';
    }

    public function getLogDir(): string
    {
        return dirname(__DIR__) . '/var/fixture/log';
    }
};

return $kernel;
