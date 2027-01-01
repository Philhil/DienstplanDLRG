<?php

namespace Tests\Feature;

use App\ActivityLog;
use App\Client_user;
use App\PositionCandidature;
use App\ProfilePicture;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\MakesServices;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** Voluntary picture: only the own one, always one small new file, visible only for members of a common client (#31). */
class ProfilePictureTest extends TestCase
{
    use RefreshDatabase, UsesClients, MakesServices;

    private function jpeg($width = 300, $height = 300)
    {
        ob_start();
        imagejpeg(imagecreatetruecolor($width, $height));
        return ob_get_clean();
    }

    private function upload(User $user, $content)
    {
        return $this->actingAs($user)->post('/user/picture', ['picture' => UploadedFile::fake()->createWithContent('bild.jpg', $content)]);
    }

    private function withPicture(User $user)
    {
        $user->refresh();
        ProfilePicture::store($user, 'jpeg');
        $user->profile_picture = 'version1';
        $user->save();
        return $user;
    }

    private function files()
    {
        return Storage::disk(ProfilePicture::DISK)->allFiles();
    }

    /** The same JPEG with another block after the start of the file. */
    private function withBlock($marker, $content, $jpeg)
    {
        return "\xff\xd8\xff" . $marker . pack('n', strlen($content) + 2) . $content . substr($jpeg, 2);
    }

    public function test_upload_is_stored_as_small_square_without_metadata()
    {
        $user = $this->makeMember($this->makeClient('A'));
        $this->upload($user, $this->withBlock("\xe1", "Exif\0\0geheimer Ort", $this->jpeg(512, 512)))
            ->assertRedirect('/user/' . $user->id)->assertSessionHasNoErrors();

        $this->assertSame([$user->id . '.jpg'], $this->files());
        $stored = $this->get($user->fresh()->pictureUrl())->assertOk()->assertHeader('Content-Type', 'image/jpeg')->getContent();
        $this->assertSame([256, 256, IMAGETYPE_JPEG], array_slice(getimagesizefromstring($stored), 0, 3));
        $this->assertStringNotContainsString('geheimer Ort', $stored);
    }

    /** Only what our own page sends is accepted, so nobody can fill the memory or the disk of the server. */
    public function test_other_files_are_refused()
    {
        $user = $this->makeMember($this->makeClient('A'));
        $jpeg = $this->jpeg();
        ob_start();
        imagepng(imagecreatetruecolor(100, 100));
        $png = ob_get_clean();
        //getimagesize skips the block FF01 and finds a small size in the next one, GD opens the large picture
        $small = "\xff\xc0" . pack('n', 11) . "\x08" . pack('n2', 10, 10) . "\x01\x01\x11\0";
        $hidden = $this->withBlock("\xe1", str_repeat("\0", 65501) . $small, $this->jpeg(1000, 1000));
        $hidden = "\xff\xd8\xff\x01" . substr($hidden, 2);
        $this->assertSame(10, getimagesizefromstring($hidden)[0]);

        foreach ([
            'other format' => $png,
            'too many pixels' => $this->jpeg(513, 513),
            'not square' => $this->jpeg(300, 200),
            'hidden size' => $hidden,
            'too large' => str_pad($jpeg, 301 * 1024, "\0"),
            'too many scans' => substr($jpeg, 0, -2) . str_repeat(substr($jpeg, strpos($jpeg, "\xff\xda"), -2), 20) . "\xff\xd9",
            'damaged' => substr($jpeg, 0, strpos($jpeg, "\xff\xc0") + 19), //ends after the size
        ] as $case => $content) {
            $this->upload($user, $content);
            $this->assertTrue(session()->has('errors'), $case);
            session()->forget('errors');
        }
        $this->actingAs($user)->post('/user/picture')->assertSessionHasErrors('picture');
        $this->assertEmpty(session()->getOldInput()); //otherwise the form with the user data would be empty
        $this->assertSame([], $this->files());
        $this->assertNull($user->fresh()->profile_picture);
    }

    public function test_second_upload_replaces_the_first()
    {
        $user = $this->withPicture($this->makeMember($this->makeClient('A')));
        $old = $user->pictureUrl();
        $this->upload($user, $this->jpeg())->assertSessionHasNoErrors();

        $this->assertCount(1, $this->files());
        $this->get($old)->assertNotFound();
        $this->get($user->fresh()->pictureUrl())->assertOk();
    }

    public function test_number_of_uploads_is_limited()
    {
        $user = $this->makeMember($this->makeClient('A'));
        for ($i = 0; $i < ProfilePicture::MAX_UPLOADS_PER_HOUR; $i++) {
            $this->upload($user, 'kein Bild');
        }
        $this->upload($user, $this->jpeg())->assertSessionHasErrors('picture');
        $this->assertSame([], $this->files());
    }

    public function test_only_members_of_a_common_client_see_the_picture()
    {
        $client = $this->makeClient('A');
        $other = $this->makeClient('B');
        $user = $this->withPicture($this->makeMember($client));
        $applicant = $this->makeMember($other);
        Client_user::create(['client_id' => $client->id, 'user_id' => $applicant->id]);

        $this->get($user->pictureUrl())->assertRedirect('/login');
        $this->actingAs($this->makeMember($other))->get($user->pictureUrl())->assertStatus(402);
        $this->actingAs($applicant)->get($user->pictureUrl())->assertStatus(402);
        $this->actingAs($user)->get($user->pictureUrl())->assertOk();
        $this->actingAs($this->makeMember($other, false, ['role' => 'admin']))->get($user->pictureUrl())->assertOk();

        $response = $this->actingAs($this->makeMember($client))->get($user->pictureUrl())->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertSame([], $response->headers->getCookies());
        $this->assertNull(session()->previousUrl()); //"back" must not lead to a picture
    }

    public function test_who_may_delete_a_picture()
    {
        $client = $this->makeClient('A');
        $user = $this->withPicture($this->makeMember($client));

        $this->actingAs($this->makeMember($client))->delete('/user/' . $user->id . '/picture')->assertStatus(402);
        $this->actingAs($this->makeMember($this->makeClient('B'), true))->delete('/user/' . $user->id . '/picture')->assertStatus(402);
        $this->assertCount(1, $this->files());

        $this->actingAs($user)->delete('/user/' . $user->id . '/picture')->assertRedirect();
        $this->assertSame([], $this->files());
        $this->assertSame(0, ActivityLog::count());

        $this->withPicture($user);
        $admin = $this->makeMember($client, true);
        $this->actingAs($admin)->get('/user/' . $user->id . '/edit')->assertSee('Bild löschen')->assertDontSee('Bild auswählen');
        $this->actingAs($admin)->delete('/user/' . $user->id . '/picture')->assertRedirect();
        $this->assertSame([], $this->files());
        $this->assertNull($user->fresh()->profile_picture);
        $this->assertSame(['Profilbild: gelöscht'], ActivityLog::sole()->changeLines());
    }

    public function test_picture_is_deleted_with_the_user()
    {
        $client = $this->makeClient('A');
        $user = $this->withPicture($this->makeMember($client));
        $this->actingAs($this->makeMember($client, false, ['role' => 'admin']))->delete('/user/' . $user->id)->assertRedirect();
        $this->assertSame([], $this->files());
    }

    public function test_demo_has_pictures_that_are_replaced_every_night()
    {
        $_SERVER['IS_DEMO'] = 'true';
        $this->artisan('demo:createDemoClient')->assertExitCode(0);
        $this->artisan('demo:createDemoClient')->assertExitCode(0);

        $users = User::whereNotNull('profile_picture')->get();
        $this->assertCount(4, $users);
        $this->assertEqualsCanonicalizing($users->map(fn ($user) => $user->id . '.jpg')->all(), $this->files());
        $this->actingAs($users[0])->get($users[0]->pictureUrl())->assertStatus(200);
    }

    public function test_version_cannot_be_set_by_the_user_form_and_is_not_in_json()
    {
        $user = $this->withPicture($this->makeMember($this->makeClient('A')));
        $this->actingAs($user)->put('/user/' . $user->id, ['profile_picture' => 'fremd'])->assertRedirect();
        $this->assertSame('version1', $user->fresh()->profile_picture);
        $this->assertArrayNotHasKey('profile_picture', $user->toArray());
    }

    /** Files cannot be kept in the session. */
    public function test_expired_page_with_a_file()
    {
        $user = $this->makeMember($this->makeClient('A'));
        $this->withMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->mock(\App\Http\Middleware\VerifyCsrfToken::class)->shouldReceive('handle')->andThrow(new \Illuminate\Session\TokenMismatchException());
        $this->upload($user, $this->jpeg())->assertRedirect()->assertSessionHas('errormessage');
        $this->assertFalse(session()->hasOldInput('picture'));
    }

    public function test_picture_or_initials_in_front_of_the_name()
    {
        $client = $this->makeClient('A');
        $user = $this->makeMember($client, false, ['first_name' => 'Änne', 'name' => '<b>Muster']);
        $view = fn () => (string) $this->view('user._picture', ['user' => $user, 'size' => 22, 'detail' => 'Wachführer']);

        $this->assertStringContainsString('Ä&lt;', $view());
        $this->assertStringNotContainsString('<img', $view());
        $this->withPicture($user);
        $this->assertStringContainsString('src="' . $user->pictureUrl() . '"', $view());
        $this->assertStringContainsString('data-name="Änne &lt;b&gt;Muster"', $view());
    }

    public function test_pictures_in_the_history_of_services()
    {
        $client = $this->makeClient('A');
        [$assigned, $candidate] = [$this->makeMember($client), $this->makeMember($client)];
        array_map($this->withPicture(...), [$assigned, $candidate]);
        $service = $this->makeService($client, ['date' => now()->subDay()]);
        $qualification = $this->makeQualification($client, 'Wachhelfer');
        $this->makePosition($service, $qualification, ['user_id' => $assigned->id]);
        $this->make(PositionCandidature::class, ['user_id' => $candidate->id, 'position_id' => $this->makePosition($service, $qualification)->id]);

        $this->actingAs($this->makeMember($client, true));
        foreach (['Mozilla/5.0 (X11; Linux x86_64) Chrome/130.0.0.0', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148'] as $browser) {
            $this->get('/servicehistory', ['User-Agent' => $browser])->assertOk()
                ->assertSee('src="' . $assigned->pictureUrl() . '"', false)->assertSee('src="' . $candidate->pictureUrl() . '"', false);
        }
    }
}
