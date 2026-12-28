<?php

namespace Tests\Feature\Concerns;

use App\Client;
use App\Position;
use App\Qualification;
use App\Service;
use App\Training;
use App\User;

/** Services, trainings and what belongs to them, saved without a form. */
trait MakesServices
{
    protected function make($class, array $attributes)
    {
        $model = new $class();
        $model->forceFill($attributes)->save();

        return $model;
    }

    /** A date as the forms send it, in the format that the request accepts. */
    protected function formDate($date)
    {
        $format = \Illuminate\Support\Str::between((new \App\Http\Requests\StoreCalendarRequest())->rules()['date'], 'date_format:', '|');

        return \Illuminate\Support\Carbon::parse($date)->format($format);
    }

    protected function makeQualification(Client $client, $name, array $attributes = [])
    {
        return $this->make(Qualification::class, $attributes + ['client_id' => $client->id, 'name' => $name, 'short' => $name, 'isservicedefault' => false, 'defaultcount' => 0]);
    }

    protected function qualify(User $user, Qualification $qualification)
    {
        $this->make(\App\Qualification_user::class, ['user_id' => $user->id, 'qualification_id' => $qualification->id]);
    }

    protected function makeService(Client $client, array $attributes = [])
    {
        return $this->make(Service::class, $attributes + ['client_id' => $client->id, 'date' => now()->addDays(3), 'comment' => 'Dienst', 'location' => 'Ort', 'hastoauthorize' => true]);
    }

    protected function makeTraining(Client $client, array $attributes = [])
    {
        return $this->make(Training::class, $attributes + ['client_id' => $client->id, 'date' => now()->addDays(3), 'title' => 'Fortbildung', 'content' => 'Inhalt', 'location' => 'Ort']);
    }

    /** A free position in a service or training. */
    protected function makePosition($parent, Qualification $qualification, array $attributes = [])
    {
        return $this->make(Position::class, $attributes + [$parent instanceof Service ? 'service_id' : 'training_id' => $parent->id, 'qualification_id' => $qualification->id, 'requiredposition' => false, 'comment' => '']);
    }
}
