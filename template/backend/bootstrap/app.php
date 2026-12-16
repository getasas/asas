<?php

use App\Core\Exceptions\DomainException;
use App\Http\Middleware\LimitRequestShape;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Infrastructure\Geo\GeoContextMiddleware;
use App\Infrastructure\Observability\CorrelationIdMiddleware;
use App\Infrastructure\Observability\PerformanceMonitor;
use App\Infrastructure\Resilience\IdempotencyMiddleware;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Middleware\ValidatePostSize;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            # ── V1 routes ─────────────────────────────────────────────────────
            # Every file in routes/api/v1/<folder>/ is loaded in file-name order, one file per layer,
            # so a layer that is copied in brings its routes as new files and nothing is edited.
            # Each file applies its own auth middleware.
            Route::group([
                'prefix'     => 'api/v1',
                'middleware' => ['api', 'set_locale', 'cors'],
            ], function () {
                foreach (['admin' => 'admin', 'client' => 'client', 'guest' => 'client', 'shared' => ''] as $folder => $prefix) {
                    foreach (glob(base_path("routes/api/v1/{$folder}/*.php")) ?: [] as $routes) {
                        Route::prefix($prefix)->group($routes);
                    }
                }
            });
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        # First in the stack, so refusals and errors carry the headers too.
        $middleware->prepend(SecurityHeaders::class);
        # Runs after trusted proxies and CORS, before anything walks the payload.
        $middleware->replace(ValidatePostSize::class, LimitRequestShape::class);
        # The `api` limiter (App\Providers\RouteServiceProvider, config/api.php) on the whole `api` group:
        # every API route of the shell and of every module, whatever loads it, is counted.
        $middleware->throttleApi();

        $middleware->append([
            CorrelationIdMiddleware::class,
            SetLocale::class,
            HandleCors::class,
            PerformanceMonitor::class,
        ]);

        # Shell aliases only; a layer registers its own in its provider ('active': identity, 'rbac.auto': admin).
        $middleware->alias([
            'set_locale'  => SetLocale::class,
            'cors'        => HandleCors::class,
            'geo.context' => GeoContextMiddleware::class,
            'idempotency' => IdempotencyMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (Throwable $e, $request) {
            # WHY: Normalize detection of API requests across guards/middlewares.
            $isApi = isApi($request);

            # ── Domain Exceptions (highest priority — our own typed errors) ───
            if ($e instanceof DomainException) {
                if ($isApi) {
                    $data = ['error_code' => $e->errorCode];

                    # Include context only in debug mode to avoid leaking internals
                    if (App::hasDebugModeEnabled() && ! empty($e->context)) {
                        $data['context'] = $e->context;
                    }

                    # Include correlation ID if available
                    $correlationId = $request->attributes->get('correlation_id');
                    if ($correlationId) {
                        $data['correlation_id'] = $correlationId;
                    }

                    return json($data, $e->getMessage(), status: 'error', headerStatus: $e->httpStatus);
                }
            }

            # Validation (first: it's very common and has its own structure)
            if ($e instanceof ValidationException) {
                if ($isApi) {
                    return json(
                        message: $e->getMessage(), # __('The given data was invalid.'),
                        status: 'fail',
                        headerStatus: 422,
                    );
                }

                return redirect()->back()
                    ->withInput($request->all())
                    ->withErrors($e->errors());
            }

            # Unauthenticated
            if ($e instanceof AuthenticationException) {
                if ($isApi) {
                    # A token that was valid but ended (password change, block, contact change) says so: the app signs in
                    # again at once instead of trying a refresh. Set by the identity module's guard.
                    if ($request->attributes->get('auth_failure') === 'token_revoked') {
                        return json(['error_code' => 'token_revoked'], __('Your session has ended, please sign in again'), status: 'fail', headerStatus: 401);
                    }

                    # Signed in, but as a user type this route is not for (identity.user-types).
                    if ($request->attributes->get('auth_failure') === 'wrong_user_type') {
                        return json(['error_code' => 'wrong_user_type'], __('This account cannot use this part of the app.'), status: 'fail', headerStatus: 403);
                    }

                    return json(__('Unauthenticated, you have to login first'), status: 'fail', headerStatus: 401);
                }

                return response()->view('errors.401', [], 401);
            }

            # Unauthorized
            if ($e instanceof AuthorizationException) {
                if ($isApi) {
                    return json($e->getMessage() ?? __('You are not authorized to make this action'), status: 'fail', headerStatus: 403);
                }

                return response()->view('errors.403', [], 403);
            }

            # Throttling / Rate limiting
            if ($e instanceof ThrottleRequestsException) {
                if ($isApi) {
                    # Keep Retry-After and X-RateLimit-* so apps know when to try again.
                    return json(__('Too many requests, please try again after a while!'), status: 'fail', headerStatus: 429)
                        ->withHeaders($e->getHeaders());
                }

                return response()->view('errors.429', [], 429);
            }

            # Model not found -> 404
            if ($e instanceof ModelNotFoundException) {
                if ($isApi) {
                    return json(__('Data not found'), status: 'fail', headerStatus: 404);
                }

                return response()->view('errors.404', [], 404);
            }

            if ($e instanceof RouteNotFoundException) {
                if ($isApi) {
                    return json(__('Route not found'), status: 'fail', headerStatus: 404);
                }

                return response()->view('errors.404', [], 404);
            }

            # Routing / URL problems -> 404/405
            if ($e instanceof NotFoundHttpException) {
                if ($isApi) {
                    return json(__('Resource not found'), status: 'fail', headerStatus: 404);
                }

                return response()->view('errors.404', [], 404);
            }

            if ($e instanceof MethodNotAllowedHttpException) {
                if ($isApi) {
                    return json(__('HTTP method not allowed'), status: 'fail', headerStatus: 405);
                }

                return response()->view('errors.405', [], 405);
            }

            if ($e instanceof UrlGenerationException || $e instanceof InvalidSignatureException) {
                if ($isApi) {
                    return json(__('Route not found'), status: 'fail', headerStatus: 404);
                }

                return response()->view('errors.404', [], 404);
            }

            # Generic HTTP exceptions (403/404/500...)
            if ($e instanceof HttpExceptionInterface) {
                $status = $e->getStatusCode();

                if ($isApi) {
                    $message = match ($status) {
                        401     => __('Unauthenticated, you have to login first'),
                        403     => $e->getMessage() ?? __('You are not authorized to make this action'),
                        404     => __('Resource not found'),
                        405     => __('HTTP method not allowed'),
                        413     => $e->getMessage() ?: __('The request is too large.'),
                        429     => __('Too many requests, please try again after a while!'),
                        default => __('Something went wrong')
                    };

                    return json($message, status: 'fail', headerStatus: $status);
                }

                $view = match ($status) {
                    401     => 'errors.401',
                    403     => 'errors.403',
                    404     => 'errors.404',
                    405     => 'errors.405',
                    429     => 'errors.429',
                    default => 'errors.500', # WHY: Avoid leaking details to web users
                };

                return response()->view($view, [], $status);
            }

            # Database layer: keep messages generic in prod
            if ($e instanceof QueryException) {
                log_activity('error', [
                    'message'  => $e->getMessage(),
                    'sql'      => method_exists($e, 'getSql') ? $e->getSql() : null,
                    'bindings' => method_exists($e, 'getBindings') ? $e->getBindings() : null,
                ]);

                if ($isApi) {
                    $message = App::hasDebugModeEnabled() ? $e->getMessage() : __('Database error');

                    return json(message: $message, status: 'error', headerStatus: 500);
                }
                $message = App::hasDebugModeEnabled() ? $e->getMessage() : null;

                return response()->view('errors.500', ['message' => $message], 500);
            }

            # Lock Timeout (423)
            if ($e instanceof DeadlockException || (method_exists($e, 'getCode') && in_array($e->getCode(), [1213, 1205]))) {
                if ($isApi) {
                    return json(__('Database is busy, please try again'), status: 'fail', headerStatus: 423);
                }

                return response()->view('errors.423', [], 423);
            }

            # Cache Lock Timeout (423)
            if ($e instanceof LockTimeoutException) {
                if ($isApi) {
                    return json(__('Resource is busy, please try again'), status: 'fail', headerStatus: 423);
                }

                return response()->view('errors.423', [], 423);
            }

            # Maintenance mode (503)
            if (function_exists('app') && app()->isDownForMaintenance()) {
                if ($isApi) {
                    return json(__('Service temporarily unavailable'), status: 'fail', headerStatus: 503);
                }

                return response()->view('errors.503', [], 503);
            }

            # Fallback: unhandled -> 500 with safe output
            report($e); # WHY: Preserve full context for monitoring

            if ($isApi) {
                $message = App::hasDebugModeEnabled()
                    ? $e->getMessage()
                    : __('Internal server error');

                return json(message: $message, status: 'error', headerStatus: 500);
            }

            $message = App::hasDebugModeEnabled() ? $e->getMessage() : null;

            return response()->view('errors.500', ['message' => $message], 500);
        });

        $exceptions->report(function (Throwable $e) {
            # Log the exception
            log_activity('error', [
                'message' => 'Exception occurred',
                'error'   => $e->getMessage(),
                'type'    => get_class($e),
            ]);
        });
    })
    ->withSchedule(function (Schedule $schedule) {
        # Every task: one server only, no overlap, a log line on failure. A command that belongs to an
        # optional module is skipped when that module is not installed. Identity schedules its own commands. List the result: php artisan schedule:list
        $tasks = [
            'media:clean-orphaned' => 'everyTwoMinutes',
            'devices:prune'        => 'daily',
            'audit:prune'          => 'daily',
        ];

        foreach ($tasks as $command => $frequency) {
            if (! array_key_exists($command, Artisan::all())) {
                continue;
            }

            $schedule->command($command)
                ->{$frequency}()
                ->onOneServer()
                ->withoutOverlapping()
                ->onFailure(function () use ($command) {
                    log_activity('error', [
                        'message' => 'Scheduled task failed',
                        'command' => $command,
                    ]);
                });
        }
    })
    ->create();
