<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Laravel\Passport\Passport;

class PurgeMcpClients extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mcp:purge-clients';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete applications that registered for the MCP server more than 7 days ago and have no connection';

    /**
     * Execute the console command.
     *
     * @return void
     */
    public function handle()
    {
        $count = Passport::client()->newQuery()->where('created_at', '<', now()->subDays(7))
            ->whereDoesntHave('tokens')->whereDoesntHave('authCodes')->delete();

        $this->info($count . ' clients deleted');
    }
}
