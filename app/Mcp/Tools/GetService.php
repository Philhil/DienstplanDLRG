<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class GetService extends ClientTool
{
    protected string $name = 'get_service';

    protected string $description = 'Shows one service with all its positions, equal positions as one line with their ids. '
        . 'A position is only "free" or "assigned", never who has it. Comments are not given, only whether there is one.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'service_id' => $schema->integer()->required()->description('Id from list_services.'),
        ];
    }

    protected function run(Request $request): array
    {
        $service = $this->findService($request->validate(['service_id' => 'required|integer'])['service_id']);
        $positions = $service->positions()->orderBy('id')->get();

        return [
            'service' => $this->serviceData($service),
            'positions_total' => $positions->count(),
            'positions' => $this->groupPositions($positions),
        ];
    }
}
