<?php

namespace App\Modules\Identity\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class AdminDate
{
    public static function format(mixed $value, bool $includeTime = true): string
    {
        $request = request();
        $preferences = $request->attributes->get('admin_date_preferences');
        if (! $preferences) {
            $preferences = DB::table('admin_display_preferences')->where('user_id', $request->user()->id)->first()
                ?? (object) ['timezone' => 'Asia/Karachi', 'date_format' => 'd M Y', 'time_format' => 'h:i A'];
            $request->attributes->set('admin_date_preferences', $preferences);
        }

        return CarbonImmutable::parse($value, config('app.timezone'))->setTimezone($preferences->timezone)
            ->format($preferences->date_format.($includeTime ? ' '.$preferences->time_format : ''));
    }
}
