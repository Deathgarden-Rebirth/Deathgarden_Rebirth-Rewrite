<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Container\Attributes\Config;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets the launcher CI publish releases: the request must carry LAUNCHER_PUBLISH_TOKEN as a bearer token.
 * Publishing through the API is disabled while no token is configured.
 */
class VerifyLauncherPublishToken
{
    public function __construct(
        #[Config('services.launcher.publish_token')]
        protected ?string $publishToken = null,
    ) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(blank($this->publishToken), 403, 'Launcher publishing through the API is disabled.');
        abort_unless(hash_equals($this->publishToken, (string) $request->bearerToken()), 401, 'Invalid launcher publish token.');

        return $next($request);
    }
}
