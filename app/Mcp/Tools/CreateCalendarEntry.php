<?php

namespace App\Mcp\Tools;

use App\ActivityLog;
use App\Calendar;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

/** The responsible person ("Verantwortlicher") stays empty: persons are no input of the tools. */
#[IsDestructive(false)]
class CreateCalendarEntry extends ClientTool
{
    protected string $name = 'create_calendar_entry';

    protected string $description = 'Creates one appointment (Termin) in the calendar of the Dienstplan, for example a meeting or a celebration. Everybody in the client can see it. '
        . 'Nobody can register for it: for that use create_service or create_training. Services and trainings are in the calendar anyway, never add them again. '
        . 'Each successful call with dry_run = false creates another appointment. ' . self::PREVIEW_HINT;

    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->max(255)->required()->description('Title, plain text, without names or contact data of persons.'),
            'date' => $schema->string()->required()->description('Start, format YYYY-MM-DD HH:MM, not before today, at most 3 years ahead.'),
            'end' => $schema->string()->description('End, format YYYY-MM-DD HH:MM, after the start, at most 31 days later.'),
            'location' => $schema->string()->max(255)->description('Place, plain text.'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    protected function run(Request $request): array
    {
        $input = $request->validate($this->periodRules() + ['title' => 'required|string|max:255', 'location' => 'nullable|string|max:255']);
        $calendar = new Calendar([
            'title' => $this->plainText($input['title']),
            'client_id' => Auth::user()->currentclient_id,
            'verantwortlicher' => '',
            'date' => $this->readDate($input['date']),
            'dateEnd' => $this->readDate($input['end'] ?? null),
            'location' => $this->plainText($input['location'] ?? null),
        ]);
        $this->ensurePeriod($calendar->date, $calendar->dateEnd);
        if ($calendar->title === null) {
            $this->fail('The title is missing. Nothing was created.');
        }

        $sameDay = Calendar::where('client_id', $calendar->client_id)->whereDate('date', $calendar->date)->count();
        $dryRun = $input['dry_run'] ?? true;
        if (!$dryRun) {
            DB::transaction(function () use ($calendar) {
                $calendar->save();
                $this->log(ActivityLog::ASSISTANT_CALENDAR_CREATED, $calendar);
            });
        }

        return [
            'result' => $dryRun ? self::PREVIEW_RESULT : 'The appointment was created. The responsible person is empty, the user can add it with the link.',
            'appointment' => ($calendar->exists ? ['id' => $calendar->id, 'link' => route('calendar.edit', $calendar->id)] : []) + [
                'date' => $calendar->date->format(self::DATE_FORMAT),
                'end' => $calendar->dateEnd?->format(self::DATE_FORMAT),
                'title' => $calendar->title,
                'location' => $calendar->location,
            ],
            'other_appointments_on_this_day' => $sameDay,
        ];
    }
}
