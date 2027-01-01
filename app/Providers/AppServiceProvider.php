<?php

namespace App\Providers;

use App\Assets;
use App\Tag;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Pagination\Paginator;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Schema::defaultStringLength(191);
        Paginator::useBootstrap();
        Relation::morphMap(Tag::TAGGABLES);
        Blade::prepareStringsForCompilationUsing([Assets::class, 'addVersions']);

        //Override Host header: otherwise whoever requests the mail chooses it and could lead the link to another website
        ResetPassword::createUrlUsing(fn ($user, $token) => rtrim(config('app.url'), '/')
            . route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false));
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //Telescope is a dev package and missing after composer install --no-dev
        if (class_exists(\Laravel\Telescope\TelescopeApplicationServiceProvider::class)) {
            $this->app->register(TelescopeServiceProvider::class);
        }
    }
}
