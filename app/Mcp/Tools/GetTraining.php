<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class GetTraining extends ClientTool
{
    use HandlesTrainings;

    protected string $name = 'get_training';

    protected string $description = 'Shows one training with its positions. Never shows who takes part. The text of the description is not given, only whether there is one.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'training_id' => $schema->integer()->required()->description('Id from list_trainings.'),
        ];
    }

    protected function run(Request $request): array
    {
        $this->ensureTrainings();
        $training = $this->findTraining($request->validate(['training_id' => 'required|integer'])['training_id']);

        return [
            'training' => $this->trainingData($training),
            'positions' => $this->trainingPositions($this->positionsOf($training)),
        ];
    }
}
