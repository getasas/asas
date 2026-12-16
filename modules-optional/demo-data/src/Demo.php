<?php

declare(strict_types=1);

namespace Modules\DemoData;

use App\Enums\UserType;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\DemoData\Contracts\DemoLink;
use Modules\DemoData\Exceptions\DemoDataRefused;
use Throwable;

/**
 * Seeds and removes the demo data.
 *
 * - Seeding runs only in the local and testing environments (db:seed seeds it only in local, see DemoDataSeeder).
 * - Every row a link makes is marked in demo_records; seeding again does nothing while marked rows exist.
 * - While seeding, notifications, mail and queued jobs are faked (no SMS, push or email leaves), and bookings are made
 *   unpaid (never online): no payment, ledger, commission or invoice row is ever made.
 * - purge() deletes the marked rows newest first in one transaction; a real row that still points at a demo row stops
 *   it (nothing is deleted) and is named.
 */
final class Demo
{
    /** Every link, in run order. A class exists only when its module is installed (links/<module>/ copied in). */
    public const LINKS = [
        'Modules\\DemoData\\Links\\AccountsDemo',
        'Modules\\DemoData\\Links\\AddressesDemo',
        'Modules\\DemoData\\Links\\CategoriesDemo',
        'Modules\\DemoData\\Links\\ProvidersDemo',
        'Modules\\DemoData\\Links\\BookingsDemo',
        'Modules\\DemoData\\Links\\OffersDemo',
        'Modules\\DemoData\\Links\\ReviewsDemo',
        'Modules\\DemoData\\Links\\ChatDemo',
        'Modules\\DemoData\\Links\\SubscriptionsDemo',
        'Modules\\DemoData\\Links\\StaticPagesDemo',
    ];

    /** @return list<DemoLink> the installed module links, then the project's own (config demo-data.links), in run order */
    public static function links(): array
    {
        $classes = array_merge(array_filter(self::LINKS, 'class_exists'), (array) config('demo-data.links', []));

        return array_values(array_map(fn (string $class) => app($class), $classes));
    }

    public static function seedOn(): bool
    {
        return config('demo-data.seed') === 'on';
    }

    public function count(): int
    {
        return Schema::hasTable('demo_records') ? DB::table('demo_records')->count() : 0;
    }

    public function isSeeded(): bool
    {
        return $this->count() > 0;
    }

    /** Demo accounts (by their email domain), marked or not. */
    public function accounts(): int
    {
        return Schema::hasTable('users') ? User::query()->where('email', 'like', '%@'.config('demo-data.email_domain', 'demo.test'))->count() : 0;
    }

