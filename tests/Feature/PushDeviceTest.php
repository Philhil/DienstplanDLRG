<?php

namespace Tests\Feature;

use App\Client_user;
use App\NotificationSetting;
use App\Push;
use App\PushSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\UsesClients;
use Tests\Feature\Concerns\UsesPush;
use Tests\TestCase;

/** The devices of a user, the card in the profile and what happens after a tap. */
class PushDeviceTest extends TestCase
{
    use RefreshDatabase, UsesClients, UsesPush;

    private function owner($name)
    {
        return PushSubscription::where('endpoint', $this->device($name)['endpoint'])->value('user_id');
    }

    public function test_a_device_belongs_to_the_user_who_registered_it_last()
    {
        $this->preparePush();
        $device = $this->device('a');
        $this->actingAs($this->member)->postJson('/push', $device)->assertOk()->assertCookie(PushSubscription::COOKIE);
        $this->postJson('/push/check', $device)->assertJson(['active' => true]);

        $this->actingAs($this->admin)->postJson('/push/check', $device)->assertJson(['active' => false]);
        $this->deleteJson('/push', $device)->assertOk();
        $this->assertSame($this->member->id, $this->owner('a')); //not the own one
        $this->postJson('/push', $device)->assertOk();
        $this->assertSame($this->admin->id, $this->owner('a'));
        $this->deleteJson('/push', $device)->assertOk();
        $this->assertNull($this->owner('a'));
    }

    public function test_only_known_push_services_are_accepted()
    {
        $this->preparePush();
        $this->actingAs($this->member);
        $status = fn ($endpoint) => $this->postJson('/push', ['endpoint' => $endpoint] + $this->device('x'))->status();

        foreach (['https://web.push.apple.com/Q', 'https://updates.push.services.mozilla.com/wpush/v2/g', 'https://wns2-par02p.notify.windows.com/w/?token=B%3d'] as $endpoint) {
            $this->assertSame(200, $status($endpoint), $endpoint);
        }
        foreach (['http://fcm.googleapis.com/a', 'https://localhost/a', 'https://fcm.googleapis.com.evil.example/a', 'https://evil.example/fcm.googleapis.com/a',
            'https://fcm.googleapis.com@evil.example/a', 'https://fcm.googleapis.com:8080/a', 'https://evilpush.apple.com/a',
            'https://fcm.googleapis.com/' . str_repeat('a', 1024)] as $endpoint) {
            $this->assertSame(422, $status($endpoint), $endpoint);
        }
        $this->postJson('/push', array_merge($this->device('x'), ['keys' => ['p256dh' => 'kurz', 'auth' => 'kurz']]))->assertJsonValidationErrors(['keys.p256dh', 'keys.auth']);
    }

    public function test_only_the_newest_devices_are_kept()
    {
        $this->preparePush();
        $this->actingAs($this->member);
        foreach (range(1, PushSubscription::MAX_PER_USER) as $i) {
            $this->postJson('/push', $this->device('d' . $i))->assertOk();
        }
        $this->assertSame(PushSubscription::MAX_PER_USER, $this->member->pushSubscriptions()->count());
        $this->assertNull($this->owner('user' . $this->member->id)); //the oldest
        $this->assertSame($this->admin->id, $this->owner('user' . $this->admin->id));
    }

    public function test_logout_and_login_of_somebody_else_remove_the_device()
    {
        $this->preparePush();
        foreach (['/logout', '/login'] as $i => $way) {
            $device = $this->addDevice($this->member);
            $this->withCookie(PushSubscription::COOKIE, (string) $device->id);
            if ($way == '/logout') {
                $this->actingAs($this->member)->get($way)->assertRedirect();
            } else { //the session of the member has expired
                $this->post($way, ['email' => $this->member->email, 'password' => 'password']);
                $this->assertModelExists($device);
                Auth::guard()->forgetUser();
                $this->flushSession();
                $this->post($way, ['email' => $this->admin->email, 'password' => 'password']);
                $this->assertAuthenticatedAs($this->admin);
            }
            $this->assertModelMissing($device);
        }
        $this->assertSame(1, $this->admin->pushSubscriptions()->count());
    }

