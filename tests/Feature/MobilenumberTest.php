<?php

namespace Tests\Feature;

use App\ActivityLog;
use App\Client_user;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** One format for all phone numbers (#176) */
class MobilenumberTest extends TestCase
{
    use RefreshDatabase, UsesClients;

    private function save(User $user, $number, array $data = [])
    {
        return $this->put('/user/' . $user->id, $data + ['mobilenumber' => $number]);
    }

    public function test_number_is_converted_when_saving()
    {
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        $user = $this->makeMember($client);

        $this->actingAs($user);
        $this->save($user, ' 0151 / 1234567 ')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('+491511234567', $user->fresh()->mobilenumber);
        foreach ([['0151 1234567'], '0151', 'keine'] as $wrong) {
            $this->save($user, $wrong)->assertSessionHasErrors(['mobilenumber']);
        }
        $this->assertSame('+491511234567', $user->fresh()->mobilenumber);

        $this->flushSession(); //the refused input would be shown again
        $this->actingAs($admin)->get('/user/' . $user->id . '/edit')->assertOk()->assertSee('value="+49 151 1234567"', false);
        $this->save($user, '+49 151 1234567')->assertSessionHasNoErrors(); //the unchanged form
        $this->assertSame(0, ActivityLog::count());
        $this->save($user, '+43 664 1234567')->assertSessionHasNoErrors();
        $this->assertSame(['Handynummer: +49 151 1234567 → +43 6641234567'], ActivityLog::sole()->changeLines());

        $this->put('/user/' . $user->id, ['name' => 'Neu'])->assertSessionHasNoErrors();
        $this->assertSame('+436641234567', $user->fresh()->mobilenumber);
        $this->save($user, '')->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->mobilenumber);
    }

    public function test_unclear_old_number_is_shown_to_admins_and_does_not_block_other_changes()
    {
        $client = $this->makeClient('A');
        $other = $this->makeClient('B');
        $admin = $this->makeMember($client, true);
        $user = $this->makeMember($client, false, ['name' => 'Unklar', 'first_name' => 'Uwe', 'mobilenumber' => ' 0151 oder 0170']);
        $this->makeMember($client, false, ['name' => 'Klar', 'first_name' => 'Klara', 'mobilenumber' => '+491511234567']);
        $this->makeMember($client, false, ['name' => 'Chef', 'first_name' => 'Carl', 'mobilenumber' => 'x', 'role' => 'admin']); //cannot be changed by the admin
        $this->makeMember($other, false, ['name' => 'Fremd', 'first_name' => 'Fritz', 'mobilenumber' => 'x']);
        $applicant = $this->makeMember($other, false, ['name' => 'Antrag', 'first_name' => 'Anna', 'mobilenumber' => 'x']);
        Client_user::create(['client_id' => $client->id, 'user_id' => $applicant->id]);

        $names = fn ($response) => $response->assertOk()->viewData('unclearNumbers')->pluck('name')->all();
        $this->assertSame(['Unklar'], $names($this->actingAs($admin)->get('/user')->assertSee('Handynummer nicht eindeutig')));

        $this->save($user, '0151 oder 0170', ['name' => 'Umbenannt'])->assertSessionHasNoErrors();
        $this->assertSame(['Umbenannt', ' 0151 oder 0170'], [$user->fresh()->name, $user->fresh()->mobilenumber]);
        $this->save($user, '0170 oder 0151')->assertSessionHasErrors('mobilenumber');
        //also if the text in the form differs from the stored one or the number could be converted now
        foreach (['+491801234567' => '+49 1801234567', '+4915112345' => '+49 151 12345', "0151 12\u{00A0}" => '0151 12', '0664 1234567' => '0664 1234567'] as $old => $shown) {
            User::where('id', $user->id)->update(['mobilenumber' => $old]);
            $this->assertContains('Umbenannt', $names($this->get('/user')));
            $this->get('/user/' . $user->id . '/edit')->assertOk()->assertSee('value="' . $shown, false);
            $this->save($user, $shown, ['name' => 'Umbenannt'])->assertSessionHasNoErrors();
            $this->assertSame((string) $old, $user->fresh()->mobilenumber);
        }
        $this->save($user, '0151 1234567')->assertSessionHasNoErrors();
        $this->get('/user')->assertOk()->assertDontSee('Handynummer nicht eindeutig');

        $superadmin = $this->makeMember($client, false, ['role' => 'admin']);
        $this->assertSame(['Antrag', 'Fremd'], $names($this->actingAs($superadmin)->get('/superadmin/user')));
    }

    public function test_migration_converts_the_existing_numbers()
    {
        $client = $this->makeClient('A');
        $numbers = ['0151 1234567' => '+491511234567', '+49 (0) 151 1234567' => '+491511234567', '+436641234567' => '+436641234567',
            '151 1234567' => '151 1234567', '0664 1234567' => '0664 1234567', '0170 1234567/8' => '0170 1234567/8', 'nur Festnetz' => 'nur Festnetz', '' => null];
        $users = collect($numbers)->map(fn ($new, $old) => $this->makeMember($client, false, ['mobilenumber' => (string) $old, 'updated_at' => '2020-01-01']));
        $without = $this->makeMember($client, false, ['mobilenumber' => null]);

        $migration = require database_path('migrations/2026_12_27_190000_convert_mobilenumbers_to_international_format.php');
        foreach ([1, 2] as $run) {
            $migration->up();
            $this->assertSame($numbers, $users->map(fn ($user) => $user->fresh()->mobilenumber)->all());
        }
        $this->assertNull($without->fresh()->mobilenumber);
        $this->assertSame(0, ActivityLog::count());
    }
}