    /**
     * Seeds every installed link. Returns null when demo rows already exist (nothing is done; demo:reset rebuilds).
     *
     * @throws DemoDataRefused outside the local and testing environments
     */
    public function seed(): ?DemoContext
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new DemoDataRefused('Demo data is seeded only when APP_ENV is local (or testing).');
        }

        if ($this->isSeeded()) {
            return null;
        }

        $demo = new DemoContext(Str::password(14, symbols: false));

        $this->quietly(function () use ($demo): void {
            DB::transaction(function () use ($demo): void {
                $demo->admin = User::query()->where('user_type', UserType::SUPER_ADMIN->value)->orderBy('id')->first();

                foreach (self::links() as $link) {
                    $demo->link = $link->name();
                    $link->run($demo);
                }
            });
        });

        $this->writeLogins($demo);

        return $demo;
    }

    /**
     * Deletes every marked row, newest first, in one transaction. Returns how many rows were deleted.
     *
     * @throws DemoDataRefused when a row that is not demo data still points at a demo row (nothing is deleted)
     */
    public function purge(): int
    {
        if (! Schema::hasTable('demo_records')) {
            return 0;
        }

        $rows = DB::table('demo_records')->orderByDesc('id')->get();

        DB::transaction(function () use ($rows): void {
            foreach ($rows as $row) {
                $class = Relation::getMorphedModel($row->model_type) ?? $row->model_type;

                if (! class_exists($class)) {
                    continue; // its module was removed: its table went with it
                }

                /** @var Model $model */
                $model = new $class;

                try {
                    // Hard delete, without model events: soft-deleted rows go too, and no observer acts on demo rows.
                    $model->newQueryWithoutScopes()->whereKey($row->model_id)->delete();
                } catch (QueryException $e) {
                    throw new DemoDataRefused(
                        "Cannot delete demo {$row->model_type} #{$row->model_id} (made by the {$row->link} demo): a row that is not demo data still points at it. "
                        .'Delete or move that row first. Nothing was deleted. Database said: '.Str::limit($e->getMessage(), 400),
                        previous: $e,
                    );
                }
            }

            DB::table('demo_records')->delete();
        });

        $file = self::loginsFile();

        if (is_file($file)) {
            @unlink($file);
        }

        return $rows->count();
    }

    /** Where the demo logins are written: the project's .docs/private/ (git-ignored, never committed), else storage/app. */
    public static function loginsFile(): string
    {
        $docs = dirname(base_path()).DIRECTORY_SEPARATOR.'.docs';

        return is_dir($docs)
            ? $docs.DIRECTORY_SEPARATOR.'private'.DIRECTORY_SEPARATOR.'demo-logins.md'
            : storage_path('app'.DIRECTORY_SEPARATOR.'demo-logins.md');
    }

    /**
     * Runs $work with no message leaving the app and bookings unpaid, then puts everything back.
     */
    private function quietly(callable $work): void
    {
        $notifications = Notification::getFacadeRoot();
        $mail          = Mail::getFacadeRoot();
        $queue         = Queue::getFacadeRoot();
        $config        = ['bookings.payment' => config('bookings.payment')];
        $clock         = [Carbon::getTestNow(), CarbonImmutable::getTestNow()];

        Notification::fake();
        Mail::fake();
        Queue::fake();

        // Demo bookings are never paid online: an online booking would start a real gateway payment.
        if (config('bookings.payment') === 'online') {
            config(['bookings.payment' => 'at-venue']);
        }

        try {
            $work();
        } finally {
            Notification::swap($notifications);
            Mail::swap($mail);
            Queue::swap($queue);
            config($config);
            Date::setTestNow($clock[0]);
            Carbon::setTestNow($clock[0]);
            CarbonImmutable::setTestNow($clock[1]);
        }
    }

    private function writeLogins(DemoContext $demo): void
    {
        $lines = [
            '# Demo logins',
            '',
            'Made by `php artisan db:seed` (module demo-data) on '.now()->toDateTimeString().'. Local only: never commit this file.',
            'Every demo account below has the same password: `'.$demo->password.'`',
            'Sign in with the email or the phone, as IDENTITY_LOGIN_FIELD allows. Remove everything with `php artisan demo:purge`.',
            '',
            '| Role | Name | Email | Phone |',
            '|---|---|---|---|',
        ];

        foreach ($demo->logins as $l) {
            $lines[] = "| {$l['role']} | {$l['name']} | {$l['email']} | {$l['phone']} |";
        }

        if ($demo->admin !== null) {
            $lines[] = '';
            $lines[] = "Admin: the sample admin of the identity module ({$demo->admin->email}) approved the demo providers and offers; its password is not changed here.";
        }

        if ($demo->notes !== []) {
            $lines[] = '';
            $lines[] = '## What was made';
            $lines[] = '';

            foreach ($demo->notes as $note) {
                $lines[] = '- '.$note;
            }
        }

        try {
            $file = self::loginsFile();
            @mkdir(dirname($file), 0775, true);
            file_put_contents($file, implode(PHP_EOL, $lines).PHP_EOL);
        } catch (Throwable) {
            // The console output still shows the password.
        }
    }
}
