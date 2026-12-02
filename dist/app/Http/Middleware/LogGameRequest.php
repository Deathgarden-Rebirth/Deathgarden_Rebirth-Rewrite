<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Debug logging of every game request and the response status, so the OG client's
 * real request shapes can be confirmed on a live test.
 */
class LogGameRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (config('game.log_requests')) {
            static::log($request, $response->getStatusCode());
        }

        return $response;
    }

    public static function log(Request $request, ?int $status = null, string $note = ''): void
    {
        $headers = collect($request->headers->all())
            ->except(['cookie', 'authorization'])
            ->map(fn (array $values) => implode(', ', $values));

        Log::channel('og_requests')->info(trim($note.' '.$request->method().' '.$request->getRequestUri()), [
            'status' => $status,
            'user' => $request->user()?->id,
            'userAgent' => $request->userAgent(),
            'headers' => $headers->all(),
            'body' => $request->getContent(),
        ]);
    }
}
