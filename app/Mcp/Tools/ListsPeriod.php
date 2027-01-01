<?php

namespace App\Mcp\Tools;

use Carbon\Carbon;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Request;

/** Services or trainings of the client in a period, page by page. */
trait ListsPeriod
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->description('First day, format YYYY-MM-DD, can be in the past. Default: today.'),
            'to' => $schema->string()->description('Last day, format YYYY-MM-DD. Default: no end.'),
            'tag_ids' => $schema->array()->items($schema->integer())->description('Only entries with at least one of these tags, ids from list_options.'),
            'page' => $schema->integer()->min(1)->default(1)->description('Page of the result, see "pages" in the response.'),
            'per_page' => $schema->integer()->min(1)->max(50)->default(20)->description('Entries per page.'),
        ];
    }

    /** @param  string  $key  name of the list in the answer */
    protected function listPeriod(Request $request, Builder $query, $key, \Closure $data): array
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

        $page = $query->where('client_id', Auth::user()->currentclient_id)
            ->where('date', '>=', $from)
            ->when($to, fn ($query) => $query->where('date', '<=', $to))
            ->withTags($this->readTags($input))->withVisibleTags()
            ->orderBy('date')->orderBy('id')
            ->paginate($input['per_page'] ?? 20, ['*'], 'page', $input['page'] ?? 1);

        return [
            $key => collect($page->items())->map($data)->all(),
            'page' => $page->currentPage(),
            'pages' => $page->lastPage(),
            'total' => $page->total(),
        ];
    }
}
