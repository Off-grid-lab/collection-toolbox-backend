<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;

$app = Container::getInstance();

if ($app instanceof Application) {
    $app->make(Kernel::class)->bootstrap();
    $app->make('view')->addNamespace('art', __DIR__.'/apps/art/resources/views');
}

if (! defined('LARAVEL_VERSION')) {
    define('LARAVEL_VERSION', Application::VERSION);
}