    public function test_expired_devices_and_those_of_deleted_users_are_deleted()
    {
        $this->preparePush();
        $second = $this->makeMember($this->client, true);
        $third = $this->makeMember($this->client, true);
        $this->addDevice($second);
        $this->addDevice($third);
        //one is expired, one service is broken, the last one still gets it
        $options = [];
        Http::fake(function ($request, $sentWith) use ($second, &$options) {
            $options = $sentWith;

            return Http::response('', match (basename($request->url())) {
                'user' . $this->admin->id => 410,
                'user' . $second->id => 500,
                default => 201,
            });
        });

        Push::send(NotificationSetting::USER_REGISTERED, $this->client, 'Titel', 'Text', 1);
        Http::assertSentCount(3);
        $this->assertSame([5, false], [$options['timeout'], $options['allow_redirects']]);
        $this->assertSame(0, $this->admin->pushSubscriptions()->count());
        $this->assertSame(1, $second->pushSubscriptions()->count());

        $second->delete();
        $this->assertNull($this->owner('user' . $second->id));
    }

    public function test_tap_changes_the_client_only_for_active_members_and_known_pages()
    {
        $this->preparePush();
        $other = $this->makeClient('Andere');
        $membership = Client_user::create(['client_id' => $other->id, 'user_id' => $this->member->id]);
        $url = '/push/' . $other->id . '/news';

        $this->get($url)->assertRedirect('/login');
        $this->post('/login', ['email' => $this->member->email, 'password' => 'password'])->assertRedirect($url);

        $this->get($url)->assertRedirect('/service')->assertSessionHas('errormessage'); //only applied
        $this->assertEquals($this->client->id, $this->member->fresh()->currentclient_id);
        $membership->forceFill(['approved' => true])->save();
        $this->get('/push/' . $other->id . '/https:evil.example')->assertNotFound();
        $this->get($url)->assertRedirect('/news');
        $this->assertEquals($other->id, $this->member->fresh()->currentclient_id);
    }

    public function test_every_push_type_has_a_page()
    {
        $types = array_keys(array_filter(NotificationSetting::DEFAULTS, fn ($channels) => isset($channels['push'])));
        $this->assertEqualsCanonicalizing($types, array_keys(Push::PAGES));
    }

    public function test_card_has_a_second_column_and_stores_the_choice()
    {
        $this->preparePush();
        $profile = '/user/' . $this->member->id;
        $this->actingAs($this->member)->get($profile)->assertOk()
            ->assertSee('Benachrichtigungen auf diesem Gerät einschalten')->assertSee('/js/push.js', false)
            ->assertSee('name="push[position_assigned]" value="1" checked', false)->assertDontSee('name="push[news]" value="1" checked', false)
            ->assertSee('name="push[service_created]" value="1"', false)->assertDontSee('mail[service_created]', false)
            ->assertDontSee('push[weekly_plan]', false)->assertDontSee('training_registered');

        $this->post('/user/notifications', ['mail' => ['news' => 1], 'push' => ['news' => 1, 'position_assigned' => 0, 'service_information' => 1, 'weekly_plan' => 1]])->assertRedirect($profile);
        $this->assertEquals(['news' => true, 'position_assigned' => false], $this->member->notificationSettings()->where('channel', 'push')->pluck('enabled', 'type')->all());
        $this->get('/datenschutz')->assertSee('Benachrichtigungen auf dem Gerät');

        config(['webpush.vapid.public_key' => null]);
        $this->get($profile)->assertOk()->assertSee('mail[news]', false)->assertDontSee('push')->assertDontSee('service_created');
        $this->get('/datenschutz')->assertDontSee('Benachrichtigungen auf dem Gerät');
        $this->postJson('/push', $this->device('a'))->assertNotFound();
    }
}
