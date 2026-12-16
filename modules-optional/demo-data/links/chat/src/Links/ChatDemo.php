<?php

declare(strict_types=1);

namespace Modules\DemoData\Links;

use Modules\Chat\Services\ChatService;
use Modules\DemoData\Contracts\DemoLink;
use Modules\DemoData\DemoContext;

/** demo-data + chat: a short conversation between a customer and the provider on an upcoming demo booking (ChatService). */
final class ChatDemo implements DemoLink
{
    public function __construct(private readonly ChatService $chat) {}

    public function name(): string
    {
        return 'chat';
    }

    public function run(DemoContext $demo): void
    {
        $booking = $demo->bookings['accepted-1'] ?? null;

        if ($booking === null || ! class_exists('Modules\\Chat\\Links\\BookingLink')) {
            $demo->note('No chat: there is no demo booking to talk about.');

            return;
        }

        $customer = $demo->users['customer1'];
        $owner    = $demo->users['owner1'];
        $id       = (int) $booking->getKey();

        $this->chat->send($customer, 'booking', $id, 'السلام عليكم، هل أستطيع الحضور قبل الموعد بعشر دقائق؟');
        $this->chat->send($owner, 'booking', $id, 'وعليكم السلام، أهلا بك. نعم تفضل، المكان جاهز.');
        $this->chat->send($customer, 'booking', $id, 'Thank you, see you tomorrow.');

        $demo->mark($this->chat->thread('booking', $id));
        $demo->note('A chat of 3 messages on the accepted booking of customer1 at the Riyadh provider.');
    }
}
