<?php

namespace App\Console\Commands;

use App\ActivityLog;
use Illuminate\Console\Command;

class CleanupActivityLog extends Command
{
    protected $signature = 'activitylog:cleanup';

    protected $description = 'Remove the history of users one year after their account was deleted';

    public function handle()
    {
        $this->info(ActivityLog::removeDeletedUsers() . ' entries removed');
    }
}
