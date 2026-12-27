<?php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

require __DIR__.'/vendor/autoload.php';
require __DIR__.'/TicketCategory.php';
require __DIR__.'/AiMemo.php';
require __DIR__.'/SuggestCategory.php';

return Application::configure(basePath: __DIR__)
    ->withRouting(using: static function () { require __DIR__.'/routes.php'; })
    ->withMiddleware(static function (Middleware $middleware) {})
    ->withExceptions(static function (Exceptions $exceptions) {})
    ->create();
