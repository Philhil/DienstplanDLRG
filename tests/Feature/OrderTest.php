<?php

namespace Tests\Feature;

use App\Client;
use App\Mail\OrderDone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use RefreshDatabase, UsesClients;

    private function order($package, array $data)
    {
        Mail::fake();
        \Validator::extend('captcha', fn () => true);

        return $this->post('/order/' . $package, $data + ['name' => 'Neu', 'first_name' => 'Nora', 'email' => 'nora@example.com',
            'password' => 'geheim-1234', 'password_confirmation' => 'geheim-1234', 'client_name' => 'Neustadt', 'client_billing' => 'kasse@test.dlrg.de',
            'client_billing_address' => 'Weg 1', 'captcha' => 'x', 'zip' => 'spamprevention', 'street' => '']);
    }

    /** Package, ticked boxes that the browser sends, modules that are switched on: training, statistic. */
    public static function packages()
    {
        return [
            'support contains all, the browser sends nothing' => ['support', [], true, true],
            'only the chosen module' => ['module', ['module_stats' => 'module_stats'], false, true],
            'basic has no modules' => ['basic', ['module_training' => 'module_training'], false, false],
        ];
    }

    #[DataProvider('packages')]
    public function test_modules_of_the_package_are_switched_on($package, $boxes, $training, $statistic)
    {
        $this->order($package, $boxes)->assertOk();

        $client = Client::where('name', 'Neustadt')->firstOrFail();
        $this->assertEquals([$training, $training, $statistic], [$client->module_training, $client->module_training_credit, $client->module_statistic]);

        $html = Mail::queued(OrderDone::class)->sole()->render();
        $this->assertStringContainsString('Modul Dienstplan', $html);
        $this->assertStringContainsString(config("packages.$package.name"), $html);
        $this->assertStringContainsString(config("packages.$package.description"), $html);
        $this->assertStringNotContainsString('TODO', $html);
        $this->assertSame([$training, $statistic], [str_contains($html, 'Modul Training'), str_contains($html, 'Modul Erweiterte Analyse')]);
    }

    public function test_spam_protection_refuses_the_order()
    {
        foreach ([['zip' => ''], ['street' => 'Weg 2']] as $data) {
            $this->order('basic', $data)->assertRedirect('/order/create/basic')->assertSessionHasErrors('captcha')->assertSessionMissing('_old_input.password');
        }
        $this->assertSame(0, Client::count());
    }
}
