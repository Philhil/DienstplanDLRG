<?php

namespace App\Mcp\Tools;

use App\Training;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ListTrainings extends ClientTool
{
    use HandlesTrainings, ListsPeriod;

    protected string $name = 'list_trainings';

    protected string $description = 'Lists the trainings (Fortbildungen) of the client in a period, sorted by date, with title, location, tags and the number of positions. '
        . 'Use get_training for the positions.';

    protected function run(Request $request): array
    {
        $this->ensureTrainings();

        return $this->listPeriod($request, Training::withCount('positions'), 'trainings',
            fn ($training) => $this->trainingData($training) + ['positions' => $training->positions_count]);
    }
}
