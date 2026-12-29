<?php

namespace App\Modules\Billing\Http;

use Closure;
use Illuminate\Validation\ValidationException;

/**
 * Laravel sends validation errors "back" to the last GET page recorded in the session. On payment
 * pages that is unreliable: the review screen loads the proof image from its own route, and a proof,
 * receipt PDF or CSV opened in another tab is a GET too, so errors were sent to a raw file and lost.
 * Each payment form therefore names the page its errors belong on.
 */
trait ReturnsErrorsToForm
{
    private function onErrorReturnTo(string $url, Closure $action): mixed
    {
        try {
            return $action();
        } catch (ValidationException $error) {
            throw $error->redirectTo($url);
        }
    }
}
