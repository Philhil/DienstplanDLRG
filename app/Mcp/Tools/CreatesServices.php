<?php

namespace App\Mcp\Tools;

use App\ActivityLog;
use App\Actions\CreateService as CreateServiceAction;
use App\Service;
use App\Tag;
use Carbon\Carbon;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Preview or creation of a service, for create_service and copy_service. */
trait CreatesServices
{
    protected $maxYearsAhead = 3;

    protected $maxDays = 31;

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
        return [
            'date' => 'required|date_format:' . self::DATE_FORMAT . '|after_or_equal:today',
            'end' => 'nullable|date_format:' . self::DATE_FORMAT . '|after:date',
            'location' => 'nullable|string|max:255',
            'comment' => 'nullable|string|max:2000',
            'dry_run' => 'nullable|boolean',
        ];
    }

    protected function readDate($date)
    {
        return empty($date) ? null : Carbon::createFromFormat(self::DATE_FORMAT, $date);
    }

    /** @param  array  $attributes, $positions, $tags  as for App\Actions\CreateService */
    protected function previewOrCreate(array $attributes, array $positions, array $tags, $dryRun): array
    {
        if ($attributes['date']->greaterThan(now()->addYears($this->maxYearsAhead))) {
            $this->fail('The date is more than ' . $this->maxYearsAhead . ' years ahead. Nothing was created.');
        }
        if ($attributes['dateEnd']?->greaterThan($attributes['date']->copy()->addDays($this->maxDays))) {
            $this->fail('The service would last longer than ' . $this->maxDays . ' days. Nothing was created. Give another end.');
        }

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
