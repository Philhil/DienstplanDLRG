<?php

namespace App\Mcp\Tools;

use App\ActivityLog;
use App\Calendar;
use App\News;
use App\Qualification;
use App\Service;
use App\Tag;
use App\Training;
use Carbon\Carbon;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

/**
 * Base of all tools: only for admins and only for objects of their current client.
 *
 * No tool may return data of users (name, mail, phone, status, id). Locations and comments of services and positions are
 * allowed. Always use serviceData() and groupPositions() or the methods of HandlesTrainings for the answers.
 */
abstract class ClientTool extends Tool
{
    /** Upper limit of positions that are changed in one call. Services from the web form can have more than MAX_POSITIONS_OF_SERVICE. */
    const MAX_POSITIONS = 200;

    /** Upper limit of positions in one service that is created, copied or extended, however often add_positions is called. */
    const MAX_POSITIONS_OF_SERVICE = 50;

    const MAX_YEARS_AHEAD = 3;

    const MAX_DAYS = 31;

    const DATE_FORMAT = 'Y-m-d H:i';

    const PREVIEW_HINT = 'Without dry_run = false it only returns a preview: show it to the user and wait for the agreement.';

    const PREVIEW_RESULT = 'Preview only, nothing was saved. Show it to the user and ask for the agreement, then call the tool again with dry_run = false.';

    /** @return array the answer for the assistant */
    abstract protected function run(Request $request): array;

    public function handle(Request $request)
    {
        //the rights can be withdrawn after the token was issued, so they are checked at every call
        if (!Auth::check() || !Auth::user()->canUseMcp()) {
            return Response::error('Not allowed: the user is not an approved admin of the current client (Gliederung) in the Dienstplan, or the assistant is not switched on for this client.');
        }

        try {
            return Response::structured(['client' => Auth::user()->currentclient()->name] + $this->run($request));
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            //the message can contain data of the database, in debug mode it would be sent
            report($e);

            return Response::error('An internal error occurred. Nothing was saved.');
        }
    }

    protected function qualifications()
    {
        return Qualification::where('client_id', Auth::user()->currentclient_id)->orderBy('name')->get();
    }

    protected function ensureQualifications(array $ids)
    {
        $qualifications = $this->qualifications()->pluck('name', 'id');
        $unknown = array_diff($ids, $qualifications->keys()->all());
        if ($unknown) {
            $this->fail('Unknown qualification id: ' . implode(', ', array_unique($unknown)) . '. Nothing was saved. Valid ids: '
                . ($qualifications->map(fn ($name, $id) => $id . ' = ' . $name)->implode(', ') ?: 'none, the client has no qualifications yet') . '.');
        }
    }

    protected function findService($id): Service
    {
        $service = Service::where(['id' => $id, 'client_id' => Auth::user()->currentclient_id])->first();
        if (!$service) {
            $this->fail('There is no service with the id ' . $id . '. Use list_services to find it.');
        }

        return $service;
    }

    /** Changes at the same time have to wait, so that they cannot exceed the limits together. */
    protected function lockService(Service $service, \Closure $change): array
    {
        if ($service->date->isBefore(today()) || $service->finalized_at) {
            $this->fail('The service is in the past or already closed, its positions cannot be changed.');
        }

        return DB::transaction(function () use ($service, $change) {
            Service::whereKey($service->id)->lockForUpdate()->first();

            return $change();
        });
    }

    protected function periodRules(): array
    {
        return [
            'date' => 'required|date_format:' . self::DATE_FORMAT . '|after_or_equal:today',
            'end' => 'nullable|date_format:' . self::DATE_FORMAT . '|after:date',
            'dry_run' => 'nullable|boolean',
        ];
    }

    protected function readDate($date)
    {
        return empty($date) ? null : Carbon::createFromFormat(self::DATE_FORMAT, $date);
    }

    /** A wrong year or month in a list is found here. */
    protected function ensurePeriod(Carbon $date, ?Carbon $end)
    {
        if ($date->greaterThan(now()->addYears(self::MAX_YEARS_AHEAD))) {
            $this->fail('The date is more than ' . self::MAX_YEARS_AHEAD . ' years ahead. Nothing was created.');
        }
        if ($end?->greaterThan($date->copy()->addDays(self::MAX_DAYS))) {
            $this->fail('It would last longer than ' . self::MAX_DAYS . ' days. Nothing was created. Give another end.');
        }
    }

    /** The end of a copy. */
    protected function sameDuration(Carbon $date, Service|Training $source)
    {
        return $source->dateEnd ? $date->copy()->add($source->date->diff($source->dateEnd)) : null;
    }

