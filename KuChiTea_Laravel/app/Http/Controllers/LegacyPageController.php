<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Temporary compatibility controller for the migration.
 * Every public page is now entered through Laravel's router, while the original
 * PHP page markup, business rules, scripts and form behavior remain unchanged.
 */
class LegacyPageController
{
    private const ROUTES = [
        '' => 'index.php',
        'index.php' => 'index.php',
        'menu.php' => 'menu.php',
        'login.php' => 'login.php',
        'logout.php' => 'logout.php',
        'register.php' => 'register.php',
        'account.php' => 'account.php',
        'checkout.php' => 'checkout.php',
        'order.php' => 'order.php',
        'track.php' => 'track.php',
        'verify.php' => 'verify.php',
        'admin' => 'admin/index.php',
        'admin/index.php' => 'admin/index.php',
        'admin/login.php' => 'admin/login.php',
        'admin/logout.php' => 'admin/logout.php',
        'admin/branches.php' => 'admin/branches.php',
        'admin/products.php' => 'admin/products.php',
        'admin/promos.php' => 'admin/promos.php',
        'admin/reports.php' => 'admin/reports.php',
        'admin/users.php' => 'admin/users.php',
        'admin/identity.php' => 'admin/identity.php',
        'admin/logs.php' => 'admin/logs.php',
        'admin/verify.php' => 'admin/verify.php',
        'admin/face.php' => 'admin/face.php',
        'staff' => 'staff/index.php',
        'staff/index.php' => 'staff/index.php',
        'staff/login.php' => 'staff/login.php',
        'staff/logout.php' => 'staff/logout.php',
        'staff/verify.php' => 'staff/verify.php',
        'staff/face.php' => 'staff/face.php',
        'api/coupon.php' => 'api/coupon.php',
        'api/face_login.php' => 'api/face_login.php',
        'api/idv.php' => 'api/idv.php',
        'api/order_status.php' => 'api/order_status.php',
        'api/order_wait.php' => 'api/order_wait.php',
    ];

    public function show(Request $request, ?string $path = null): Response
    {
        $key = ltrim((string) $path, '/');
        $relative = self::ROUTES[$key] ?? null;

        if ($relative === null) {
            throw new NotFoundHttpException();
        }

        $base = realpath(app_path('LegacySite'));
        $file = realpath(app_path('LegacySite/'.$relative));
        if (!$base || !$file || !str_starts_with($file, $base.DIRECTORY_SEPARATOR) || !is_file($file)) {
            throw new NotFoundHttpException();
        }

        // Legacy helpers rely on BASE_URL being empty because Laravel serves from /public.
        if (!defined('BASE_URL')) {
            define('BASE_URL', '');
        }

        ob_start();
        require $file;
        $html = (string) ob_get_clean();

        return response($html, 200)->header('Content-Type', 'text/html; charset=UTF-8');
    }
}
