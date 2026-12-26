<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;

/** The parameter "positions" of the tools that create positions from a list. */
trait ReadsPositions
{
    protected function positionsSchema(JsonSchema $schema)
    {
        return $schema->array()->min(1)->max(self::MAX_POSITIONS)->items($schema->object([
            'qualification_id' => $schema->integer()->required()->description('Id from list_qualifications.'),
            'count' => $schema->integer()->min(1)->max(self::MAX_POSITIONS)->default(1)->description('How many equal positions to create.'),
            'required' => $schema->boolean()->description('true: must be filled for the service, false: optional. Default: the setting of the qualification.'),
            'comment' => $schema->string()->max(190)->description('Plain text shown at each of these positions, for example the task or the place.'),
        ]))->required()->description('The positions to create, at most ' . self::MAX_POSITIONS . ' in total per call (sum of all counts).');
    }

    protected function positionsRules(): array
    {
        return [
            'positions' => 'required|array|list|min:1|max:' . self::MAX_POSITIONS,
            'positions.*' => 'array',
            'positions.*.qualification_id' => 'required|integer',
            'positions.*.count' => 'nullable|integer|min:1|max:' . self::MAX_POSITIONS,
            'positions.*.required' => 'nullable|boolean',
            'positions.*.comment' => 'nullable|string|max:190',
        ];
    }

    /** @return array one entry per position, as for App\Actions\CreateService */
    protected function readPositions(array $lines): array
    {
        $total = array_sum(array_map(fn ($line) => $line['count'] ?? 1, $lines));
        if ($total > self::MAX_POSITIONS) {
            $this->fail('These are ' . $total . ' positions, at most ' . self::MAX_POSITIONS . ' are possible per call. Nothing was created.');
        }

        $qualifications = $this->qualifications()->keyBy('id');
        $unknown = array_diff(array_column($lines, 'qualification_id'), $qualifications->keys()->all());
        if ($unknown) {
            $this->fail('Unknown qualification id: ' . implode(', ', array_unique($unknown)) . '. Nothing was created. Valid ids: '
                . ($qualifications->map(fn ($qualification) => $qualification->id . ' = ' . $qualification->name)->implode(', ') ?: 'none, the client has no qualifications yet') . '.');
        }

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
