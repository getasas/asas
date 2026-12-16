<?php

declare(strict_types=1);

namespace Modules\Chat\Testing;

use App\Support\Testing\FixtureTable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Modules\Chat\Chat;
use Modules\Chat\Contracts\ChatRecord;

/**
 * For tests only: a chat record that needs no other module (its table is made on first use). The customer is
 * `customer_id`, the other participants are the user ids in `member_ids` (side `provider`), and `closed_at`
 * is the time the record reached its final state.
 */
final class ChatTestRecord extends Model implements ChatRecord
{
    public $timestamps = false;

    protected $table = 'chat_test_records';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['member_ids' => 'array', 'closed_at' => 'datetime'];
    }

    public static function register(): void
    {
        Relation::morphMap(['chat_test_record' => self::class]);
        Chat::register('chat_test_record', self::class);
    }

    /**
     * Makes the table. Call it at the start of a test, before anything is read: on MySQL a table created after the
     * test transaction took its first snapshot is refused with error 1412 ("Table definition has changed").
     */
    public static function ensureTable(): void
    {
        FixtureTable::ensure('chat_test_records', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->json('member_ids');
            $table->dateTime('closed_at')->nullable();
        });
    }

    /** @param  list<int>  $memberIds */
    public static function make(int $customerId, array $memberIds): self
    {
        self::ensureTable();

        self::register();

        return self::query()->forceCreate(['customer_id' => $customerId, 'member_ids' => $memberIds]);
    }

    // The resolver side (an instance of the model plays the resolver; the container makes a blank one).

    public function find(int $id): ?Model
    {
        return self::query()->find($id);
    }

    public function participants(Model $record): array
    {
        $people = [];

        foreach ((array) $record->member_ids as $id) {
            $people[(int) $id] = 'provider';
        }

        $people[(int) $record->customer_id] = 'customer';

        return $people;
    }

    public function recordsFor(int $userId): Builder
    {
        return self::query()->where('customer_id', $userId)->orWhereJsonContains('member_ids', $userId);
    }

    public function closedAt(Model $record): ?CarbonInterface
    {
        return $record->closed_at;
    }

    public function label(Model $record): string
    {
        return 'Test record #'.$record->getKey();
    }
}
