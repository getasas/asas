<?php

namespace Tests\Unit;

use App\Models\User;
use App\Observers\UserObserver;
use Modules\Media\Models\Media;
use Modules\Media\Observers\MediaObserver;
use Tests\TestCase;

class ObserversRegisteredTest extends TestCase
{
    public function test_every_observer_method_is_wired_to_its_model_event(): void
    {
        $pairs = [
            User::class  => UserObserver::class,
            Media::class => MediaObserver::class,
        ];

        foreach ($pairs as $model => $observer) {
            new $model;
            $events = array_intersect(
                (new $model)->getObservableEvents(),
                get_class_methods($observer)
            );

            $this->assertNotEmpty($events, "{$observer} defines no model events");

            foreach ($events as $event) {
                $this->assertTrue(
                    $model::getEventDispatcher()->hasListeners("eloquent.{$event}: {$model}"),
                    "{$model} is not listening for {$event}"
                );
            }
        }
    }
}
