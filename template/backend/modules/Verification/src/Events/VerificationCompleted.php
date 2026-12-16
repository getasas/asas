<?php

namespace Modules\Verification\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Verification\Models\Verification;

class VerificationCompleted
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Verification $verification) {}
}
