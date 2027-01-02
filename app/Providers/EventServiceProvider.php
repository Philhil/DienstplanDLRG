<?php

namespace App\Providers;

use Illuminate\Support\Facades\Event;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event listener mappings for the application.
     *
     * @var array
     */
    protected $listen = [
        'App\Events\PositionAuthorized' => [
            'App\Listeners\PositionAuthorized',
        ],

        'App\Events\ServiceDelete' => [
            'App\Listeners\PositionDelete',
        ],

        'App\Events\OnCreateNews' => [
            'App\Listeners\OnCreateNews',
        ],

        'App\Events\QualificationAssigned' => [
            'App\Listeners\QualificationAssignedListener',
        ],

        'App\Events\UserApproved' => [
            'App\Listeners\UserApproved',
        ],

        'App\Events\UserRegistered' => [
            'App\Listeners\UserRegisteredListener',
        ],

        'App\Events\NewPositioncandidature' => [
            'App\Listeners\NewPositioncandidatureListener',
        ],

        'App\Events\PositionLeft' => [
            'App\Listeners\PositionLeftListener',
        ],

        'App\Events\ClientRegistered' => [
            'App\Listeners\ClientRegisteredListener',
        ],
        
        'App\Events\OnCreateServiceInformation'=>[
            'App\Listeners\OnCreateServiceInformation',
        ],

        'Illuminate\Auth\Events\PasswordReset' => [
            'App\Listeners\RevokeMcpConnections',
        ],

        'Illuminate\Auth\Events\Login' => [
            'App\Listeners\ForgetPushDevice',
        ],

        'Illuminate\Auth\Events\Logout' => [
            'App\Listeners\ForgetPushDevice',
        ],

        'Illuminate\Auth\Events\CurrentDeviceLogout' => [
            'App\Listeners\ForgetPushDevice',
        ],
    ];

    protected $subscribe = [
        'App\Listeners\PushNotifications',
    ];

    /**
     * Register any events for your application.
     *
     * @return void
     */
    public function boot()
    {
        parent::boot();

        //
    }
}
