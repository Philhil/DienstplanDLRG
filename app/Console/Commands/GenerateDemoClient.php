<?php

namespace App\Console\Commands;

use App\ActivityLog;
use App\Calendar;
use App\Client;
use App\Client_user;
use App\Credit;
use App\Holiday;
use App\News;
use App\Position;
use App\Qualification;
use App\Qualification_user;
use App\Service;
use App\Survey;
use App\Tag;
use App\Training;
use App\Training_user;
use App\User;
use App\WhatsappGroup;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class GenerateDemoClient extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'demo:createDemoClient';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a Demo Client with Demo Data';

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
        //Perform only when DEMO is active & for safety: no client or only one specific demo client exists
        if(env("IS_DEMO", false) &&
            (Client::all()->count() == 0 || (Client::all()->count() == 1 && Client::first()->name == "DemoGliederung"))
        ) {
            //No we are save that maximum one Demo Client exists. First we have to delete the old Data
            if(Client::all()->count() >= 1)
            {
                foreach(News::all() as $news) {$news->Delete();}
                foreach(User::all() as $user) {$user->Delete();}
                Client::first()->Delete();
                ActivityLog::query()->delete(); //is not deleted with the client
            }

            //create Client
            $client = Client::create([
                'name' => "DemoGliederung",
                'seasonStart' => "2000-01-01",
                'isMailinglistCommunication' => false,
                'weeklyServiceviewEmail' => true,
                'mailinglistAddress' => null,
                'mailSenderName' => env("MAIL_FROM_NAME","Dienstplan"),
                'mailReplyAddress' => env("MAIL_FROM_ADDRESS","demodienstplan@philhil.de"),
                'module_training' => true,
                'module_training_credit' => true,
                'module_statistic' => true,
                'module_survey' => true
            ]);

            //create Users
            $user = User::create([
                'name' => "User",
                'first_name' => "User",
                'email' => "user.demodienstplan@philhil.de",
                'mobilenumber' => "491234567",
                'password' => bcrypt("user"),
                'currentclient_id' => $client->id
            ]);
            $user->approved = 1;
            $user->save();

            $focal_user = User::create([
                'name' => "FocalUser",
                'first_name' => "FocalUser",
                'email' => "focaluser.demodienstplan@philhil.de",
                'mobilenumber' => "497654321",
                'password' => bcrypt("user"),
                'currentclient_id' => $client->id
            ]);
            $focal_user->approved = 1;
            $focal_user->save();

            $admin = User::create([
                'name' => "Admin",
                'first_name' => "Admin",
                'email' => "admin.demodienstplan@philhil.de",
                'password' => bcrypt("admin"),
                'currentclient_id' => $client->id
            ]);
            $admin->approved = 1;
            $admin->save();

            //assign Users to client
            $client_user = Client_user::create([
                'client_id' => $client->id,
                'user_id' => $user->id,
                'isAdmin' => 0,
                'isTrainingEditor' => 0
            ]);
            $client_user->approved = true;
            $client_user->helperOriginType = Client_user::ORIGIN_INTERNAL;
            $client_user->helperOriginName = "OG Demo";
            $client_user->save();

            $client_user = Client_user::create([
                'client_id' => $client->id,
                'user_id' => $admin->id,
                'isAdmin' => 1,
                'isTrainingEditor' => 0
            ]);
            $client_user->approved = true;
            $client_user->save();

            $client_user = Client_user::create([
                'client_id' => $client->id,
                'user_id' => $focal_user->id,
                'isAdmin' => 0,
                'isTrainingEditor' => 0
            ]);
            $client_user->approved = true;
            $client_user->activityStatus = Client_user::STATUS_YELLOW;
            $client_user->helperOriginType = Client_user::ORIGIN_EXTERNAL;
            $client_user->helperOriginName = "OG Nachbarort";
            $client_user->save();


            //create Qualifications
            $bf = Qualification::create([
                'name' => "Bootsführer",
                'short' => "Bf",
                'isservicedefault' => true,
                'defaultcount' => "1",
                'defaultrequiredasposition' => true
            ]);
            $bf->client_id = $client->id;
            $bf->save();

            $rs = Qualification::create([
                'name' => "Rettungsschwimmer",
                'short' => "RS",
                'isservicedefault' => true,
                'defaultcount' => "1",
                'defaultrequiredasposition' => true
            ]);
            $rs->client_id = $client->id;
            $rs->save();

            $prakti = Qualification::create([
                'name' => "Praktikant",
                'short' => "Prakti",
                'isservicedefault' => false,
                'defaultcount' => "0",
                'defaultrequiredasposition' => false
            ]);
            $prakti->client_id = $client->id;
            $prakti->save();

            Qualification_user::create(['qualification_id' => $bf->id, 'user_id' => $user->id]);
            Qualification_user::create(['qualification_id' => $rs->id, 'user_id' => $user->id]);
            Qualification_user::create(['qualification_id' => $prakti->id, 'user_id' => $user->id]);

            Qualification_user::create(['qualification_id' => $rs->id, 'user_id' => $admin->id]);
            Qualification_user::create(['qualification_id' => $prakti->id, 'user_id' => $admin->id]);

            $this->createHelpers($client, $admin, ['Bf' => $bf, 'RS' => $rs, 'Prakti' => $prakti]);

            //create Services & Positions (in past and future)
            $service_yesterday = new Service();
            $service_yesterday->date = Carbon::yesterday()->startOfDay();
            $service_yesterday->dateEnd = Carbon::yesterday()->endOfDay();
            $service_yesterday->comment = "Das ist ein Kommentar";
            $service_yesterday->hastoauthorize = true;
            $service_yesterday->client_id = $client->id;
            $service_yesterday->save();

            $pos_yesterday_1 = new Position();
            $pos_yesterday_1->service_id = $service_yesterday->id;
            $pos_yesterday_1->qualification_id = $rs->id;
            $pos_yesterday_1->requiredposition = true;
            $pos_yesterday_1->user_id = $user->id;
            $pos_yesterday_1->comment = "";
            $pos_yesterday_1->save();

            $pos_yesterday_2 = new Position();
            $pos_yesterday_2->service_id = $service_yesterday->id;
            $pos_yesterday_2->qualification_id = $prakti->id;
            $pos_yesterday_2->requiredposition = true;
            $pos_yesterday_2->user_id = $admin->id;
            $pos_yesterday_2->comment = "";
            $pos_yesterday_2->save();


            $service_tomorrow = new Service();
            $service_tomorrow->date = Carbon::tomorrow()->startOfDay();
            $service_tomorrow->dateEnd = Carbon::tomorrow()->endOfDay();
            $service_tomorrow->comment = "Das ist ein Kommentar";
            $service_tomorrow->hastoauthorize = true;
            $service_tomorrow->client_id = $client->id;
            $service_tomorrow->save();

            $pos_tomorrow_1 = new Position();
            $pos_tomorrow_1->service_id = $service_tomorrow->id;
            $pos_tomorrow_1->qualification_id = $bf->id;
            $pos_tomorrow_1->requiredposition = true;
            $pos_tomorrow_1->user_id = null;
            $pos_tomorrow_1->comment = "";
            $pos_tomorrow_1->save();

            $pos_tomorrow_2 = new Position();
            $pos_tomorrow_2->service_id = $service_tomorrow->id;
            $pos_tomorrow_2->qualification_id = $rs->id;
            $pos_tomorrow_2->requiredposition = true;
            $pos_tomorrow_2->user_id = null;
            $pos_tomorrow_2->comment = "";
            $pos_tomorrow_2->save();

            $pos_tomorrow_3 = new Position();
            $pos_tomorrow_3->service_id = $service_tomorrow->id;
            $pos_tomorrow_3->qualification_id = $prakti->id;
            $pos_tomorrow_3->requiredposition = true;
            $pos_tomorrow_3->user_id = $admin->id;
            $pos_tomorrow_3->comment = "";
            $pos_tomorrow_3->save();


            $service_nextweek = new Service();
            $service_nextweek->date = Carbon::today()->addWeek()->startOfDay();
            $service_nextweek->dateEnd = Carbon::today()->addWeek()->endOfDay();
            $service_nextweek->comment = "Das ist ein Kommentar";
            $service_nextweek->hastoauthorize = true;
            $service_nextweek->client_id = $client->id;
            $service_nextweek->save();

            $pos_yesterday_1 = new Position();
            $pos_yesterday_1->service_id = $service_nextweek->id;
            $pos_yesterday_1->qualification_id = $bf->id;
            $pos_yesterday_1->requiredposition = true;
            $pos_yesterday_1->user_id = null;
            $pos_yesterday_1->comment = "";
            $pos_yesterday_1->save();

            $pos_yesterday_2 = new Position();
            $pos_yesterday_2->service_id = $service_nextweek->id;
            $pos_yesterday_2->qualification_id = $rs->id;
            $pos_yesterday_2->requiredposition = true;
            $pos_yesterday_2->user_id = null;
            $pos_yesterday_2->comment = "";
            $pos_yesterday_2->save();

            $service_focal = new Service();
            $service_focal->date = Carbon::today()->addDays(3)->startOfDay();
            $service_focal->dateEnd = Carbon::today()->addDays(3)->endOfDay();
            $service_focal->comment = "Dienst mit Dienstverantwortlichen";
            $service_focal->hastoauthorize = true;
            $service_focal->client_id = $client->id;
            $service_focal->save();

            $pos_focal_true = new Position();
            $pos_focal_true->service_id = $service_focal->id;
            $pos_focal_true->qualification_id = $rs->id;
            $pos_focal_true->requiredposition = true;
            $pos_focal_true->user_id = $focal_user->id;
            $pos_focal_true->service_focal = true;
            $pos_focal_true->comment = "";
            $pos_focal_true->save();

            $pos_focal_false = new Position();
            $pos_focal_false->service_id = $service_focal->id;
            $pos_focal_false->qualification_id = $rs->id;
            $pos_focal_false->requiredposition = true;
            $pos_focal_false->user_id = $user->id;
            $pos_focal_false->service_focal = false;
            $pos_focal_false->comment = "";
            $pos_focal_false->save();

            //create Trainings & Positions
            $training = Training::create([
                'title' => "Demo Training",
                'client_id' => $client->id,
                'content' => "<p>Demo</p>",
                'date' => Carbon::today()->addWeek()->hour(19)->minute(0)->second(0),
                'dateEnd' => Carbon::today()->addWeek()->hour(21)->minute(0)->second(0),
                'location' => "An der Demo-Wachstation",
                'sendbydatetime' => null,
            ]);

            $pos_training = new Position();
            $pos_training->training_id = $training->id;
            $pos_training->qualification_id = $rs->id;
            $pos_training->user_id = null;
            $pos_training->save();

            Credit::create([
                'position_id' => $pos_training->id,
                'qualification_id' => $rs->id,
                'points' => 1
            ]);

            Training_user::create([
                'training_id' => $training->id,
                'user_id' => $admin->id,
                'position_id' => $pos_training->id
            ]);

            //create news
            $news = new News();
            $news->title = "Demo News";
            $news->content = "<p>Test der Demo News</p>";
            $news->user_id = $admin->id;
            $news->client_id = $client->id;
            $news->save();

            //create holiday
            $holiday = new Holiday();
            $holiday->from = Carbon::tomorrow()->startOfDay();
            $holiday->to = Carbon::tomorrow()->endOfDay();
            $holiday->user_id = $user->id;
            $holiday->save();

            //create Calendar
            $calendar = Calendar::create([
                'title' => "Demo Kalendereintrag",
                'client_id' => $client->id,
                'verantwortlicher' => 'Jane Doe',
                'date' => Carbon::today()->addWeek()->hour(19)->minute(0)->second(0),
                'dateEnd' => Carbon::today()->addWeek()->hour(21)->minute(0)->second(0),
                'location' => "An der Demo-Wachstation",
            ]);

            //create Survey
            $survey = Survey::create([
                'client_id' => $client->id,
                'title' => "Demo Survey",
                'content' => "Lorem ipsum dolor sit amet, consetetur sadipscing elitr, sed diam nonumy eirmod tempor invidunt ut labore et dolore magna aliquyam erat, sed diam voluptua. At vero eos et accusam et justo duo dolores et ea rebum. Stet clita kasd gubergren, no sea takimata sanctus est Lorem ipsum dolor sit amet. Lorem ipsum dolor sit amet, consetetur sadipscing elitr, sed diam nonumy eirmod tempor invidunt ut labore et dolore magna aliquyam erat, sed diam voluptua. At vero eos et accusam et justo duo dolores et ea rebum. Stet clita kasd gubergren, no sea takimata sanctus est Lorem ipsum dolor sit amet.",
                'dateStart' => Carbon::today()->addWeek()->hour(19)->minute(0)->second(0),
                'dateEnd' => Carbon::today()->addWeek()->hour(21)->minute(0)->second(0),
            ]);

            $this->createTags($client, [
                ['Wache See', 'bg-blue', 10, false, [$service_yesterday, $service_tomorrow, $service_nextweek]],
                ['Wache Freibad', 'bg-teal', 20, false, [$service_focal]],
                ['Veranstaltung', 'bg-deep-orange', 30, false, [$service_focal, $news]],
                ['Ausbildung', 'bg-green', 40, false, [$training, $prakti]],
                ['Bootsführer-Anwärter', 'bg-purple', 50, false, [Client_user::where('user_id', $user->id)->first()]],
                ['Gespräch offen', 'bg-grey', 60, true, [Client_user::where('user_id', $user->id)->first()]],
            ]);

            $this->createAlertGroups($client);
            $this->createWhatsappGroups($client);
        }
        else
        {
            $this->error('Not in Demo mode or more than demodata database');
        }
    }

    /**
     * Beispielhelfer für Status, Herkunft und Änderungsprotokoll.
     * Zufälliges Passwort, ein Login ist mit diesen Benutzern nicht vorgesehen.
     */
    private function createHelpers(Client $client, User $admin, array $qualifications)
    {
        $green = Client_user::STATUS_GREEN;
        $yellow = Client_user::STATUS_YELLOW;
        $red = Client_user::STATUS_RED;
        $internal = Client_user::ORIGIN_INTERNAL;
        $external = Client_user::ORIGIN_EXTERNAL;

        //history: [vor x Tagen, alter Status, neuer Status, Grund]
        $helpers = [
            ['name' => 'Müller', 'first_name' => 'Anna', 'status' => $green, 'origin' => [$internal, 'OG Nord'], 'qualifications' => ['Bf', 'RS'],
                'history' => [[240, $green, $yellow, 'Elternzeit'], [30, $yellow, $green, 'Rückkehr nach Elternzeit']]],
            ['name' => 'Yilmaz', 'first_name' => 'Can', 'status' => $green, 'origin' => [$internal, 'OG Süd'], 'qualifications' => ['RS']],
            ['name' => 'Klein', 'first_name' => 'Jonas', 'status' => $green, 'origin' => [$external, 'OG Nachbarort', 'Petra Beispiel'], 'qualifications' => ['Bf']],
            //ohne Herkunft und Handynummer
            ['name' => 'Wagner', 'first_name' => 'Mia', 'status' => $green, 'qualifications' => ['Prakti'], 'mobile' => false],
            ['name' => 'Schmidt', 'first_name' => 'Tom', 'status' => $yellow, 'origin' => [$external, 'OG Nachbarort', 'Petra Beispiel'], 'qualifications' => ['RS'],
                'history' => [[60, $green, $yellow, 'Weite Anfahrt, nur bei Großschadenslagen']]],
            ['name' => 'Fischer', 'first_name' => 'Lena', 'status' => $yellow, 'origin' => [$internal, 'OG Nord'], 'qualifications' => ['Prakti'],
                'history' => [[90, $green, $yellow, 'Studium, nur eingeschränkt verfügbar']]],
            ['name' => 'Weber', 'first_name' => 'Lisa', 'status' => $red, 'origin' => [$internal, 'OG Süd'], 'qualifications' => ['Bf', 'RS'],
                'history' => [[120, $green, $yellow, 'Umzug geplant'], [14, $yellow, $red, 'Umzug']]],
            ['name' => 'Becker', 'first_name' => 'Paul', 'status' => $red, 'origin' => [$external, 'OG Nachbarort'], 'qualifications' => [],
                'history' => [[45, $green, $red, 'Austritt']]],
            //noch nicht freigegeben, zählt daher trotz Status "aktiv" nicht
            ['name' => 'Hoffmann', 'first_name' => 'Ben', 'status' => $green, 'qualifications' => [], 'approved' => false],
        ];

        foreach ($helpers as $i => $helper) {
            $approved = $helper['approved'] ?? true;
            $origin = ($helper['origin'] ?? []) + [null, null, null];

            $user = User::create([
                'name' => $helper['name'],
                'first_name' => $helper['first_name'],
                'email' => Str::ascii(Str::lower($helper['first_name'] . '.' . $helper['name'])) . '.demodienstplan@philhil.de',
                'mobilenumber' => ($helper['mobile'] ?? true) ? '+49 151 000000' . ($i + 10) : null,
                'password' => bcrypt(Str::random(40)),
                'currentclient_id' => $client->id
            ]);
            $user->approved = $approved;
            $user->save();

            $client_user = new Client_user(['client_id' => $client->id, 'user_id' => $user->id, 'isAdmin' => 0]);
            $client_user->approved = $approved;
            $client_user->activityStatus = $helper['status'];
            [$client_user->helperOriginType, $client_user->helperOriginName, $client_user->helperOriginContact] = $origin;
            $client_user->save();

            foreach ($helper['qualifications'] as $short) {
                Qualification_user::create(['qualification_id' => $qualifications[$short]->id, 'user_id' => $user->id]);
            }

            foreach ($helper['history'] ?? [] as [$daysAgo, $old, $new, $reason]) {
                $entry = ActivityLog::record(ActivityLog::HELPER_STATUS, $client->id, $user,
                    ['activityStatus' => ['old' => Client_user::STATUS_LABELS[$old], 'new' => Client_user::STATUS_LABELS[$new]]],
                    $reason, $admin);
                //entries in the past, only in the demo data; quietly because entries must not be changed
                $entry->forceFill(['created_at' => Carbon::today()->subDays($daysAgo)->hour(18)])->saveQuietly();
            }
        }
    }

    /** Each tag: name, color, order, internal, tagged objects */
    private function createTags(Client $client, array $tags)
    {
        foreach ($tags as [$name, $color, $sortorder, $internal, $objects]) {
            $tag = new Tag(compact('name', 'color', 'sortorder', 'internal'));
            $tag->client_id = $client->id;
            $tag->save();

            foreach ($objects as $object) {
                $object->tags()->attach($tag->id);
            }
        }
    }

    /**
     * Alarmgruppen mit Mitgliedern in allen Status (Weber ist nicht aktiv und wird daher nicht exportiert).
     */
    private function createAlertGroups(Client $client)
    {
        $groups = [
            ['WRZ', 'Wasserrettungszug', ['Müller', 'Klein', 'Schmidt', 'Weber']],
            ['EE', 'Einsatzeinheit', ['Yilmaz', 'Schmidt', 'Fischer']],
            ['WRD', 'Wasserrettungsdienst', ['User', 'Müller', 'Yilmaz', 'Wagner']],
        ];

        foreach ($groups as [$short_code, $name, $members]) {
            $client->alertGroups()->create(compact('short_code', 'name'))
                ->members()->attach($this->memberIds($client, $members));
        }
    }

    /**
     * WhatsApp-Gruppen: Wache 1 und 2 mit fester Zuordnung, Wache 3 für alle Rettungsschwimmer mit Status "aktiv".
     */
    private function createWhatsappGroups(Client $client)
    {
        $client->whatsappGroups()->create(['name' => 'Wache 1', 'exceptions' => '+49 151 00000099;Wachtelefon'])
            ->members()->attach($this->memberIds($client, ['User', 'Müller', 'Schmidt', 'Weber']));

        $client->whatsappGroups()->create(['name' => 'Wache 2'])
            ->members()->attach($this->memberIds($client, ['Yilmaz', 'Klein', 'Fischer', 'Wagner']));

        $client->whatsappGroups()->create(['name' => 'Wache 3', 'mode' => WhatsappGroup::MODE_RULE, 'allow_yellow' => false])
            ->qualifications()->attach($client->Qualifications()->where('short', 'RS')->pluck('id'));
    }

    private function memberIds(Client $client, array $names)
    {
        return Client_user::where('client_id', $client->id)->whereHas('user', function ($query) use ($names) {
            $query->whereIn('name', $names);
        })->pluck('id');
    }
}
