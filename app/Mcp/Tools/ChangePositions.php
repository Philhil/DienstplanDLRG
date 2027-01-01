<?php

namespace App\Mcp\Tools;

use App\ActivityLog;
use App\PositionCandidature;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsDestructive]
#[IsIdempotent]
class ChangePositions extends ClientTool
{
    protected string $name = 'change_positions';

    protected string $description = 'Sets the qualification, the required flag or the comment of many positions of one service at once. Only for services today or in the future. '
        . 'All given positions get the same new values, values that are not given stay. The old values are lost. All or nothing: after an error nothing was changed. '
        . self::PREVIEW_HINT;

    public function schema(JsonSchema $schema): array
    {
        return [
            'service_id' => $schema->integer()->required()->description('Id from list_services.'),
            'position_ids' => $schema->array()->items($schema->integer())->min(1)->max(self::MAX_POSITIONS)->required()
                ->description('Exactly the positions to change, "position_ids" from get_service. At most ' . self::MAX_POSITIONS . ' per call.'),
            'qualification_id' => $schema->integer()->description('New qualification, id from list_options. Only for free positions nobody has applied for.'),
            'required' => $schema->boolean()->description('true: must be filled for the service, false: optional.'),
            'comment' => $schema->string()->max(190)->description('New comment, plain text without names or contact data of persons. An empty text removes the comment.'),
            'dry_run' => $this->dryRunSchema($schema),
        ];
    }

    protected function run(Request $request): array
    {
        $input = $request->validate([
            'service_id' => 'required|integer',
            'position_ids' => 'required|array|list|min:1|max:' . self::MAX_POSITIONS,
            'position_ids.*' => 'integer',
            'qualification_id' => 'nullable|integer',
            'required' => 'nullable|boolean',
            'comment' => 'nullable|string|max:190',
            'dry_run' => 'nullable|boolean',
        ]);

        //null counts as "not given", assistants like to send it for every field they do not use
        $new = [];
        if (isset($input['qualification_id'])) {
            $this->ensureQualifications([$input['qualification_id']]);
            $new['qualification_id'] = (int) $input['qualification_id'];
        }
        if (isset($input['required'])) {
            $new['requiredposition'] = (int) $input['required'];
        }
        if (isset($input['comment'])) {
            $new['comment'] = $this->plainText($input['comment']);
        }
        if (!$new) {
            $this->fail('Nothing to change: give qualification_id, required or comment.');
        }

        $service = $this->findService($input['service_id']);
        $ids = array_values(array_unique($input['position_ids']));

        return $this->lockService($service, function () use ($service, $ids, $new, $input) {
            $positions = $service->positions()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $unknown = array_diff($ids, $positions->pluck('id')->all());
            if ($unknown) {
                $this->fail('The service has no positions with these ids: ' . implode(', ', $unknown) . '. Nothing was changed.');
            }

            //a person would get another task without knowing it
            if (isset($new['qualification_id'])) {
                $fixed = $positions->where('qualification_id', '!=', $new['qualification_id'])->filter(fn ($position) => $position->user_id !== null
                    || PositionCandidature::where('position_id', $position->id)->exists());
                if ($fixed->isNotEmpty()) {
                    $this->fail('The qualification can only be changed for free positions nobody has applied for, not for these: '
                        . $fixed->pluck('id')->implode(', ') . '. Nothing was changed. The user can do it in the Dienstplan.');
                }
            }

            $before = $this->groupPositions($positions);
            $replacedComments = array_key_exists('comment', $new)
                ? $positions->filter(fn ($position) => (string) $position->comment !== '' && $position->comment !== $new['comment'])->count() : 0;
            foreach ($positions as $position) {
                $position->forceFill($new);
            }
            $changed = $positions->filter->isDirty();

            $dryRun = $input['dry_run'] ?? true;
            if (!$dryRun && $changed->isNotEmpty()) {
                $changed->each->save();
                $fields = ['qualification_id' => 'Qualifikation', 'requiredposition' => 'Pflicht', 'comment' => 'Bemerkung'];
                $this->log(ActivityLog::ASSISTANT_CHANGED, $service, $changed->count() . ' Positionen geändert (' . implode(', ', array_intersect_key($fields, $new)) . ')');
            }

            return [
                'result' => $dryRun ? self::PREVIEW_RESULT : 'The positions were changed.',
                'service' => $this->serviceData($service),
                'changed_total' => $changed->count(),
                'existing_comments_lost' => $replacedComments,
                'before' => $before,
                'after' => $this->groupPositions($positions),
            ];
        });
    }
}
