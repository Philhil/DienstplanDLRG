<?php

namespace App\Mcp\Tools;

use App\Actions\CreateService as CreateServiceAction;
use App\Service;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive(false)]
class AddPositions extends ClientTool
{
    use ReadsPositions;

    protected string $name = 'add_positions';

    protected string $description = 'Adds free positions to an existing service that is today or in the future. Existing positions stay as they are. '
        . 'A service can have at most ' . self::MAX_POSITIONS_OF_SERVICE . ' positions. '
        . 'All or nothing: after an error nothing was created. Each successful call adds the positions again.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'service_id' => $schema->integer()->required()->description('Id from list_services.'),
            'positions' => $this->positionsSchema($schema),
        ];
    }

    protected function run(Request $request): array
    {
        $input = $request->validate(['service_id' => 'required|integer'] + $this->positionsRules());

        $service = $this->findService($input['service_id']);
        if ($service->date->isBefore(today()) || $service->finalized_at) {
            $this->fail('The service is in the past or already closed, positions cannot be added.');
        }

        $positions = $this->readPositions($input['positions']);
        DB::transaction(function () use ($service, $positions) {
            //calls at the same time have to wait, so that they cannot exceed the limit together
            Service::whereKey($service->id)->lockForUpdate()->first();
            $existing = $service->positions()->lockForUpdate()->count();
            if ($existing + count($positions) > self::MAX_POSITIONS_OF_SERVICE) {
                $this->fail('The service already has ' . $existing . ' positions, at most ' . self::MAX_POSITIONS_OF_SERVICE . ' are possible. Nothing was added.');
            }

            app(CreateServiceAction::class)->addPositions($service, $positions);
        });

        return [
            'result' => 'The positions were added.',
            'service' => $this->serviceData($service),
            'added_total' => count($positions),
            'added' => $this->groupPositions($positions),
            'positions_total' => $service->positions()->count(),
        ];
    }
}
