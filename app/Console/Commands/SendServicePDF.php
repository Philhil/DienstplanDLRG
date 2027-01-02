<?php

namespace App\Console\Commands;

use App\Client;
use App\Mail\WachplanToMail;
use App\NotificationSetting;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendServicePDF extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'SendServicePDF';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sends Service Sheldue in PDF Format';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        foreach (Client::all() as $client)
        {
            if ($client->weeklyServiceviewEmail)
            {
                $content = $client->weeklyServiceviewContent;

                if($client->servicesForMail(Carbon::today()->addWeek(2), $content)->exists()) {
                    if ($client->isMailinglistCommunication) {
                        Mail::to($client->mailinglistAddress)->queue(new WachplanToMail($client, $content));
                    } else {
                        foreach ($client->user()->wantsMail(NotificationSetting::WEEKLY_PLAN)->get() as $user) {
                            Mail::to($user->email)->queue(new WachplanToMail($client, $content));
                        }
                    }
                }
            }

        }
    }
}
