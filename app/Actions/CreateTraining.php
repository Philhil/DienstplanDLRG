<?php

namespace App\Actions;

use App\Credit;
use App\Jobs\PushCreated;
use App\Position;
use App\Qualification;
use App\Training;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Creates trainings in the current client, used by the web form and the MCP server. */
class CreateTraining
{
    /**
     * @param  array  $attributes  date, dateEnd and sendbydatetime (Carbon), title, content (HTML), location
     * @param  array  $positions  see addPositions()
     * @param  array|null  $tags  ids of tags of the client
     */
    public function create(array $attributes, array $positions, ?array $tags = null): Training
    {
        return DB::transaction(function () use ($attributes, $positions, $tags) {
            $training = new Training($attributes);
            $training->client_id = Auth::user()->currentclient_id;
            $training->save();
            $training->syncTags($tags);

            $this->addPositions($training, $positions);
            PushCreated::add($training);

            return $training;
        });
    }

    /**
     * Positions with a qualification of another client are left out. Without valid points a position counts one point.
     *
     * @param  array  $positions  list of arrays with qualification_id, comment, points
     */
    public function addPositions(Training $training, array $positions): void
    {
        DB::transaction(function () use ($training, $positions) {
            $qualifications = Qualification::where('client_id', $training->client_id)->pluck('id')->all();

            foreach ($positions as $data) {
                if (!in_array($data['qualification_id'], $qualifications)) {
                    continue;
                }

                $position = new Position();
                $position->training_id = $training->id;
                $position->service_id = null;
                $position->qualification_id = $data['qualification_id'];
                $position->requiredposition = false;
                $position->user_id = null;
                $position->comment = $data['comment'];
                $position->save();

                $credit = new Credit();
                $credit->position_id = $position->id;
                $credit->qualification_id = $position->qualification_id;
                $credit->points = is_numeric($data['points']) ? $data['points'] : 1;
                $credit->save();
            }
        });
    }
}
