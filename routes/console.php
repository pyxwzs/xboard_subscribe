<?php

use Illuminate\Support\Facades\Artisan;

Artisan::command('subscribe:path', function () {
    $path = subscribe_service_path();
    if ($path === '') {
        $this->error('subscribe_path is empty in v2_settings — configure it in admin.');
        return 1;
    }
    $this->info("Current subscribe disguise path: /{$path}/{token}");
    $this->line('(from v2_settings.subscribe_path only)');
    return 0;
})->purpose('Print current subscribe disguise path from DB');
