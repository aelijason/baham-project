<?php

use App\Modules\Billing\OrderService;
use App\Modules\Billing\SendPaymentMail;
use App\Modules\Discovery\ProfileSearchIndex;
use App\Modules\Verification\Images\IdentityFileCleanup;
use App\Modules\Verification\Notifications\DeliverIdentityUpdates;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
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

// Recovers payment emails whose queue dispatch was lost or whose worker stopped mid-send, and expires unpaid orders.
Artisan::command('baham:payment-mail', function (OrderService $orders) {
    DB::table('payment_mail_outbox')->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(15))->update(['status' => 'pending', 'updated_at' => now()]);
    $ids = DB::table('payment_mail_outbox')->where('status', 'pending')->where('updated_at', '<', now()->subMinutes(5))->orderBy('id')->limit(100)->pluck('id');
    foreach ($ids as $id) {
        SendPaymentMail::dispatch((int) $id);
    }
    $this->info('Queued '.count($ids).' payment emails; expired '.$orders->expireStale().' orders.');
})->purpose('Retry pending payment emails and expire unpaid orders');
Schedule::command('baham:payment-mail')->everyFiveMinutes()->withoutOverlapping();
