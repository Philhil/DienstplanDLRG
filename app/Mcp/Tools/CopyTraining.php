<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive(false)]
class CopyTraining extends ClientTool
{
    use CreatesTrainings;

    protected string $name = 'copy_training';

    protected string $description = 'Creates a new training on another date from an existing (also past) one. Copies title, location, description, tags, duration and the positions with their points and comments, '
        . 'but no participants and no date for a mail. '
        . 'Each successful call with dry_run = false creates another training. ' . self::PREVIEW_HINT;

    public function schema(JsonSchema $schema): array
    {
        return [
            'training_id' => $schema->integer()->required()->description('Id of the training to copy, from list_trainings.'),
            'date' => $schema->string()->required()->description('Start of the new training, format YYYY-MM-DD HH:MM, not before today, at most 3 years ahead.'),
            'end' => $schema->string()->description('End of the new training, format YYYY-MM-DD HH:MM. At most 31 days after the start. Default: same duration as the copied training.'),
            'title' => $schema->string()->max(255)->description('New title, plain text. Default: the title of the copied training.'),
            'dry_run' => $this->dryRunSchema($schema),
        ] + $this->textSchema($schema, ' Default: the text of the copied training.');
    }

    protected function run(Request $request): array
    {
        $this->ensureTrainings();
        $input = $request->validate(['training_id' => 'required|integer'] + $this->trainingRules());
        $source = $this->findTraining($input['training_id']);

        $own = $this->qualifications()->pluck('id')->all();
        $positions = array_values(array_filter($this->positionsOf($source), fn ($position) => in_array($position['qualification_id'], $own)));
        $date = $this->readDate($input['date']);

        return ['copied_from' => $this->trainingData($source)] + $this->previewOrCreate([
            'date' => $date,
            'dateEnd' => $this->readDate($input['end'] ?? null) ?? $this->sameDuration($date, $source),
            'title' => $this->plainText($input['title'] ?? $source->title),
            'location' => $this->plainText($input['location'] ?? $source->location),
            'content' => isset($input['description']) ? $this->descriptionHtml($input['description']) : $source->content,
        ], array_map(fn ($position) => ['comment' => $this->plainText($position['comment'])] + $position, $positions),
            $source->tags->pluck('id')->all(), $input['dry_run'] ?? true);
    }
}
