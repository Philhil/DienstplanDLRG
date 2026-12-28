<?php

namespace Tests\Feature;

use App\Holiday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\MakesServices;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

class HolidayTest extends TestCase
{
    use RefreshDatabase, UsesClients, MakesServices;

    /** All holidays of the user as "from - to". */
    private function holidays($user)
    {
        return Holiday::where('user_id', $user->id)->orderBy('id')->get()->map(fn ($h) => $h->from->format('Y-m-d H:i') . ' - ' . $h->to->format('Y-m-d H:i'))->all();
    }

    public function test_create_change_and_delete()
    {
        $user = $this->makeMember($this->makeClient('A'));
        $this->actingAs($user)->post('/holiday', ['from' => '2035-06-01', 'to' => '2035-06-05'])->assertRedirect('/holiday');
        $this->assertSame(['2035-06-01 00:00 - 2035-06-05 00:00'], $this->holidays($user));

        $url = '/holiday/' . Holiday::value('id');
        $this->get($url . '/edit')->assertOk();
        $this->put($url, ['from' => '2035-07-01', 'to' => '2035-07-02'])->assertRedirect('/holiday');
        $this->assertSame(['2035-07-01 00:00 - 2035-07-02 00:00'], $this->holidays($user));

        $this->delete($url)->assertRedirect('/holiday');
        $this->assertSame([], $this->holidays($user));
    }

    public function test_not_for_the_holiday_of_others()
    {
        $client = $this->makeClient('A');
        $user = $this->makeMember($client);
        $url = '/holiday/' . $this->make(Holiday::class, ['user_id' => $user->id, 'from' => '2035-06-01', 'to' => '2035-06-05'])->id;

        $this->actingAs($this->makeMember($client, true))->get($url . '/edit')->assertStatus(402);
        $this->put($url, ['from' => '2035-07-01', 'to' => '2035-07-02'])->assertStatus(402);
        $this->delete($url)->assertStatus(402);
        $this->get('/holiday')->assertOk()->assertViewHas('holidays', fn ($holidays) => $holidays->isEmpty());
        $this->assertSame(['2035-06-01 00:00 - 2035-06-05 00:00'], $this->holidays($user));
    }

    public function test_take_over_from_service_and_training()
    {
        $client = $this->makeClient('A');
        $client->forceFill(['module_training' => true])->save();
        $user = $this->makeMember($client);
        $service = $this->makeService($client, ['date' => '2035-06-01 10:00:00', 'dateEnd' => '2035-06-02 02:00:00']);
        $training = $this->makeTraining($client, ['date' => '2035-06-03 18:00:00']); //without an end: until midnight
        $foreign = $this->makeService($this->makeClient('B'));

        $this->actingAs($user)->get('/holiday/storeservice/' . $service->id)->assertRedirect('/service');
        $this->get('/holiday/storetraining/' . $training->id)->assertRedirect('/training');
        $this->get('/holiday/storeservice/' . $foreign->id)->assertStatus(402);
        $this->assertSame(['2035-06-01 10:00 - 2035-06-02 02:00', '2035-06-03 18:00 - 2035-06-03 23:59'], $this->holidays($user));
    }
}
