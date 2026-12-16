<?php

declare(strict_types=1);

namespace Modules\Chat;

use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Modules\Chat\Listeners\NotifyAboutMessage;
use Modules\Chat\Models\Message;
use Modules\Chat\Models\Thread;

class ChatServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return dirname(__DIR__);
    }

    protected function moduleName(): string
    {
        return 'chat';
    }

    public function boot(): void
    {
        $this->assertOptions();

        parent::boot();

        // Each module registers its own morph aliases (docs/MODULE-CONVENTIONS.md). Attachments are Media rows of a chat_message.
        Relation::morphMap(['chat_thread' => Thread::class, 'chat_message' => Message::class]);

        Event::subscribe(NotifyAboutMessage::class);

        // Links to other modules (links/<module>/ copied in by the kit when both are installed): each registers its record.
        foreach (['Modules\\Chat\\Links\\BookingLink'] as $link) {
            if (class_exists($link)) {
                $link::register();
            }
        }
    }

    /** Refused at boot, with the reason, like bookings and payments do: an option that cannot work. */
    private function assertOptions(): void
    {
        $notify = (string) config('chat.notify', 'private');

        if (! in_array($notify, ['private', 'preview', 'off'], true)) {
            throw new \RuntimeException("CHAT_NOTIFY must be private, preview or off (got [{$notify}]).");
        }

        if (! in_array((string) config('chat.attachments', 'on'), ['on', 'off'], true)) {
            throw new \RuntimeException('CHAT_ATTACHMENTS must be on or off.');
        }
    }
}
