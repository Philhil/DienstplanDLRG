<?php

namespace App\Providers;

use Carbon\CarbonInterval;
use Illuminate\Support\Facades\Gate;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Passport;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     *
     * @var array
     */
    protected $policies = [
        'App\Model' => 'App\Policies\ModelPolicy',
    ];

    /**
     * Passport is only used for the MCP server, the few routes it needs are in routes/ai.php.
     *
     * @return void
     */
    public function register()
    {
        parent::register();

        Passport::ignoreRoutes();
        Passport::$deviceCodeGrantEnabled = false;
    }

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        Gate::define('administration', function($user){
            return $user->isAdmin();
        });

        Gate::define('superadministration', function($user){
            return $user->isSuperAdmin();
        });

        Gate::define('trainingeditor', function($user){
            return $user->isTrainingEditor();
        });

        Gate::define('statisticeditor', function($user){
            return $user->isStatisticEditor();
        });

        Passport::tokensCan([Registrar::OAUTH_SCOPE => 'Dienste und Qualifikationen der Gliederung lesen, Dienste anlegen, Positionen anlegen und ändern']);
        Passport::defaultScopes(Registrar::OAUTH_SCOPE);
        Passport::tokensExpireIn(CarbonInterval::minutes(config('mcp.access_token_minutes')));
        Passport::refreshTokensExpireIn(CarbonInterval::days(config('mcp.refresh_token_days')));
        Passport::authorizationView('mcp.authorize');
    }
}
