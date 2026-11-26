<?php

/*
| App-specific settings read from .env.
|
| env() may only be called inside config files: once `php artisan
| config:cache` has run (as it should in production), env() everywhere else
| returns null. Code reads these with config('laundry.…') instead.
*/

return [

    // Database client programs used by backup:run and backup:restore.
    'backup' => [
        'mysqldump_path' => env('MYSQLDUMP_PATH', 'mysqldump'),
        'mysql_path' => env('MYSQL_PATH', 'mysql'),
    ],

    // The first Admin account, created by AdminUserSeeder.
    'seed_admin' => [
        'email' => env('ADMIN_SEED_EMAIL', 'admin@laundry.test'),
        'password' => env('ADMIN_SEED_PASSWORD'),
        // users.phone is required; replace the placeholder with the
        // admin's real number on their profile.
        'phone' => env('ADMIN_SEED_PHONE', '900000000'),
    ],

];
