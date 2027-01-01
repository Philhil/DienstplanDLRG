<?php

namespace App\Mcp\Tools;

use App\Training;
use Illuminate\Support\Facades\Auth;

/** What all tools for trainings need. As for services, no data of users may get into an answer. */
trait HandlesTrainings
{
    protected function ensureTrainings()
    {
        if (!Auth::user()->currentclient()->module_training) {
            $this->fail('Trainings (Fortbildungen) are not switched on for this client in the Dienstplan. Tell the user, do not create a service instead.');
        }
    }

    protected function findTraining($id): Training
    {
        $training = Training::where(['id' => $id, 'client_id' => Auth::user()->currentclient_id])->first();
        if (!$training) {
            $this->fail('There is no training with the id ' . $id . '. Use list_trainings to find it.');
        }

        return $training;
    }

    /** The description is a long text that often names persons: only whether there is one. */
    protected function trainingData(Training $training): array
    {
        return ($training->exists ? ['id' => $training->id, 'link' => route('training.edit', $training->id)] : []) + [
            'date' => $training->date->format(self::DATE_FORMAT),
            'end' => $training->dateEnd?->format(self::DATE_FORMAT),
            'title' => $training->title,
            'location' => $training->location ?: null,
            'has_description' => trim(strip_tags((string) $training->content)) !== '',
            'tags' => $training->tags->pluck('name')->all(),
        ];
    }

    /** @return array one entry per position, as for App\Actions\CreateTraining */
    protected function positionsOf(Training $training): array
    {
        return $training->positions()->with('getCredit')->orderBy('id')->get()->map(fn ($position) => [
            'qualification_id' => $position->qualification_id,
            'comment' => $position->comment,
            'points' => $position->getCredit?->points ?? 1,
        ])->all();
    }

    protected function trainingPositions(array $positions): array
    {
        $names = $this->qualifications()->pluck('name', 'id');

        return array_map(fn ($position) => [
            'qualification_id' => $position['qualification_id'],
            'qualification' => $names[$position['qualification_id']] ?? null,
            'points' => $position['points'] + 0,
            'comment' => $position['comment'] ?: null,
        ], $positions);
    }
}
