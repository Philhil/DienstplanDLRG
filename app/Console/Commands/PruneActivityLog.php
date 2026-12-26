<?php

namespace App\Console\Commands;

use App\ActivityLog;
use Carbon\Carbon;
use Illuminate\Console\Command;

class PruneActivityLog extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'activity:prune';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete entries of the history that are older than activity.retention_months';

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        $months = (int) config('activity.retention_months');
        if ($months < 1) { //a wrong setting must not delete everything
            $this->error('activity.retention_months must be at least 1.');
            return 1;
        }

        $count = ActivityLog::where('created_at', '<', Carbon::now()->subMonthsNoOverflow($months))->delete();
        $this->info($count . ' entries deleted.');
        return 0;
    }
}
