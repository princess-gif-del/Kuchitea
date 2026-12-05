
<?php

use App\Http\Controllers\LegacyPageController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Illuminate\Support\Facades\Route;

// Original PHP application manages its own sessions and CSRF tokens.
$legacyMiddleware = [
    StartSession::class,
    ShareErrorsFromSession::class,
    ValidateCsrfToken::class,
];

Route::any('/', [LegacyPageController::class, 'show'])
    ->withoutMiddleware($legacyMiddleware);

Route::any('/{path}', [LegacyPageController::class, 'show'])
    ->where('path', '.*')
    ->withoutMiddleware($legacyMiddleware);
