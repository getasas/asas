<?php

declare(strict_types=1);

namespace Modules\Payments\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Payments\Support\PayloadScrubber;

/**
 * Strips stored webhook payloads the way new ones are stored (PayloadScrubber::strip): webhook secrets and
 * personal data removed from payment_events.payload. Payloads stored before 0.1.3 kept them (Moyasar's
 * `secret_token` among them). A second run changes nothing. The migration of 0.1.3 runs it once.
 *
 * Rotate the webhook secret at the gateway as well: the old value may still sit in backups and logs.
 */
class ScrubWebhookSecretsCommand extends Command
{
    protected $signature = 'payments:scrub-webhook-secrets {--chunk=500 : Rows read per query}';

    protected $description = 'Remove webhook secrets and personal data from stored payment webhook payloads';

    public function handle(): int
    {
        $this->info('Scrubbed '.self::scrubAll(max(1, (int) $this->option('chunk'))).' webhook event(s).');

        return self::SUCCESS;
    }

    /** Returns the number of rows changed. A query builder, not the model: payment_events is append-only for models. */
    public static function scrubAll(int $chunk = 500): int
    {
        $changed = 0;

        DB::table('payment_events')->select(['id', 'payload'])->whereNotNull('payload')->chunkById($chunk, function ($rows) use (&$changed): void {
            foreach ($rows as $row) {
                $payload = json_decode((string) $row->payload, true);

                if (! is_array($payload)) {
                    continue;
                }

                $stripped = PayloadScrubber::strip($payload);

                if ($stripped !== $payload) {
                    DB::table('payment_events')->where('id', $row->id)->update(['payload' => json_encode($stripped, JSON_UNESCAPED_UNICODE)]);
                    $changed++;
                }
            }
        });

        return $changed;
    }
}
