<?php

namespace App\Http\Middleware;

use App\Models\ApiClient;
use App\Models\ApiLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * The partner API door: a live bearer token issued to an ApiClient, and nothing
 * else. Sanctum's guard would also accept a staff member's browser session.
 */
class AuthenticateApiClient
{
    /** Where partner tokens are valid (routes/api_v1_partner.php). AppServiceProvider refuses them anywhere else. */
    public const PATH = 'api/v1/partner/*';

    public function handle(Request $request, Closure $next): Response
    {
        $client = Auth::guard('partner')->user();

        // @phpstan-ignore instanceof.alwaysTrue (a web-session login arrives holding a Sanctum TransientToken)
        if (! $client instanceof ApiClient || ! $client->currentAccessToken() instanceof PersonalAccessToken || ! $client->tokenCan('units:read')) {
            return response()->json(['success' => false, 'message' => 'Invalid, expired or revoked token.'], 401);
        }

        $request->attributes->set('api_client', $client);
        $response = $next($request);
        $this->log($request, $response, $client);

        return $response;
    }

    public static function client(Request $request): ApiClient
    {
        return $request->attributes->get('api_client');
    }

    /** Unchanged (304) polls are skipped: a site refreshing every minute would flood the log. */
    private function log(Request $request, Response $response, ApiClient $client): void
    {
        if ($response->getStatusCode() === 304) {
            return;
        }

        try {
            ApiLog::create([
                'endpoint' => $request->path(),
                'method' => $request->method(),
                'service_name' => 'Partner API',
                'status' => $response->getStatusCode() >= 400 ? 'failed' : 'success',
                'description' => 'HTTP '.$response->getStatusCode().' from '.$request->ip(),
                'user_name' => $client->name,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
