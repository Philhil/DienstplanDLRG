<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class GetService extends ClientTool
{
    protected string $name = 'get_service';

    protected string $description = 'Shows one service with all its positions. For each position only "occupied" or "free" is given, never who has it.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'service_id' => $schema->integer()->required()->description('Id from list_services.'),
        ];
    }

    protected function run(Request $request): array
    {
        $service = $this->findService($request->validate(['service_id' => 'required|integer'])['service_id']);

        return [
            'service' => $this->serviceData($service),
            'positions' => $service->positions()->with('qualification')->orderBy('id')->get()->map(fn ($position) => [
                'qualification_id' => $position->qualification_id,
                'qualification' => $position->qualification?->name,
                'required' => (bool) $position->requiredposition,
                'comment' => $position->comment,
                'status' => is_null($position->user_id) ? 'free' : 'occupied',
            ])->all(),
        ];
    }
}
