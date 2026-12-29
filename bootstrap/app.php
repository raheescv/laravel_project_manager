<?php

use App\Http\Middleware\EndExpiredImpersonation;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\LogClientApiCall;
use App\Http\Middleware\TrackVisitor;
use App\Http\Middleware\TrustProxies;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: [
            __DIR__.'/../routes/web.php',
            __DIR__.'/../routes/sale.php',
            __DIR__.'/../routes/purchase.php',
            __DIR__.'/../routes/accounts.php',
            __DIR__.'/../routes/inventory.php',
            __DIR__.'/../routes/issue.php',
            __DIR__.'/../routes/ticket.php',
            __DIR__.'/../routes/print.php',
            __DIR__.'/../routes/report.php',
            __DIR__.'/../routes/settings.php',
            __DIR__.'/../routes/package.php',
            __DIR__.'/../routes/flat_trade.php',
            __DIR__.'/../routes/api_log.php',
            __DIR__.'/../routes/tenant_route.php',
            __DIR__.'/../routes/webhook.php',
            __DIR__.'/../routes/tailoring.php',
            __DIR__.'/../routes/property.php',
            __DIR__.'/../routes/student.php',
            __DIR__.'/../routes/project_contract.php',
            __DIR__.'/../routes/kitchen_production.php',
        ],
        api: [
            __DIR__.'/../routes/api.php',
            __DIR__.'/../routes/api_v1.php',
            __DIR__.'/../routes/api_v1_technician.php',
            __DIR__.'/../routes/api_v1_parent.php',
            __DIR__.'/../routes/api_v1_partner.php',
        ],
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Trust hosts
        $middleware->trustHosts();

        // Global middleware
        // NOTE: use() REPLACES Laravel's default global stack, so HandleCors
        // (shipped by default in L11/12) must be listed explicitly — without it
        // cross-origin API calls (e.g. the showcase site) get no CORS headers.
        $middleware->use([
            TrustProxies::class,
            HandleCors::class,
            TrackVisitor::class,
        ]);

        // Log first-party app calls (X-App-Name / X-App-Version) into api_logs
        $middleware->api(append: [LogClientApiCall::class]);

        // Add tenant identification early in web middleware stack
        $middleware->web(prepend: [IdentifyTenant::class]);

        // Add Inertia middleware to the web group
        // EndExpiredImpersonation must run after the session/auth middleware,
        // hence append rather than prepend.
        $middleware->web(append: [
            HandleInertiaRequests::class,
            EndExpiredImpersonation::class,
        ]);

        // Exclude routes from CSRF verification
        $middleware->validateCsrfTokens(except: [
            'flat_trade/webhook/post_back',
            // Meta WhatsApp Cloud API callback; authenticated by X-Hub-Signature-256.
            'whatsapp/webhook',
            // Public booking endpoint. Authorisation here is the unguessable
            // per-booking token in the URL, not the session — so CSRF adds no
            // protection (there is no ambient authority to borrow) while an
            // expired session would turn a customer's booking into a 419.
            // The route is rate limited and the token is single-purpose.
            'appointment/b/*/book',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Tag every logged exception with the reference the 500 page shows the user.
        $exceptions->context(fn () => ['reference' => errorReference()]);

        // Show 419 error page when session expires or CSRF token mismatch.
        // Laravel converts TokenMismatchException into HttpException(419) before any
        // render callback runs, so the callback must match the HttpException.
        // Never rotate the token here: the request carried a stale token, but the
        // session's current token is what every other open tab holds — rotating it
        // lets one stale tab (a Livewire poll, an old form) 419 all the others.
        $exceptions->render(function (HttpException $e, Request $request) {
            if (! $e->getPrevious() instanceof TokenMismatchException) {
                return; // Let other HTTP exceptions pass through
            }

            // Handle API/JSON requests
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'CSRF token mismatch. Please refresh the page.'], 419);
            }

            // Handle Inertia requests
            if ($request->header('X-Inertia')) {
                return redirect()->guest(route('login'))->with('error', 'Your session has expired. Please login again.');
            }

            // A stale login form: straight back to a fresh login page (new token),
            // email kept, instead of an error page.
            if ($request->is('login')) {
                return redirect()->route('login')
                    ->withInput($request->only('email'))
                    ->withErrors(['email' => 'Your session expired. Please sign in again.']);
            }

            // Handle regular web requests - show 419 error page. Its retry must GET the
            // page the form came from: reloading this POST response would resubmit the
            // same stale token and 419 again, forever.
            return response()->view('errors.419', ['retryUrl' => url()->previous()], 419);
        });

        // Show 403 error page with denied permission details (AuthorizationException from policies/gates)
        $exceptions->render(function (AuthorizationException $e, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => $e->getMessage()], 403);
            }

            return response()->view('errors.403', [
                'details' => extract403Details($e->getMessage(), $request),
            ], 403);
        });

        // Show 403 error page with details for abort(403) calls (HttpException)
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 403) {
                return; // Let other HTTP exceptions pass through
            }

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => $e->getMessage() ?: 'Forbidden'], 403);
            }

            return response()->view('errors.403', [
                'details' => extract403Details($e->getMessage(), $request),
            ], 403);
        });

        // Handle authentication exceptions
        $exceptions->respond(function (Response $response, \Throwable $exception, Request $request) {
            if ($exception instanceof AuthenticationException) {
                // Handle API/JSON requests
                if ($request->expectsJson() || $request->is('api/*')) {
                    return response()->json(['message' => 'Unauthenticated.'], 401);
                }

                // Handle Inertia requests
                if ($request->header('X-Inertia')) {
                    return redirect()->guest(route('login'))->with('error', 'Your session has expired. Please login again.');
                }

                // Handle regular web requests
                return redirect()->guest(route('login'));
            }

            return $response;
        });
    })
    ->create();
