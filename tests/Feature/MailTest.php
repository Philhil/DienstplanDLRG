<?php

namespace Tests\Feature;

use App\Client;
use App\Mail\ClientRegister;
use App\Mail\OrderDone;
use App\Mail\PositionAssigned;
use App\Mail\PositionCandidatureMail;
use App\Mail\QualificationAssignedMail;
use App\Mail\ServiceInformationMail;
use App\Mail\UserApprove;
use App\Mail\UserRegister;
use App\PositionCandidature;
use App\ServiceInformation;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\MakesServices;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** Every mail goes to the right people only and its content can be rendered. */
class MailTest extends TestCase
{
    use RefreshDatabase, UsesClients, MakesServices;

    private $client;
    private $admin;
    private $member;
    private $qualification;
    private $position;

    /** A client with two people, who must not get the mails of the others, and a service with a free position. */
    private function prepare()
    {
        Mail::fake();
        $this->client = $this->makeClient('Musterstadt');
        $this->admin = $this->makeMember($this->client, true, ['first_name' => 'Ada', 'name' => 'Admin']);
        $this->member = $this->makeMember($this->client, false, ['first_name' => 'Mia', 'name' => 'Muster']);
        $this->makeMember($this->makeClient('B'), true);
        $this->qualification = $this->makeQualification($this->client, 'Bootsführer');
        $this->position = $this->makePosition($this->makeService($this->client, ['comment' => 'Strandfest']), $this->qualification);
    }

    /** Exactly one mail of this kind was queued, for this address. Returns its content as the queue would build it. */
    private function assertMail($class, $email)
    {
        $mails = Mail::queued($class)->values();
        $this->assertCount(1, $mails, $class);
        $this->assertSame([$email], array_column($mails[0]->to, 'address'));

        return unserialize(serialize($mails[0]))->render();
    }

    private function assertTexts(array $texts, $html)
    {
        foreach ($texts as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }

    private function applicant()
    {
        \Validator::extend('captcha', fn () => true);

        return ['name' => 'Neu', 'first_name' => 'Nora', 'email' => 'nora@example.com', 'password' => 'geheim-1234', 'password_confirmation' => 'geheim-1234',
            'captcha' => 'x', 'zip' => 'spamprevention', 'street' => ''];
    }

    public function test_candidature_and_assigned_position()
    {
        $this->prepare();
        $this->qualify($this->member, $this->qualification);
        $this->actingAs($this->member)->post('/position/' . $this->position->id . '/subscribe')->assertSuccessful();
        $link = '/position/' . PositionCandidature::value('id') . '/authorize';
        $this->assertTexts(['Mia Muster', 'Strandfest', 'Bootsführer', $link], $this->assertMail(PositionCandidatureMail::class, $this->admin->email));

        $this->actingAs($this->admin)->get($link)->assertSuccessful();
        $this->assertTexts(['Hallo Mia', 'Strandfest', 'Bootsführer', 'Ada'], $this->assertMail(PositionAssigned::class, $this->member->email));
        Mail::assertQueuedCount(2);
    }

    public function test_assigned_qualification()
    {
        $this->prepare();
        $this->actingAs($this->admin)->post('/qualification_user/create', ['user_id' => $this->member->id, 'qualification_id' => $this->qualification->id])->assertOk();
        $this->assertTexts(['Hallo Mia', 'Bootsführer', 'Ada'], $this->assertMail(QualificationAssignedMail::class, $this->member->email));
        Mail::assertQueuedCount(1);
    }

    public function test_service_information()
    {
        $this->prepare();
        $this->position->forceFill(['user_id' => $this->member->id])->save();
        $this->actingAs($this->admin)->post('/service/' . $this->position->service_id . '/inform/store', ['content' => '<p>Treffpunkt am Steg</p>'])->assertRedirect('/service');
        $this->assertTexts(['Hallo Mia', '<p>Treffpunkt am Steg</p>', 'Ada'], $this->assertMail(ServiceInformationMail::class, $this->member->email));
        Mail::assertQueuedCount(1);
    }

    public function test_registration_and_approval()
    {
        $this->prepare();
        $this->post('/register', $this->applicant() + ['client' => [$this->client->id]])->assertRedirect(route('auth.success'));
        $this->assertTexts(['Nora Neu nora@example.com', 'Musterstadt'], $this->assertMail(UserRegister::class, $this->admin->email));

        $this->actingAs($this->admin)->post('/user/approve/' . User::where('email', 'nora@example.com')->value('id'))->assertRedirect();
        $this->assertTexts(['Hallo Nora', 'Musterstadt', 'Ada'], $this->assertMail(UserApprove::class, 'nora@example.com'));
        Mail::assertQueuedCount(2);
    }

    public function test_order_of_a_new_client()
    {
        $this->prepare();
        $superadmin = $this->makeMember($this->client, false, ['role' => 'admin']);
        $this->post('/order/module', $this->applicant() + ['client_name' => 'Neustadt', 'client_billing' => 'kasse@test.dlrg.de', 'client_billing_address' => 'Weg 1', 'module_training' => 'module_training'])->assertOk();
        $this->assertTrue(Client::where(['name' => 'Neustadt', 'module_training' => true])->exists());

        $order = ['Neustadt', 'Nora', 'kasse@test.dlrg.de', 'Weg 1'];
        $this->assertTexts([...$order, 'module', 'Modul Training'], $this->assertMail(ClientRegister::class, $superadmin->email));
        $html = $this->assertMail(OrderDone::class, 'nora@example.com');
        $this->assertTexts([...$order, 'Modulares Paket', 'Modul Training'], $html);
        $this->assertStringNotContainsString('geheim-1234', $html);
        Mail::assertQueuedCount(2);
    }

    /** Who is assigned later gets the information of the service too, also when its author has been deleted. */
    public function test_assigned_position_with_service_information()
    {
        $this->prepare();
        $this->position->forceFill(['user_id' => $this->member->id])->save();
        $information = $this->make(ServiceInformation::class, ['client_id' => $this->client->id, 'service_id' => $this->position->service_id, 'user_id' => $this->admin->id, 'content' => '<p>Treffpunkt am Steg</p>']);
        $mail = new PositionAssigned($this->position, null, $this->member->id);
        $this->assertTexts(['Ada Admin hat', '<p>Treffpunkt am Steg</p>'], $mail->render());

        $information->forceFill(['user_id' => null])->save();
        $this->assertTexts(['Hallo Mia', '<p>Treffpunkt am Steg</p>'], (new PositionAssigned($this->position->fresh(), null, $this->member->id))->render());
    }
}
