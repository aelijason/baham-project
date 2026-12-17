<?php

use App\Modules\Discovery\ProfileSearchIndex;
use App\Modules\Verification\Images\IdentityFileCleanup;
use App\Modules\Verification\Notifications\DeliverIdentityUpdates;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('baham:rebuild-profile-search', function (ProfileSearchIndex $index) {
    $this->info('Refreshed '.$index->rebuild().' accounts.');

    return 0;
})->purpose('Refresh eligible member search projections');

Schedule::command('baham:rebuild-profile-search')->dailyAt('00:05')->timezone('Asia/Karachi')->withoutOverlapping();

Artisan::command('baham:identity-file-cleanup', function (IdentityFileCleanup $cleanup) {
    $this->info('Processed '.$cleanup->collect().' pending identity file cleanup entries.');
})->purpose('Retry cleanup of unreferenced private identity images');

Schedule::command('baham:identity-file-cleanup')->hourly()->withoutOverlapping();

Artisan::command('baham:identity-notifications', function (DeliverIdentityUpdates $updates) {
    $this->info('Sent '.$updates->deliver().' identity update emails.');
})->purpose('Deliver pending identity verification update emails');

Schedule::command('baham:identity-notifications')->everyMinute()->withoutOverlapping();
