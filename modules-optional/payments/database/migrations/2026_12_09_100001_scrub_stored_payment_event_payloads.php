<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Modules\Payments\Console\ScrubWebhookSecretsCommand;

/**
 * 0.1.3: payloads stored by 0.1.2 and earlier kept webhook secrets (Moyasar's `secret_token`) and personal data.
 * Strip them once on upgrade. Nothing to undo: what was removed is not wanted back.
 */
return new class extends Migration
{
    public function up(): void
    {
        ScrubWebhookSecretsCommand::scrubAll();
    }

    public function down(): void {}
};
