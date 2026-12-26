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

    protected string $description = 'Creates one service with free positions. Call it with dry_run = true first and show the preview to the user. '
        . 'All or nothing: after an error nothing was created. Each successful call without dry_run creates another service.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'date' => $schema->string()->required()->description('Start, format YYYY-MM-DD HH:MM, not before today, at most 3 years ahead.'),
            'end' => $schema->string()->description('End, format YYYY-MM-DD HH:MM, after the start, at most 31 days later.'),
            'location' => $schema->string()->max(255)->description('Place of the service, plain text.'),
            'comment' => $schema->string()->max(2000)->description('Title or remark of the service, plain text in one line.'),
            'hastoauthorize' => $schema->boolean()->default(true)->description('true: an admin has to confirm members who apply for a position. false: they get it at once.'),
            'positions' => $this->positionsSchema($schema),
            'dry_run' => $schema->boolean()->default(false)->description('true: only check the data and return a preview, nothing is created.'),
        ];
    }

    protected function run(Request $request): array
    {
        $input = $request->validate($this->dateRules() + $this->positionsRules() + [
            'location' => 'nullable|string|max:255',
            'comment' => 'nullable|string|max:2000',
            'hastoauthorize' => 'nullable|boolean',
        ]);

        return $this->previewOrCreate([
            'date' => $this->readDate($input['date']),
            'dateEnd' => $this->readDate($input['end'] ?? null),
            'location' => $this->plainText($input['location'] ?? null),
            'comment' => $this->plainText($input['comment'] ?? null),
            'hastoauthorize' => $input['hastoauthorize'] ?? true,
        ], $this->readPositions($input['positions']), $input['dry_run'] ?? false);
    }
}
