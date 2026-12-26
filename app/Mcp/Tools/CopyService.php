<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive(false)]
class CopyService extends ClientTool
{
    use CreatesServices;

    protected string $name = 'copy_service';

    protected string $description = 'Creates a new service on another date from an existing (also past) one. Copies positions, location, comment and duration, '
        . 'but no persons: all positions of the new service are free. Call it with dry_run = true first and show the preview to the user. '
        . 'Each successful call without dry_run creates another service.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'service_id' => $schema->integer()->required()->description('Id of the service to copy, from list_services.'),
            'date' => $schema->string()->required()->description('Start of the new service, format YYYY-MM-DD HH:MM, not before today, at most 3 years ahead.'),
            'end' => $schema->string()->description('End of the new service, format YYYY-MM-DD HH:MM. At most 31 days after the start. Default: same duration as the copied service.'),
            'dry_run' => $schema->boolean()->default(false)->description('true: only check the data and return a preview, nothing is created.'),
        ];
    }

    protected function run(Request $request): array
    {
        $input = $request->validate(['service_id' => 'required|integer'] + $this->dateRules());
        $source = $this->findService($input['service_id']);

        $positions = $source->positions()->whereIn('qualification_id', $this->qualifications()->pluck('id'))->orderBy('id')->get()
            ->map(fn ($position) => [
                'qualification_id' => $position->qualification_id,
                'requiredposition' => $position->requiredposition,
                'user_id' => null,
                'comment' => $this->plainText($position->comment),
                'service_focal' => 0,
            ])->all();
        if (!$positions) {
            $this->fail('The service has no positions that could be copied. Nothing was created.');
        }
        if (count($positions) > self::MAX_POSITIONS) {
            $this->fail('The service has ' . count($positions) . ' positions, at most ' . self::MAX_POSITIONS . ' are possible per call. Nothing was created.');
        }

        $date = $this->readDate($input['date']);
        $end = $this->readDate($input['end'] ?? null);
        if (!$end && $source->dateEnd) {
            $end = $date->copy()->add($source->date->diff($source->dateEnd));
        }

        return ['copied_from' => $this->serviceData($source)] + $this->previewOrCreate([
            'date' => $date,
            'dateEnd' => $end,
            'location' => $this->plainText($source->location),
            'comment' => $this->plainText($source->comment),
            'hastoauthorize' => $source->hastoauthorize,
        ], $positions, $input['dry_run'] ?? false);
    }
}
