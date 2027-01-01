<?php

namespace App\Mcp\Tools;

use App\ActivityLog;
use App\Actions\CreateService as CreateServiceAction;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive(false)]
class AddPositions extends ClientTool
{
    use ReadsPositions;

    protected string $name = 'add_positions';

    protected string $description = 'Adds free positions to an existing service that is today or in the future. Existing positions stay as they are. '
        . 'A service can have at most ' . self::MAX_POSITIONS_OF_SERVICE . ' positions. '
        . 'All or nothing: after an error nothing was created. Each successful call adds the positions again. ' . self::PREVIEW_HINT;

    public function schema(JsonSchema $schema): array
    {
        return [
            'service_id' => $schema->integer()->required()->description('Id from list_services.'),
            'positions' => $this->positionsSchema($schema),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    protected function run(Request $request): array
    {
        $input = $request->validate(['service_id' => 'required|integer', 'dry_run' => 'nullable|boolean'] + $this->positionsRules());
        $service = $this->findService($input['service_id']);
        $positions = $this->readPositions($input['positions']);
        $dryRun = $input['dry_run'] ?? true;

        return $this->lockService($service, function () use ($service, $positions, $dryRun) {
            $existing = $service->positions()->lockForUpdate()->count();
            if ($existing + count($positions) > self::MAX_POSITIONS_OF_SERVICE) {
                $this->fail('The service already has ' . $existing . ' positions, at most ' . self::MAX_POSITIONS_OF_SERVICE . ' are possible. Nothing was added.');
            }

            if (!$dryRun) {
                app(CreateServiceAction::class)->addPositions($service, $positions);
                $this->log(ActivityLog::ASSISTANT_CHANGED, $service, count($positions) . ' Positionen ergänzt');
            }

            return [
                'result' => $dryRun ? self::PREVIEW_RESULT : 'The positions were added.',
                'service' => $this->serviceData($service),
                'positions_before' => $existing,
                'added_total' => count($positions),
                'added' => $this->groupPositions($positions),
            ];
        });
    }
}
