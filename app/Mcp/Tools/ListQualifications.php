<?php

namespace App\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ListQualifications extends ClientTool
{
    protected string $name = 'list_qualifications';

    protected string $description = 'Lists all qualifications of the client with their ids. The ids are needed to create positions.';

    protected function run(Request $request): array
    {
        return ['qualifications' => $this->qualifications()->map(fn ($qualification) => [
            'id' => $qualification->id,
            'name' => $qualification->name,
            'short' => $qualification->short,
            'required_by_default' => (bool) $qualification->defaultrequiredasposition,
        ])->all()];
    }
}
