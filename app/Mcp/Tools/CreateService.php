<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive(false)]
class CreateService extends ClientTool
{
    use CreatesServices, ReadsPositions;

    protected string $name = 'create_service';

    protected string $description = 'Creates one service with free positions. Not for trainings (Fortbildung, Ausbildung, Lehrgang, Kurs), use create_training for them. All or nothing: after an error nothing was created. '
        . 'Each successful call with dry_run = false creates another service. ' . self::PREVIEW_HINT;

    public function schema(JsonSchema $schema): array
    {
        return [
            'date' => $schema->string()->required()->description('Start, format YYYY-MM-DD HH:MM, not before today, at most 3 years ahead.'),
            'end' => $schema->string()->description('End, format YYYY-MM-DD HH:MM, after the start, at most 31 days later.'),
            'hastoauthorize' => $schema->boolean()->default(true)->description('true: an admin has to confirm members who apply for a position. false: they get it at once.'),
            'positions' => $this->positionsSchema($schema),
            'tag_ids' => $schema->array()->items($schema->integer())->description('Tags of the service, ids from list_options.'),
            'dry_run' => $this->dryRunSchema($schema),
        ] + $this->textSchema($schema, '');
    }

    protected function run(Request $request): array
    {
        $input = $request->validate($this->serviceRules() + $this->positionsRules() + $this->tagRules() + ['hastoauthorize' => 'nullable|boolean']);

        return $this->previewOrCreate([
            'date' => $this->readDate($input['date']),
            'dateEnd' => $this->readDate($input['end'] ?? null),
            'location' => $this->plainText($input['location'] ?? null),
            'comment' => $this->plainText($input['comment'] ?? null),
            'hastoauthorize' => $input['hastoauthorize'] ?? true,
        ], $this->readPositions($input['positions']), $this->readTags($input), $input['dry_run'] ?? true);
    }
}
