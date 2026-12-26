<?php

namespace App\Mcp\Tools;

use App\Service;
use Carbon\Carbon;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ListServices extends ClientTool
{
    protected string $name = 'list_services';

    protected string $description = 'Lists the services of the client with the number of positions, without persons. '
        . 'Upcoming services (from today, next one first) or past services (latest first). Use get_service for the positions.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'period' => $schema->string()->enum(['upcoming', 'past'])->default('upcoming')->description('Which services to list.'),
            'page' => $schema->integer()->min(1)->default(1)->description('Page of the result, see "pages" in the response.'),
            'per_page' => $schema->integer()->min(1)->max(50)->default(20)->description('Services per page.'),
        ];
    }

    protected function run(Request $request): array
    {
        $input = $request->validate([
            'period' => 'nullable|in:upcoming,past',
            'page' => 'nullable|integer|min:1|max:100000',
            'per_page' => 'nullable|integer|min:1|max:50',
        ]);
        $past = ($input['period'] ?? null) == 'past';

        $services = Service::where('client_id', Auth::user()->currentclient_id)
            ->where('date', $past ? '<' : '>=', Carbon::today())
            ->orderBy('date', $past ? 'desc' : 'asc')->orderBy('id')
            ->withCount(['positions', 'openpositions', 'openpositions_required'])
            ->paginate($input['per_page'] ?? 20, ['*'], 'page', $input['page'] ?? 1);

        return [
            'services' => collect($services->items())->map(fn ($service) => $this->serviceData($service) + [
                'positions' => $service->positions_count,
                'free_positions' => $service->openpositions_count,
                'free_required_positions' => $service->openpositions_required_count,
            ])->all(),
            'page' => $services->currentPage(),
            'pages' => $services->lastPage(),
            'total' => $services->total(),
        ];
    }
}
