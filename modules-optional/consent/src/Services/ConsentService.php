<?php

declare(strict_types=1);

namespace Modules\Consent\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Consent\Exceptions\ConsentException;
use Modules\Consent\Models\ConsentAcceptance;
use Modules\Consent\Models\ConsentDocument;

/**
 * The rules of consent.
 *
 * Current version: the latest published one of a kind (what is shown).
 * Floor: the latest published version of a kind that asks for acceptance (the first one always does). A user
 * satisfies the kind with an acceptance of the floor or of any later version, so a small correction published
 * without "accept again" blocks nobody. With nothing published, nothing is asked.
 */
class ConsentService
{
    /** @return Collection<string, ConsentDocument> the current version of each published kind */
    public function current(): Collection
    {
        return ConsentDocument::query()->published()->orderBy('number')->get()->toBase()->keyBy('kind')->sortKeys();
    }

    /** @return array<string, int> kind => floor number */
    public function floors(): array
    {
        return ConsentDocument::query()->published()->where('requires_acceptance', true)
            ->groupBy('kind')->selectRaw('kind, max(number) as floor')->pluck('floor', 'kind')
            ->map(fn ($n): int => (int) $n)->all();
    }

    /** @return list<string> the kinds this user must still accept */
    public function pendingKinds(int $userId): array
    {
        $floors = $this->floors();

        if ($floors === []) {
            return [];
        }

        $accepted = ConsentAcceptance::query()->where('user_id', $userId)
            ->groupBy('kind')->selectRaw('kind, max(number) as latest')->pluck('latest', 'kind');

        return array_values(array_filter(array_keys($floors), fn (string $kind): bool => (int) ($accepted[$kind] ?? 0) < $floors[$kind]));
    }

    /**
     * The kinds a set of version ids does not satisfy (the sign-up check: nothing is stored).
     *
     * @param  array<int, mixed>  $ids
     * @return list<string>
     */
    public function missingFrom(array $ids): array
    {
        $documents = $this->publishedByIds($ids);
        $missing   = [];

        foreach ($this->floors() as $kind => $floor) {
            if (! $documents->contains(fn (ConsentDocument $d): bool => $d->kind === $kind && $d->number >= $floor)) {
                $missing[] = $kind;
            }
        }

        return $missing;
    }

    /**
     * What a signed-in user accepts. Every id must be a published version that still counts.
     *
     * @param  array<int, mixed>  $ids
     */
    public function accept(int $userId, array $ids): void
    {
        $documents = $this->publishedByIds($ids);

        if ($documents->count() !== count(array_unique(array_map('intval', $ids)))) {
            throw ConsentException::unknownDocument();
        }

        $floors = $this->floors();

        if ($documents->contains(fn (ConsentDocument $d): bool => $d->number < ($floors[$d->kind] ?? 0))) {
            throw ConsentException::outdated();
        }

        foreach ($documents as $document) {
            $this->record($userId, $document, 'app');
        }
    }

    /**
     * The versions a new user saw and ticked at sign-up. Unknown ids are skipped: sign-up never fails here,
     * and the gate asks for whatever is still missing.
     *
     * @param  array<int, mixed>  $ids
     */
    public function recordSignup(int $userId, array $ids): void
    {
        foreach ($this->publishedByIds($ids) as $document) {
            $this->record($userId, $document, 'signup');
        }
    }

    /** A published version never changes, so publishing is final. */
    public function publish(ConsentDocument $document, ?int $adminId): ConsentDocument
    {
        return DB::transaction(function () use ($document, $adminId): ConsentDocument {
            $document = ConsentDocument::query()->lockForUpdate()->findOrFail($document->getKey());

            if ($document->isPublished()) {
                throw ConsentException::published();
            }

            // The unique (kind, number) index refuses a second publish of the same kind racing this one.
            $last = (int) ConsentDocument::query()->published()->where('kind', $document->kind)->lockForUpdate()->max('number');

            $document->forceFill([
                'number'              => $last + 1,
                'requires_acceptance' => $last === 0 ? true : $document->requires_acceptance,
                'content_hash'        => $document->hashText(),
                'published_at'        => now(),
                'published_by'        => $adminId,
            ])->save();

            return $document;
        });
    }

