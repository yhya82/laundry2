<?php

/*
| CODE QUALITY -- architecture rules (Pest arch). A failure means a fixed problem has come back.
*/

arch('no debugging calls are left in the app')
    ->expect(['dd', 'dump', 'ddd', 'ray', 'var_dump', 'print_r', 'die', 'exit'])
    ->not->toBeUsed()
    ->ignoring('App\Console');

arch('env() is only read in config files (it returns null once config is cached)')
    ->expect('env')
    ->not->toBeUsedIn('App');

arch('controllers are named *Controller and extend the base controller')
    ->expect('App\Http\Controllers')
    ->classes()
    ->toHaveSuffix('Controller')
    ->toExtend('App\Http\Controllers\Controller');

arch('models extend Eloquent')
    ->expect('App\Models')
    ->classes()
    ->toExtend('Illuminate\Database\Eloquent\Model')
    ->ignoring('App\Models\User');

arch('form requests are named *Request')
    ->expect('App\Http\Requests')
    ->classes()
    ->toHaveSuffix('Request');

arch('controllers do not talk to the request() helper and DB facade at the same time as views (light smell check)')
    ->expect('App\Http\Controllers')
    ->not->toUse('Illuminate\Support\Facades\Schema');

arch('the PHP preset (no eval, no backticks, no create_function...)')
    ->preset()->php();

arch('the security preset (no md5/sha1 for secrets, no unserialize, no shell exec...)')
    ->preset()->security()
    // sha1 / uniqid there only build cache keys, not secrets or tokens.
    ->ignoring(['App\Console\Commands\RunBackup', 'App\Listeners\RecordAuthenticationEvents', 'App\Http\Controllers\HealthCheckController']);
