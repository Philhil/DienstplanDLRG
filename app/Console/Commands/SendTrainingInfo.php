<?php

namespace App\Console\Commands;

use App\Mail\TrainingToMail;
use App\NotificationSetting;
use App\Push;
use App\Training;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendTrainingInfo extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'SendTrainingInfo';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send Training Information. Sheduled as Defined in Training Object';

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
        //Trainigs in future and sendbydatetime is in past. Time of the application: the clock of the database may have another timezone
        $trainings = Training::whereNotNull('sendbydatetime')
            ->where([['date','>', Carbon::now()], ['sendbydatetime','<=', Carbon::now()]])
            ->whereNull('sended')->get();

        foreach($trainings as $training) {
            $client = $training->client;

            if ($client->isMailinglistCommunication) {
                Mail::to($client->mailinglistAddress)->queue(new TrainingToMail($training));
            } else {
                foreach ($client->user()->wantsMail(NotificationSetting::TRAINING)->get() as $user) {
                    Mail::to($user->email)->queue(new TrainingToMail($training));
                }
            }

            //save send Time
            $training->sended = Carbon::now();
            $training->save();

            Push::later(fn () => Push::announce(NotificationSetting::TRAINING, $client, $training->newCollection([$training])));
        }
    }
}
