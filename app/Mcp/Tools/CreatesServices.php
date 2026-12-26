<?php

namespace App\Mcp\Tools;

use App\Actions\CreateService as CreateServiceAction;
use Carbon\Carbon;

/** Preview or creation of a service, for create_service and copy_service. */
trait CreatesServices
{
    protected $maxYearsAhead = 3;

    protected $maxDays = 31;

    protected function dateRules(): array
    {
        return [
            'date' => 'required|date_format:' . self::DATE_FORMAT . '|after_or_equal:today',
            'end' => 'nullable|date_format:' . self::DATE_FORMAT . '|after:date',
            'dry_run' => 'nullable|boolean',
        ];
    }

    protected function readDate($date)
    {
        return empty($date) ? null : Carbon::createFromFormat(self::DATE_FORMAT, $date);
    }

    /** @param  array  $attributes, $positions  as for App\Actions\CreateService */
    protected function previewOrCreate(array $attributes, array $positions, $dryRun): array
    {
        if ($attributes['date']->greaterThan(now()->addYears($this->maxYearsAhead))) {
            $this->fail('The date is more than ' . $this->maxYearsAhead . ' years ahead. Nothing was created.');
        }
        if ($attributes['dateEnd']?->greaterThan($attributes['date']->copy()->addDays($this->maxDays))) {
            $this->fail('The service would last longer than ' . $this->maxDays . ' days. Nothing was created. Give another end.');
        }

        if ($dryRun) {
            return [
                'result' => 'Preview only, nothing was created. Show it to the user and ask for the agreement.',
                'service' => [
                    'date' => $attributes['date']->format(self::DATE_FORMAT),
                    'end' => $attributes['dateEnd']?->format(self::DATE_FORMAT),
                    'location' => $attributes['location'],
                    'comment' => $attributes['comment'],
                    'hastoauthorize' => (bool) $attributes['hastoauthorize'],
                ],
                'positions_total' => count($positions),
                'positions' => $this->groupPositions($positions),
            ];
        }

        $service = app(CreateServiceAction::class)->create($attributes, $positions);

        return [
            'result' => 'The service was created.',
            'service' => $this->serviceData($service),
            'positions_total' => count($positions),
            'positions' => $this->groupPositions($positions),
        ];
    }
}
