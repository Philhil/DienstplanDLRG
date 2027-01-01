<?php

namespace App\Mcp\Tools;

use App\ActivityLog;
use App\Actions\CreateNews as CreateNewsAction;
use App\News;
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
            'qualification_ids' => $schema->array()->items($schema->integer())->max(50)->description('Only members with at least one of these qualifications get the mail, ids from list_options. Default: everybody.'),
            'tag_ids' => $schema->array()->items($schema->integer())->description('Tags of the message, ids from list_options.'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    protected function run(Request $request): array
    {
        $input = $request->validate($this->tagRules() + [
            'title' => 'required|string|max:255',
            'text' => 'required|string|max:10000',
            'qualification_ids' => 'nullable|array|list|max:50',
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
        if (News::where('client_id', $client->id)->where('created_at', '>', now()->subDay())->where($attributes)->exists()) {
            $this->fail('The same message was already published in the last 24 hours. Nothing was sent.');
        }

        $names = $this->qualifications()->whereIn('id', $qualificationIds)->pluck('name')->all();
        $dryRun = $input['dry_run'] ?? true;
        $news = $dryRun ? null : DB::transaction(function () use ($attributes, $qualificationIds, $tags, $names) {
            $news = app(CreateNewsAction::class)->create($attributes, $qualificationIds, $tags);
            $this->log(ActivityLog::ASSISTANT_NEWS_CREATED, $news, 'Mail an ' . (implode(', ', $names) ?: 'alle'));

            return $news;
        });

        return [
            'result' => $dryRun ? self::PREVIEW_RESULT . ' Tell the user who will get the mail.' : 'The message was published, the mails are being sent.',
            'news' => ($news ? ['id' => $news->id] : []) + [
                'link' => route('news.index'),
                'title' => $attributes['title'],
                'text' => $input['text'],
                'tags' => Tag::selectable()->whereIn('id', $tags)->pluck('name')->all(),
            ],
            'mail_to' => $names ? 'members with: ' . implode(', ', $names) : 'everybody in the client',
            'mail_count' => News::mailAddresses($client, $qualificationIds)->count() . ($client->isMailinglistCommunication && !$names ? ' (mailing list)' : ''),
        ];
    }
}
