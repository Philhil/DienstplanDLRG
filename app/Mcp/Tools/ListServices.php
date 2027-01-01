<?php

namespace App\Mcp\Tools;

use App\Service;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ListServices extends ClientTool
{
    use ListsPeriod;

    protected string $name = 'list_services';

    protected string $description = 'Lists the services of the client in a period, sorted by date, with location, comment, tags and the number of positions. '
        . 'Use get_service for the positions.';

    protected function run(Request $request): array
    {
        $services = Service::withCount(['positions', 'openpositions', 'openpositions_required']);

        return $this->listPeriod($request, $services, 'services', fn ($service) => $this->serviceData($service) + [
            'positions' => $service->positions_count,
            'free_positions' => $service->openpositions_count,
            'free_required_positions' => $service->openpositions_required_count,
        ]);
    }
}
