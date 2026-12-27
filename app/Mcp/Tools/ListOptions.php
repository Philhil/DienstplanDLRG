<?php

namespace App\Mcp\Tools;

use App\Tag;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ListOptions extends ClientTool
{
    protected string $name = 'list_options';

    protected string $description = 'Lists the qualifications and the tags of the client with their ids. The other tools need these ids.';

    protected function run(Request $request): array
    {
        return [
            'qualifications' => $this->qualifications()->map(fn ($qualification) => [
                'id' => $qualification->id,
                'name' => $qualification->name,
                'short' => $qualification->short,
                'required_by_default' => (bool) $qualification->defaultrequiredasposition,
            ])->all(),
            'tags' => Tag::selectable()->get()->map(fn ($tag) => [
                'id' => $tag->id,
                'name' => $tag->name,
                'internal' => $tag->internal,
            ])->all(),
        ];
    }
}
