<?php

namespace App\Actions;

use App\Events\PositionAuthorized;
use App\Jobs\PushCreated;
use App\Position;
use App\Qualification;
use App\Service;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Creates services in the current client, used by the web form and the MCP server. */
class CreateService
{
    /**
     * @param  array  $attributes  date and dateEnd (Carbon), comment, location, hastoauthorize
     * @param  array  $positions  see addPositions()
     * @param  array|null  $tags  ids of tags of the client
     */
    public function create(array $attributes, array $positions, ?array $tags = null): Service
    {
        return DB::transaction(function () use ($attributes, $positions, $tags) {
            $service = new Service($attributes);
            if ($service->dateEnd && $service->dateEnd->lessThanOrEqualTo($service->date)) {
                $service->dateEnd = null;
            }
            $service->client_id = Auth::user()->currentclient_id;
            $service->save();
            $service->syncTags($tags);

            $this->addPositions($service, $positions);
            PushCreated::add($service);

            return $service;
        });
    }

    /**
     * Positions with a qualification of another client are left out.
     *
     * @param  array  $positions  list of arrays with qualification_id, requiredposition, user_id, comment, service_focal
     */
    public function addPositions(Service $service, array $positions): void
    {
        DB::transaction(function () use ($service, $positions) {
            $qualifications = Qualification::where('client_id', $service->client_id)->pluck('id')->all();

            foreach ($positions as $data) {
                if (!in_array($data['qualification_id'], $qualifications)) {
                    continue;
                }

                $position = new Position();
                $position->service_id = $service->id;
                $position->qualification_id = $data['qualification_id'];
                $position->requiredposition = $data['requiredposition'];
                $position->user_id = $data['user_id'];
                $position->comment = $data['comment'];
                $position->service_focal = $data['service_focal'];

                //inform user about new pos assign
                if ($position->save() && !is_null($position->user_id)) {
                    event(new PositionAuthorized($position, Auth::user()));
                }
            }
        });
    }
}
