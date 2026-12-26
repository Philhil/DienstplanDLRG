<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Retention of the history
    |--------------------------------------------------------------------------
    |
    | Entries older than this number of months are deleted every day by
    | "activity:prune". 24 months is only a proposal, not a legal requirement.
    |
    */

    'retention_months' => env('ACTIVITY_RETENTION_MONTHS', 24),

];
