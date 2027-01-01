<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;

/** The parameter "positions" of the tools that create positions from a list. */
trait ReadsPositions
{
    protected function positionsSchema(JsonSchema $schema)
    {
        return $schema->array()->min(1)->max(self::MAX_POSITIONS_OF_SERVICE)->items($schema->object([
            'qualification_id' => $schema->integer()->required()->description('Id from list_options.'),
            'count' => $schema->integer()->min(1)->max(self::MAX_POSITIONS_OF_SERVICE)->default(1)->description('How many equal positions to create.'),
            'required' => $schema->boolean()->description('true: must be filled for the service, false: optional. Default: the setting of the qualification.'),
            'comment' => $schema->string()->max(190)->description('Plain text shown at each of these positions, for example the task or the place, without names or contact data of persons.'),
        ]))->required()->description('The positions to create, at most ' . self::MAX_POSITIONS_OF_SERVICE . ' in total per call (sum of all counts).');
    }

    protected function positionsRules(): array
    {
        return [
            'positions' => 'required|array|list|min:1|max:' . self::MAX_POSITIONS_OF_SERVICE,
            'positions.*' => 'array',
            'positions.*.qualification_id' => 'required|integer',
            'positions.*.count' => 'nullable|integer|min:1|max:' . self::MAX_POSITIONS_OF_SERVICE,
            'positions.*.required' => 'nullable|boolean',
            'positions.*.comment' => 'nullable|string|max:190',
        ];
    }

    /** @return array one entry per position, as for App\Actions\CreateService */
    protected function readPositions(array $lines): array
    {
        $total = array_sum(array_map(fn ($line) => $line['count'] ?? 1, $lines));
        if ($total > self::MAX_POSITIONS_OF_SERVICE) {
            $this->fail('These are ' . $total . ' positions, at most ' . self::MAX_POSITIONS_OF_SERVICE . ' are possible in one service. Nothing was created.');
        }

        $this->ensureQualifications(array_column($lines, 'qualification_id'));
        $qualifications = $this->qualifications()->keyBy('id');
        $positions = [];
        foreach ($lines as $line) {
            $position = [
                'qualification_id' => (int) $line['qualification_id'],
                'requiredposition' => (int) ($line['required'] ?? $qualifications[$line['qualification_id']]->defaultrequiredasposition),
                'user_id' => null,
                'comment' => $this->plainText($line['comment'] ?? null),
                'service_focal' => 0,
            ];
            array_push($positions, ...array_fill(0, (int) ($line['count'] ?? 1), $position));
        }

        return $positions;
    }
}
