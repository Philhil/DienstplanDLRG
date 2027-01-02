<?php

namespace App\Jobs;

use App\Client;
use App\NotificationSetting;
use App\Push;
use App\Service;
use App\Training;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/** Announces everything that was created in a client within some minutes at once. Until then it is remembered in the cache. */
class PushCreated implements ShouldQueue
{
    use Queueable;

    const MINUTES = 10;

    public $deleteWhenMissingModels = true;

    /** Waits before another try after an error, in seconds. */
    public $backoff = 30;

    /** @param  string  $type  SERVICE_CREATED or TRAINING */
    public function __construct(private $type, private Client $client)
    {
    }

    /** @param  Service|Training  $item  just created by the user who is logged in */
    public static function add($item)
    {
        $type = $item instanceof Service ? NotificationSetting::SERVICE_CREATED : NotificationSetting::TRAINING;
        $creator = Auth::id();

        Push::later(function () use ($type, $item, $creator) {
            $job = new self($type, $item->client);
            if ($job->remember([$item->id => $creator])) {
                dispatch($job->delay(now()->addMinutes(self::MINUTES)));
            }
        });
    }

    public function handle()
    {
        //from here on something new starts a new job
        $creators = $this->locked(fn () => Cache::pull($this->key()))['creators'] ?? [];
        if (!$creators || !Push::enabled()) {
            return;
        }

        try {
            $query = $this->type == NotificationSetting::SERVICE_CREATED
                ? Service::query()
                : Training::whereNull('sendbydatetime'); //the others are announced by SendTrainingInfo
            $items = $query->where('client_id', $this->client->id)->whereKey(array_keys($creators))->where('date', '>', now())->get();
            Push::announce($this->type, $this->client, $items, $creators);
        } catch (\Throwable $e) {
            $this->remember($creators); //for the next try

            throw $e;
        }
    }

    /** @return bool whether a job is needed: nothing was waiting, or its job is overdue and maybe lost */
    private function remember(array $creators)
    {
        return $this->locked(function () use ($creators) {
            $waiting = Cache::get($this->key());
            $needsJob = !$waiting || $waiting['due'] < now()->subMinutes(self::MINUTES)->timestamp;
            Cache::put($this->key(), [
                'due' => $needsJob ? now()->addMinutes(self::MINUTES)->timestamp : $waiting['due'],
                'creators' => ($waiting['creators'] ?? []) + $creators,
            ], now()->addWeek());

            return $needsJob;
        });
    }

    private function locked(callable $callback)
    {
        return Cache::lock($this->key() . '-lock', 10)->block(5, $callback);
    }

    private function key()
    {
        return 'push-created-' . $this->type . '-' . $this->client->id;
    }
}
