<?php

use App\Http\Middleware\AlwaysAskForConsent;
use App\Http\Middleware\EnsureMcpAllowed;
use App\Http\Middleware\EnsureMcpEnabled;
use App\Http\Middleware\RejectRelativeRedirects;
use App\Mcp\DienstplanServer;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server\Http\Controllers\OAuthRegisterController;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Http\Controllers\AccessTokenController;
use Laravel\Passport\Http\Controllers\ApproveAuthorizationController;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Http\Controllers\DenyAuthorizationController;
use Laravel\Passport\Http\Middleware\CheckToken;

/*
|--------------------------------------------------------------------------
| MCP Routes
|--------------------------------------------------------------------------
|
| MCP server for AI assistants and the OAuth routes it needs. Only the
| needed routes of passport are registered (see AuthServiceProvider).
|
*/

if (!config('mcp.enabled')) {
    return;
}

Route::middleware(EnsureMcpEnabled::class)->group(function () {
    Mcp::web('/mcp', DienstplanServer::class)
        ->middleware(['auth:api', CheckToken::using(Registrar::OAUTH_SCOPE), 'throttle:60,1,mcp'])
        ->name('mcp.server');

    Route::middleware('throttle:60,1,oauth')->group(function () {
        Mcp::oauthRoutes(registration: false);
        Route::post('/oauth/token', [AccessTokenController::class, 'issueToken'])->name('passport.token');
    });

    //open for everybody, but an assistant registers only once per connection
    Route::post('/oauth/register', OAuthRegisterController::class)
        ->middleware(['throttle:20,60,oauth-register', RejectRelativeRedirects::class])->name('mcp.oauth.register');

    Route::middleware(['web', EnsureMcpAllowed::class])->group(function () {
        //a guest is sent to the login and comes back afterwards
        Route::get('/oauth/authorize', [AuthorizationController::class, 'authorize'])
            ->middleware(AlwaysAskForConsent::class)->name('passport.authorizations.authorize');
        Route::post('/oauth/authorize', [ApproveAuthorizationController::class, 'approve'])
            ->middleware('auth')->name('passport.authorizations.approve');
        Route::delete('/oauth/authorize', [DenyAuthorizationController::class, 'deny'])
            ->middleware('auth')->name('passport.authorizations.deny');
    });
});
