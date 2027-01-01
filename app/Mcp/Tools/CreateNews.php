<?php

namespace App\Mcp\Tools;

use App\ActivityLog;
use App\Actions\CreateNews as CreateNewsAction;
use App\News;
use App\PlainText;
use App\Tag;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

/** A mail cannot be called back, so clients should treat this tool like one that deletes. */
#[IsDestructive]
#[IsOpenWorld]
class CreateNews extends ClientTool
{
    protected string $name = 'create_news';

    protected string $description = 'Publishes a message (News, Nachricht) in the Dienstplan. With dry_run = false it is sent by mail to the recipients AT ONCE and cannot be called back. '
        . 'Everybody in the client can read it in the list, also without the mail. ' . self::PREVIEW_HINT;

    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->max(255)->required()->description('Title, also the subject of the mail, plain text.'),
            'text' => $schema->string()->max(10000)->required()->description('The message, plain text, line breaks are kept.'),
            'recipients' => $schema->string()->enum(['everybody', 'qualifications'])->required()->description('Who gets the mail: everybody in the client, or only the members with at least one of qualification_ids. Ask the user if it is not clear.'),
            'qualification_ids' => $schema->array()->items($schema->integer())->max(50)->description('Only and always together with recipients = qualifications, ids from list_options.'),
            'tag_ids' => $schema->array()->items($schema->integer())->description('Tags of the message, ids from list_options.'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    protected function run(Request $request): array
    {
        $input = $request->validate($this->tagRules() + [
            'title' => 'required|string|max:255',
            'text' => 'required|string|max:10000',
            //a forgotten or misspelled list must not lead to a mail to everybody
            'recipients' => 'required|in:everybody,qualifications',
            'qualification_ids' => 'required_if:recipients,qualifications|prohibited_if:recipients,everybody|array|list|max:50',
            'qualification_id' => 'prohibited',
            'qualification_ids.*' => 'integer',
            'dry_run' => 'nullable|boolean',
        ]);
        $attributes = ['title' => $this->plainText($input['title']), 'content' => $this->html($input['text'])];
        if ($attributes['title'] === null || $attributes['content'] === '') {
            $this->fail('The title or the text is missing. Nothing was saved.');
        }
        $qualificationIds = array_values(array_unique($input['qualification_ids'] ?? []));
        $this->ensureQualifications($qualificationIds);
        $tags = $this->readTags($input);
        $client = Auth::user()->currentclient();

        //an assistant that repeats its call would send all mails again
        $published = fn () => News::where('client_id', $client->id)->where('created_at', '>', now()->subDay())->where($attributes)->exists();
        if ($published()) {
            $this->fail('The same message was already published in the last 24 hours. Nothing was sent.');
        }

        $names = $this->qualifications()->whereIn('id', $qualificationIds)->pluck('name')->all();
        $dryRun = $input['dry_run'] ?? true;
        $news = null;
        if (!$dryRun) {
            try {
                $news = DB::transaction(function () use ($attributes, $qualificationIds, $tags, $names) {
                    $news = app(CreateNewsAction::class)->create($attributes, $qualificationIds, $tags);
                    $this->log(ActivityLog::ASSISTANT_NEWS_CREATED, $news, 'Mail an ' . (implode(', ', $names) ?: 'alle'));

                    return $news;
                });
            } catch (\Throwable $e) {
                if (!$published()) {
                    throw $e;
                }
                report($e); //the mails are sent after saving
                $this->fail('The message was published, but there was an error with the mails: some members may not get it. Do not try again, tell the user.');
            }
        }

        return [
            'result' => $dryRun ? self::PREVIEW_RESULT . ' Tell the user who will get the mail.' : 'The message was published, the mails are being sent.',
            'news' => ($news ? ['id' => $news->id] : []) + [
                'link' => route('news.index'),
                'title' => $attributes['title'],
                'text' => PlainText::fromHtml($attributes['content']), //as it is sent
                'tags' => Tag::selectable()->whereIn('id', $tags)->pluck('name')->all(),
            ],
            'mail_to' => $names ? 'members with: ' . implode(', ', $names) : 'everybody in the client',
            'mail_count' => News::mailAddresses($client, $qualificationIds)->count() . ($client->isMailinglistCommunication && !$names ? ' (mailing list)' : ''),
        ];
    }
}
