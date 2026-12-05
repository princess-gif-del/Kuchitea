<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

Artisan::command('kuchitea:reset-owner', function () {
    $updated = DB::table('users')
        ->where('email', 'owner@kuchitea.cafe')
        ->update([
            'password_hash' => Hash::make('Owner@123'),
        ]);

    $this->info($updated ? 'Owner password reset successfully!' : 'Owner account not found.');
});

Artisan::command('kuchitea:check-owner', function () {
    $user = DB::table('users')
        ->where('email', 'owner@kuchitea.cafe')
        ->first();

    if (!$user) {
        $this->error('Owner account not found.');
        return;
    }

    $this->info('Account found: YES');
    $this->info('Password matches: ' . (
        Hash::check('Owner@123', $user->password_hash) ? 'YES' : 'NO'
    ));
    $this->info('Role: ' . $user->role);
});

Artisan::command('kuchitea:check-legacy-owner', function () {
    require_once base_path('app/LegacySite/includes/bootstrap.php');

    $database = q('SELECT DATABASE() AS db')->fetch();
    $user = q(
        'SELECT email, role, password_hash FROM users WHERE email = ?',
        ['owner@kuchitea.cafe']
    )->fetch();

    $this->info('Legacy database: ' . ($database['db'] ?? 'NOT FOUND'));

    if (!$user) {
        $this->error('Owner account: NOT FOUND');
        return;
    }

    $this->info('Owner account: FOUND');
    $this->info('Role: ' . $user['role']);
    $this->info(
        'Password matches: ' .
        (password_verify('Owner@123', $user['password_hash']) ? 'YES' : 'NO')
    );
});
