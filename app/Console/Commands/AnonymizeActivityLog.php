<?php

namespace App\Console\Commands;

use App\ActivityLog;
use Illuminate\Console\Command;

class AnonymizeActivityLog extends Command
{
    protected $signature = 'activitylog:anonymize';

    protected $description = 'Replace users in the change log by a hash one year after their account was deleted';

    public function handle()
    {
        $this->info(ActivityLog::anonymizeDeletedUsers() . ' entries anonymized');
    }
}
