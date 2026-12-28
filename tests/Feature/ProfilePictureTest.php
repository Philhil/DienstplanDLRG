<?php

namespace Tests\Feature;

use App\ActivityLog;
use App\Client_user;
use App\ProfilePicture;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** Voluntary picture: only the own one, always one small new file, visible only for members of a common client (#31). */
class ProfilePictureTest extends TestCase
{
    use RefreshDatabase, UsesClients {
        UsesClients::setUp as setUpClients;
    }

    protected function setUp(): void
    {
        $this->setUpClients();
        Storage::fake(ProfilePicture::DISK);
    }

    /** Landscape JPEG, the left half is red and the right one blue. */
    private function jpeg($width = 600, $height = 400)
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, 0xff0000);
        imagefilledrectangle($image, intdiv($width, 2), 0, $width, $height, 0x0000ff);
        ob_start();
        imagejpeg($image);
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

    public function test_upload_is_stored_as_small_square_without_metadata()
    {
        $user = $this->makeMember($this->makeClient('A'));
        //EXIF with orientation 6 (turn by 90 degrees to the right) and a text
        $exif = "Exif\0\0MM\0\x2a\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0geheimer Ort";
        $jpeg = $this->jpeg();
        $this->upload($user, substr($jpeg, 0, 2) . "\xff\xe1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2))
            ->assertRedirect('/user/' . $user->id)->assertSessionHasNoErrors();

        $this->assertSame([$user->id . '.jpg'], $this->files());
        $stored = $this->get($user->fresh()->pictureUrl())->assertOk()->assertHeader('Content-Type', 'image/jpeg')->getContent();
        $this->assertSame([256, 256, IMAGETYPE_JPEG], array_slice(getimagesizefromstring($stored), 0, 3));
        $this->assertStringNotContainsString('geheimer Ort', $stored);
        if (function_exists('exif_read_data')) { //missing in the Docker image, browsers turn the picture before sending it
            $image = imagecreatefromstring($stored);
            $this->assertGreaterThan(200, imagecolorat($image, 200, 50) >> 16); //red is now at the top
            $this->assertGreaterThan(200, imagecolorat($image, 50, 200) & 0xff);
        }
    }

    public function test_transparent_png_gets_a_white_background()
    {
        $user = $this->makeMember($this->makeClient('A'));
        $image = imagecreatetruecolor(50, 50);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        ob_start();
        imagepng($image);
        $this->upload($user, ob_get_clean())->assertSessionHasNoErrors();
        $this->assertSame(0xffffff, imagecolorat(imagecreatefromstring(ProfilePicture::read($user)), 100, 100));
    }

    public function test_unsuitable_files_are_refused()
    {
        $user = $this->makeMember($this->makeClient('A'));
        $jpeg = $this->jpeg();
        $gif = "GIF89a\x01\0\x01\0\0\0\0;";
        //only the header of a PNG with 10000 x 10000 pixels
        $huge = "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . pack('N2', 10000, 10000) . "\x08\x02\0\0\0" . pack('N', 0);

        foreach ([
            [$gif, 'Format'],
            ['<svg xmlns="http://www.w3.org/2000/svg"></svg>', 'Format'],
            [$huge, 'zu viele Pixel'],
            [str_pad($jpeg, 2049 * 1024, "\0"), 'zu groß'],
            [substr($jpeg, 0, strpos($jpeg, "\xff\xc0") + 19), 'beschädigt'], //ends after the size
        ] as [$content, $message]) {
            $this->upload($user, $content)->assertSessionHasErrors('picture');
            $this->assertStringContainsString($message, session('errors')->first('picture'));
        }
        $this->actingAs($user)->post('/user/picture')->assertSessionHasErrors(['picture' => 'Bitte wähle ein Bild aus.']);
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
}
