<?php

namespace App\Mcp\Tools;

use App\ActivityLog;
use App\Actions\CreateTraining as CreateTrainingAction;
use App\Tag;
use App\Training;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Preview or creation of a training, for create_training and copy_training. */
trait CreatesTrainings
{
    use HandlesTrainings;

    /** @param  string  $default  what happens without the texts */
    protected function textSchema(JsonSchema $schema, $default): array
    {
        return [
            'location' => $schema->string()->max(255)->description('Place of the training, plain text.' . $default),
            'description' => $schema->string()->max(10000)->description('Description of the training, plain text, line breaks are kept. Without names or contact data of persons.' . $default),
        ];
    }

    protected function trainingRules(): array
    {
        return $this->periodRules() + [
            'title' => 'nullable|string|max:255',
            'location' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:10000',
        ];
    }

    /**
     * The description is stored as HTML. The editor and the mails decode its entities again, so a tag must not get through
     * encoded, not even without the semicolon.
     */
    protected function descriptionHtml($text)
    {
        return collect(preg_split('/\R/u', (string) $text))->map(function ($line) {
            do {
                $before = $line;
                $line = $this->plainText(html_entity_decode(preg_replace('/&(lt|gt|#\d+|#x[0-9a-f]+);?/i', '&$1;', (string) $line), ENT_QUOTES | ENT_HTML5));
            } while ($line !== $before);

            return $line;
        })->filter(fn ($line) => $line !== null)->map(fn ($line) => '<p>' . e($line) . '</p>')->implode("\n");
    }

    /** @param  array  $attributes, $positions, $tags  as for App\Actions\CreateTraining */
    protected function previewOrCreate(array $attributes, array $positions, array $tags, $dryRun): array
    {
        $this->ensurePeriod($attributes['date'], $attributes['dateEnd']);
        if ($attributes['title'] === null) {
            $this->fail('The title is missing. Nothing was created.');
        }

        $sameDay = Training::where('client_id', Auth::user()->currentclient_id)->whereDate('date', $attributes['date'])->count();
        if ($dryRun) {
            $training = (new Training($attributes))->setRelation('tags', Tag::selectable()->whereIn('id', $tags)->get());
        } else {
            $training = DB::transaction(function () use ($attributes, $positions, $tags) {
                $training = app(CreateTrainingAction::class)->create($attributes, $positions, $tags);
                $this->log(ActivityLog::ASSISTANT_TRAINING_CREATED, $training, count($positions) . ' Positionen angelegt');

                return $training;
            });
        }

        return [
            'result' => $dryRun ? self::PREVIEW_RESULT : 'The training was created.',
            'training' => $this->trainingData($training),
            'mail' => 'No mail to the members is planned. The user can set a date for it in the Dienstplan.',
            'other_trainings_on_this_day' => $sameDay,
            'positions' => $this->trainingPositions($positions),
        ];
    }
}
