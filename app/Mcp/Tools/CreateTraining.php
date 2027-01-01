<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive(false)]
class CreateTraining extends ClientTool
{
    use CreatesTrainings;

    /** Everybody can apply for the same position, so there are only few. */
    const MAX_LINES = 50;

    protected string $name = 'create_training';

    protected string $description = 'Creates one training (Fortbildung, Ausbildung, Lehrgang, Kurs). Not for services. All or nothing: after an error nothing was created. '
        . 'Each successful call with dry_run = false creates another training. ' . self::PREVIEW_HINT;

    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->max(255)->required()->description('Title, plain text, without names or contact data of persons.'),
            'date' => $schema->string()->required()->description('Start, format YYYY-MM-DD HH:MM, not before today, at most 3 years ahead.'),
            'end' => $schema->string()->description('End, format YYYY-MM-DD HH:MM, after the start, at most 31 days later.'),
            'positions' => $schema->array()->min(1)->max(self::MAX_LINES)->items($schema->object([
                'qualification_id' => $schema->integer()->required()->description('Id from list_options. Only members with this qualification can take part.'),
                'points' => $schema->number()->min(0)->max(1000)->default(1)->description('Training points a participant gets for this qualification.'),
                'comment' => $schema->string()->max(190)->description('Plain text shown at the position, without names or contact data of persons.'),
            ]))->required()->description('One position for each qualification the training is for. Any number of members can register for one position, so never repeat it for the number of participants.'),
            'tag_ids' => $schema->array()->items($schema->integer())->description('Tags of the training, ids from list_options.'),
            'dry_run' => $this->dryRunSchema($schema),
        ] + $this->textSchema($schema, '');
    }

    protected function run(Request $request): array
    {
        $this->ensureTrainings();
        $input = $request->validate(['title' => 'required|string|max:255'] + $this->trainingRules() + $this->tagRules() + [
            'positions' => 'required|array|list|min:1|max:' . self::MAX_LINES,
            'positions.*' => 'array',
            'positions.*.qualification_id' => 'required|integer',
            'positions.*.points' => 'nullable|numeric|min:0|max:1000',
            'positions.*.comment' => 'nullable|string|max:190',
        ]);
        $this->ensureQualifications(array_column($input['positions'], 'qualification_id'));

        return $this->previewOrCreate([
            'date' => $this->readDate($input['date']),
            'dateEnd' => $this->readDate($input['end'] ?? null),
            'title' => $this->plainText($input['title']),
            'location' => $this->plainText($input['location'] ?? null),
            'content' => $this->descriptionHtml($input['description'] ?? null),
        ], array_map(fn ($line) => [
            'qualification_id' => (int) $line['qualification_id'],
            'comment' => $this->plainText($line['comment'] ?? null),
            'points' => $line['points'] ?? 1,
        ], $input['positions']), $this->readTags($input), $input['dry_run'] ?? true);
    }
}
