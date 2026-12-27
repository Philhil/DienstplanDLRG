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

    protected string $description = 'Lists the services of the client in a period, sorted by date, with their tags and the number of positions. '
        . 'Title, comment and location are not given: identify a service by its date and tags or let the user open the link. Use get_service for the positions.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->description('First day, format YYYY-MM-DD, can be in the past. Default: today.'),
            'to' => $schema->string()->description('Last day, format YYYY-MM-DD. Default: no end.'),
            'tag_ids' => $schema->array()->items($schema->integer())->description('Only services with at least one of these tags, ids from list_options.'),
            'page' => $schema->integer()->min(1)->default(1)->description('Page of the result, see "pages" in the response.'),
            'per_page' => $schema->integer()->min(1)->max(50)->default(20)->description('Services per page.'),
        ];
    }

    protected function run(Request $request): array
    {
        $input = $request->validate($this->tagRules() + [
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
            'page' => 'nullable|integer|min:1|max:100000',
            'per_page' => 'nullable|integer|min:1|max:50',
        ]);
        $from = Carbon::parse($input['from'] ?? 'today');
        $to = empty($input['to']) ? null : Carbon::parse($input['to'])->endOfDay();
        if ($to && $to->isBefore($from)) {
            $this->fail('"to" is before "from". Without "from" the list starts today.');
        }

        $services = Service::where('client_id', Auth::user()->currentclient_id)
            ->where('date', '>=', $from)
            ->when($to, fn ($query) => $query->where('date', '<=', $to))
            ->withTags($this->readTags($input))->withVisibleTags()
            ->orderBy('date')->orderBy('id')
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
