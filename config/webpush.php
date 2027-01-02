<?php

/* Push notifications, everything else comes from the package laravel-notification-channels/webpush. Without keys they are off. */
return [

    //the connection of the application, otherwise users and devices would not be in the same transaction
    'database_connection' => null,

    'model' => App\PushSubscription::class,

];
