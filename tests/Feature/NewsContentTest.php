<?php

namespace Tests\Feature;

use App\Mail\NewsToMail;
use App\News;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** News need a title and a text, otherwise nothing is saved and no mail is sent. */
class NewsContentTest extends TestCase
{
    use RefreshDatabase, UsesClients;

    private function admin()
    {
        Mail::fake();

        return $this->makeMember($this->makeClient('A'), true);
    }

    public static function incomplete()
    {
        return [
            'no text' => [['title' => 'Titel', 'content' => ''], 'content'],
            'text missing' => [['title' => 'Titel'], 'content'],
            'only markup of the editor' => [['title' => 'Titel', 'content' => "<p>&nbsp;</p>\n<p><strong> </strong><br /></p>"], 'content'],
            'invisible characters' => [['title' => 'Titel', 'content' => "<p>\u{00A0}\u{200B}</p>"], 'content'],
            'no title' => [['title' => ' ', 'content' => '<p>Text</p>'], 'title'],
            'title too long' => [['title' => str_repeat('a', 256), 'content' => '<p>Text</p>'], 'title'],
        ];
    }

    #[DataProvider('incomplete')]
    public function test_incomplete_news_are_refused($data, $field)
    {
        $this->actingAs($this->admin());

        $this->from('/news/create')->post('/news', $data)->assertRedirect('/news/create')->assertSessionHasErrors($field);
        $this->assertSame(0, News::count());
        Mail::assertNothingOutgoing();

        $this->post('/news', ['title' => 'Alt', 'content' => '<p>Alter Text</p>'])->assertRedirect('/news');
        $news = News::first();
        $this->put('/news/' . $news->id, $data)->assertSessionHasErrors($field);
        $this->assertSame(['Alt', '<p>Alter Text</p>'], [$news->fresh()->title, $news->fresh()->content]);
    }

    public function test_message_is_shown_and_the_input_stays()
    {
        $this->actingAs($this->admin())->from('/news/create')->followingRedirects()
            ->post('/news', ['title' => 'Mein Titel', 'content' => '<p>&nbsp;</p>'])
            ->assertOk()->assertSee('Bitte einen Text eingeben.')->assertSee('Mein Titel');
    }

    public function test_short_text_picture_or_video_is_enough()
    {
        $this->actingAs($this->admin());
        $contents = ['0', '<p>Text</p>', '<p><img src="/bild.png" /></p>', '<p><iframe src="https://example.com"></iframe></p>'];
        foreach ($contents as $content) {
            $this->post('/news', ['title' => 'Titel', 'content' => $content])->assertSessionHasNoErrors()->assertRedirect('/news');
        }
        $this->assertSame($contents, News::orderBy('id')->pluck('content')->all());
        Mail::assertQueued(NewsToMail::class);
    }
}