    protected function fail($message)
    {
        throw ValidationException::withMessages(['error' => $message]);
    }

    protected function dryRunSchema(JsonSchema $schema)
    {
        return $schema->boolean()->default(true)->description('true: only check the data and return a preview. false: save it, only after the user has agreed to the preview.');
    }

    protected function tagRules(): array
    {
        return ['tag_ids' => 'nullable|array|list|max:50', 'tag_ids.*' => 'integer'];
    }

    /** @return array the ids of tags in the input */
    protected function readTags(array $input): array
    {
        $ids = array_values(array_unique($input['tag_ids'] ?? []));
        $unknown = array_diff($ids, Tag::selectable()->pluck('id')->all());
        if ($unknown) {
            $this->fail('Unknown tag id: ' . implode(', ', $unknown) . '. Nothing was saved. Use list_options to find the tags.');
        }

        return $ids;
    }

    /** Entries in the history are listed under the client, without the texts. */
    protected function log($action, Service|Training|News|Calendar $object, $change = null)
    {
        $field = [Service::class => 'service', Training::class => 'training', News::class => 'news', Calendar::class => 'calendar'][$object::class];

        ActivityLog::record($action, $object->client_id, Auth::user()->currentclient(), [
            $field => ['old' => null, 'new' => ($object->date ?? $object->created_at)->format('d.m.Y H:i') . ' (#' . $object->id . ')'],
        ] + ($change === null ? [] : ['service_change' => ['old' => null, 'new' => $change]]));
    }

    /** Never a tag of another client, even if the database contains such a link by mistake. */
    protected function tagsOf(Service|Training $object)
    {
        return $object->tags->where('client_id', Auth::user()->currentclient_id)->values();
    }

    protected function serviceData(Service $service): array
    {
        return ($service->exists ? ['id' => $service->id, 'link' => route('service.edit', $service->id)] : []) + [
            'date' => $service->date->format(self::DATE_FORMAT),
            'end' => $service->dateEnd?->format(self::DATE_FORMAT),
            'location' => $service->location ?: null,
            'comment' => $service->comment ?: null,
            'hastoauthorize' => (bool) $service->hastoauthorize,
            'tags' => $this->tagsOf($service)->pluck('name')->all(),
        ];
    }

    /**
     * Equal positions as one line with their count. Different comments give different lines.
     *
     * @param  iterable  $positions  models or arrays as for App\Actions\CreateService
     */
    protected function groupPositions(iterable $positions): array
    {
        $names = $this->qualifications()->pluck('name', 'id');

        return collect($positions)
            ->groupBy(fn ($position) => json_encode([$position['qualification_id'], (bool) $position['requiredposition'], $position['user_id'] === null, (string) $position['comment']]))
            ->map(fn ($group) => [
                'qualification_id' => $group[0]['qualification_id'],
                'qualification' => $names[$group[0]['qualification_id']] ?? null,
                'count' => $group->count(),
                'required' => (bool) $group[0]['requiredposition'],
                'status' => $group[0]['user_id'] === null ? 'free' : 'assigned',
                'comment' => $group[0]['comment'] ?: null,
            ] + (isset($group[0]['id']) ? ['position_ids' => $group->pluck('id')->all()] : []))->values()->all();
    }

    /**
     * Only plain text is stored: no tags, no control characters. The calendar prints texts into JavaScript,
     * where line breaks and backslashes would break the page.
     */
    protected function plainText($text)
    {
        $text = preg_replace('/<((?:https?:\/\/|mailto:)[^<>\s"\']+|[^<>\s"\'=]+@[^<>\s"\'=]+)>/i', '$1', (string) $text); //addresses are often written like tags
        $text = preg_replace('/<[a-z\/!?][^>]*>/i', '', $text);
        $text = str_replace(['<', '>', '\\'], ['‹', '›', '/'], $text);
        $text = trim(preg_replace('/[\p{Cc}\p{Z}]+/u', ' ', $text));

        return $text === '' ? null : $text;
    }

    /**
     * Longer texts are stored as HTML, one paragraph for each line. The editor and the mails decode its entities again, so a tag must not get through
     * encoded, not even without the semicolon.
     */
    protected function html($text)
    {
        return collect(preg_split('/\R/u', (string) $text))->map(function ($line) {
            do {
                $before = $line;
                $line = $this->plainText(html_entity_decode(preg_replace('/&(lt|gt|#\d+|#x[0-9a-f]+);?/i', '&$1;', (string) $line), ENT_QUOTES | ENT_HTML5));
            } while ($line !== $before);

            return $line;
        })->filter(fn ($line) => $line !== null)->map(fn ($line) => '<p>' . e($line) . '</p>')->implode("\n");
    }
}
