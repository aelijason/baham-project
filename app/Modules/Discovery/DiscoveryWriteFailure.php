<?php

namespace App\Modules\Discovery;

use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;

final class DiscoveryWriteFailure
{
    public static function retry(QueryException $exception, string $route, array $parameters = []): RedirectResponse
    {
        Log::warning('Member interaction could not be saved.', ['exception' => get_class($exception)]);

        return to_route($route, $parameters)->withErrors(['interaction' => __('search_profiles.interaction_retry')]);
    }
}