    /**
     * The account is being deleted: the retention years count from now. Always overwrites, so a second
     * deletion of a restored account starts a new count.
     */
    public function closeRecords(int $userId): void
    {
        DB::table('consent_acceptances')->where('user_id', $userId)->update(['account_closed_at' => now()]);
    }

    /**
     * Brings account_closed_at in line with the users table (a deletion that skipped the eraser, a restored
     * account, records from before 0.2.0), then removes what is past the retention. It reads the users table
     * itself, not the model, so no scope of the project can make an existing account look deleted.
     *
     * @return array{closed: int, reopened: int, removed: int}
     */
    public function prune(): array
    {
        $users   = (new User)->getTable();
        $account = fn (Builder $query) => $query->selectRaw('1')->from($users)->whereColumn("{$users}.id", 'consent_acceptances.user_id');
        $live    = fn (Builder $query) => $account($query)->whereNull("{$users}.deleted_at");
        $trashed = fn (Builder $query) => $account($query)->whereNotNull("{$users}.deleted_at");
        $records = fn (): Builder => DB::table('consent_acceptances');

        $reopened = $records()->whereNotNull('account_closed_at')->whereExists($live)->update(['account_closed_at' => null]);

        $deletedAt = DB::table($users)->select('deleted_at')->whereColumn("{$users}.id", 'consent_acceptances.user_id');
        $closed    = $records()->whereNull('account_closed_at')->whereExists($trashed)
            ->update(['account_closed_at' => DB::raw('('.$deletedAt->toSql().')')]);

        // Purged already: the deletion date is gone, so the count starts today (longer, never shorter).
        $closed += $records()->whereNull('account_closed_at')->whereNotExists($account)->update(['account_closed_at' => now()]);

        if (config('consent.on_delete') === 'clear') {
            $records()->whereNotNull('account_closed_at')
                ->where(fn (Builder $query) => $query->whereNotNull('ip')->orWhereNotNull('user_agent'))
                ->update(['ip' => null, 'user_agent' => null]);
        }

        $years   = (string) config('consent.retention_years');
        $removed = $years === 'forever' ? 0 : $records()
            ->where('account_closed_at', '<', now()->subYearsNoOverflow((int) $years))
            ->whereNotExists($live)
            ->delete();

        return ['closed' => $closed, 'reopened' => $reopened, 'removed' => $removed];
    }

    /** Account deletion with on-delete=clear. */
    public function eraseTraces(int $userId): void
    {
        DB::table('consent_acceptances')->where('user_id', $userId)->update(['ip' => null, 'user_agent' => null]);
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return Collection<int, ConsentDocument>
     */
    private function publishedByIds(array $ids): Collection
    {
        $ids = array_map('intval', array_filter($ids, fn ($id): bool => is_numeric($id) && (int) $id > 0));

        return $ids === [] ? collect() : ConsentDocument::query()->published()->whereKey($ids)->get()->toBase();
    }

    /** Accepting the same version again keeps the first record. */
    private function record(int $userId, ConsentDocument $document, string $source): void
    {
        ConsentAcceptance::query()->firstOrCreate(
            ['user_id' => $userId, 'document_id' => $document->getKey()],
            [
                'kind'         => $document->kind,
                'number'       => $document->number,
                'content_hash' => $document->content_hash,
                'locale'       => app()->getLocale(),
                'source'       => $source,
                'ip'           => request()->ip(),
                'user_agent'   => mb_substr((string) request()->userAgent(), 0, 1000) ?: null,
                'accepted_at'  => now(),
            ],
        );
    }
}
