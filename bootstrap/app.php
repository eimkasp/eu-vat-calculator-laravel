<?php

use App\Http\Middleware\AddLinkHeaders;
use App\Http\Middleware\AllowBackForwardCache;
use App\Http\Middleware\CacheGuestPages;
use App\Http\Middleware\CollapseHtmlWhitespace;
use App\Http\Middleware\EmbedCookieFix;
use App\Http\Middleware\MarkdownNegotiation;
use App\Http\Middleware\PublicDiscoveryCacheHeaders;
use App\Http\Middleware\RedirectLegacySeoHost;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Pulse\Facades\Pulse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->prepend(PublicDiscoveryCacheHeaders::class);
        $middleware->prepend(AllowBackForwardCache::class);

        $middleware->throttleApi();

        // The old hosts redirect before a session starts, so an old link costs no database query.
        $middleware->web(prepend: [RedirectLegacySeoHost::class], append: [
            SecurityHeaders::class,
            SetLocale::class,
            AddLinkHeaders::class,
            CacheGuestPages::class,
            AddLinkHeadersForPreloadedAssets::class,
            CollapseHtmlWhitespace::class,
            MarkdownNegotiation::class,
        ]);

        // Must be global (not web-group) so it runs AFTER StartSession and
        // EncryptCookies have already set the session cookie on the response.
        $middleware->append(EmbedCookieFix::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Without this, a caller that does not ask for JSON gets a redirect to the home page or an HTML error page.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson());

        // Scanners and old links ask for files that never existed. They get a line of text, not the 404 page of 113 KB.
        // It carries no cache header: a build file missing during a deploy must not stay missing at the CDN.
        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            $isFile = preg_match('#(^|/)wp-[a-z-]+(/|$)|\.(?:js|mjs|css|map|json|xml|txt|png|jpe?g|gif|webp|avif|svg|ico|woff2?|ttf|php\d?|aspx?|jsp|cgi|env|ini|ya?ml|sql|bak|old|log|zip|t?gz|tar|rar)$#i', $request->path());

            return $isFile && $request->route() === null && ! $request->is('api/*')
                ? response('Not found', 404)->header('Content-Type', 'text/plain; charset=UTF-8')
                : null;
        });

        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            $missing = $exception->getPrevious();

            return $missing instanceof ModelNotFoundException && $request->is('api/*')
                ? response()->json(['message' => class_basename($missing->getModel()).' not found.'], 404)
                : null;
        });

        // An outage of VIES or another service needs one line in the log, not a stack trace of 6 KB for every request.
        $exceptions->report(function (ConnectionException $exception) {
            Log::warning('An outside service did not answer: '.$exception->getMessage());
            Pulse::report($exception);
        })->stop();
    })->create();
