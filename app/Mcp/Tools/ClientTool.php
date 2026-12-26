<?php

namespace App\Mcp\Tools;

use App\Qualification;
use App\Service;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

/** Base of all tools: only for admins and only for objects of their current client. */
abstract class ClientTool extends Tool
{
    /** Upper limit of positions that can be created with one call. */
    const MAX_POSITIONS = 200;

    /** Upper limit of positions in one service, however often add_positions is called. */
    const MAX_POSITIONS_OF_SERVICE = 500;

    const DATE_FORMAT = 'Y-m-d H:i';

    /** @return array the answer for the assistant */
    abstract protected function run(Request $request): array;

    public function handle(Request $request)
    {
        //the rights can be withdrawn after the token was issued, so they are checked at every call
        if (!Auth::check() || !Auth::user()->canUseMcp()) {
            return Response::error('Not allowed: the user is not an approved admin of the current client (Gliederung) in the Dienstplan.');
        }

        return Response::structured(['client' => Auth::user()->currentclient()->name] + $this->run($request));
    }

    protected function qualifications()
    {
        return Qualification::where('client_id', Auth::user()->currentclient_id)->orderBy('name')->get();
    }

    protected function findService($id): Service
    {
        $service = Service::where(['id' => $id, 'client_id' => Auth::user()->currentclient_id])->first();
        if (!$service) {
            $this->fail('There is no service with the id ' . $id . '. Use list_services to find it.');
        }

        return $service;
    }

    protected function fail($message)
    {
        throw ValidationException::withMessages(['error' => $message]);
    }

    protected function serviceData(Service $service): array
    {
        return [
            'id' => $service->id,
            'date' => $service->date->format(self::DATE_FORMAT),
            'end' => $service->dateEnd?->format(self::DATE_FORMAT),
            'location' => $service->location,
            'comment' => $service->comment,
            'hastoauthorize' => (bool) $service->hastoauthorize,
            'link' => route('service.edit', $service->id),
        ];
    }

    /**
     * Equal positions as one line with their count.
     *
     * @param  array  $positions  as for App\Actions\CreateService
     */
    protected function groupPositions(array $positions): array
    {
        $names = $this->qualifications()->pluck('name', 'id');

        return collect($positions)
            ->groupBy(fn ($position) => json_encode([$position['qualification_id'], $position['requiredposition'], $position['comment']]))
            ->map(fn ($group) => [
                'qualification_id' => $group[0]['qualification_id'],
                'qualification' => $names[$group[0]['qualification_id']],
                'count' => $group->count(),
                'required' => (bool) $group[0]['requiredposition'],
                'comment' => $group[0]['comment'],
            ])->values()->all();
    }

    /**
     * Only plain text is stored: no tags, no control characters. The calendar prints texts into JavaScript,
     * where line breaks and backslashes would break the page.
     */
    protected function plainText($text)
    {
        $text = preg_replace('/<[a-z\/!?][^>]*>/i', '', (string) $text);
        $text = str_replace(['<', '>', '\\'], ['‹', '›', '/'], $text);
        $text = trim(preg_replace('/[\p{Cc}\p{Z}]+/u', ' ', $text));

        return $text === '' ? null : $text;
    }
}
