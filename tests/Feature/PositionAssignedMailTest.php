<?php

namespace Tests\Feature;

use App\Events\PositionAuthorized;
use App\Position;
use App\Qualification;
use App\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** The mail about an assigned position is sent 5 minutes later. */
class PositionAssignedMailTest extends TestCase
{
    use RefreshDatabase, UsesClients;

    public function test_mail_is_sent()
    {
        $position = $this->assign();
        $this->runQueue();
        $this->assertSame([$position->user->email], $this->receivers());
    }

    public function test_no_mail_and_no_error_if_the_assignment_is_withdrawn()
    {
        $this->assign()->forceFill(['user_id' => null])->save();
        $this->runQueue();
        $this->assertSame([], $this->receivers());
    }

    public function test_no_mail_and_no_error_if_the_position_is_deleted()
    {
        $this->assign()->delete();
        $this->runQueue();
        $this->assertSame([], $this->receivers());
    }

    private function assign()
    {
        config(['queue.default' => 'database', 'mail.default' => 'array']);
        $client = $this->makeClient('Testgliederung');
        $service = Service::forceCreate(['client_id' => $client->id, 'date' => now()->addWeek(), 'hastoauthorize' => true]);
        $qualification = Qualification::create(['client_id' => $client->id, 'name' => 'Wachhelfer', 'short' => 'WH', 'isservicedefault' => false]);
        $position = Position::create(['service_id' => $service->id, 'qualification_id' => $qualification->id, 'requiredposition' => true]);
        $position->forceFill(['user_id' => $this->makeMember($client)->id])->save();
        event(new PositionAuthorized($position, $this->makeMember($client, true)));

        return $position;
    }

    private function runQueue()
    {
        $this->assertSame(1, DB::table('jobs')->count());
        $this->travel(6)->minutes();
        $this->artisan('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--tries' => 1]);
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame([], DB::table('failed_jobs')->pluck('exception')->all());
    }

    private function receivers()
    {
        return Mail::mailer()->getSymfonyTransport()->messages()->map(fn ($mail) => $mail->getOriginalMessage()->getTo()[0]->getAddress())->all();
    }
}
