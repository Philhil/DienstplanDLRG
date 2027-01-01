<?php

namespace App\Mcp\Tools;

use App\ActivityLog;
use App\Actions\CreateService as CreateServiceAction;
use App\Service;
use App\Tag;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Preview or creation of a service, for create_service and copy_service. */
trait CreatesServices
{
    /** @param  string  $default  what happens without the texts */
    protected function textSchema(JsonSchema $schema, $default): array
    {
        return [
            'location' => $schema->string()->max(255)->description('Place of the service, plain text.' . $default),
            'comment' => $schema->string()->max(2000)->description('Title or remark of the service, plain text in one line, without names or contact data of persons.' . $default),
        ];
    }

    protected function serviceRules(): array
    {
        return $this->periodRules() + [
            'location' => 'nullable|string|max:255',
            'comment' => 'nullable|string|max:2000',
        ];
    }

    /** @param  array  $attributes, $positions, $tags  as for App\Actions\CreateService */
    protected function previewOrCreate(array $attributes, array $positions, array $tags, $dryRun): array
    {
        $this->ensurePeriod($attributes['date'], $attributes['dateEnd']);

        $sameDay = Service::where('client_id', Auth::user()->currentclient_id)->whereDate('date', $attributes['date'])->count();
        if ($dryRun) {
            $service = (new Service($attributes))->setRelation('tags', Tag::selectable()->whereIn('id', $tags)->get());
        } else {
            $service = DB::transaction(function () use ($attributes, $positions, $tags) {
                $service = app(CreateServiceAction::class)->create($attributes, $positions, $tags);
                $this->log(ActivityLog::ASSISTANT_CREATED, $service, count($positions) . ' Positionen angelegt');

                return $service;
            });
        }

        return [
            'result' => $dryRun ? self::PREVIEW_RESULT : 'The service was created.',
            'service' => $this->serviceData($service),
            'other_services_on_this_day' => $sameDay,
            'positions_total' => count($positions),
            'positions' => $this->groupPositions($positions),
        ];
    }
}
