<?php

declare(strict_types=1);

namespace Modules\DemoData;

use App\Enums\UserType;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What one demo run has made so far, shared by the links in order: accounts, providers, services, bookings.
 * Every account gets the same random password, shown once and written to the demo logins file.
 */
final class DemoContext
{
    /** The link that is running (written next to each marked row). */
    public string $link = 'demo-data';

    /** @var array<string, User> key => account */
    public array $users = [];

    /** @var array<string, Model> key => provider */
    public array $providers = [];

    /** @var array<string, list<Model>> provider key => its services */
    public array $services = [];

    /** @var array<string, int> key => category id */
    public array $categories = [];

    /** @var array<string, Model> label => booking (for example completed-1) */
    public array $bookings = [];

    /** @var list<array{role: string, name: string, email: string, phone: string}> */
    public array $logins = [];

    /** @var list<string> lines for the logins file and the console (what was made, what was skipped and why) */
    public array $notes = [];

    public ?User $admin = null;

    public function __construct(public readonly string $password) {}

    /** Marks rows as demo rows, so demo:purge removes them and the production check sees them. Marking twice is harmless. */
    public function mark(Model ...$models): void
    {
        $now = now();

        foreach ($models as $model) {
            DB::table('demo_records')->insertOrIgnore([
                'model_type' => $model->getMorphClass(),
                'model_id'   => $model->getKey(),
                'link'       => $this->link,
                'created_at' => $now,
            ]);
        }
    }

    public function note(string $line): void
    {
        $this->notes[] = $line;
    }

    /**
     * A demo account (email <key>@demo.test, verified email and phone, active). $phone: 9 national digits starting with 5.
     * $role is how the logins file names it (customer, provider owner, ...); every demo account is a client user.
     */
    public function account(string $key, string $role, string $name, string $phone, string $gender = 'male', UserType $type = UserType::CLIENT): User
    {
        $email = $key.'@'.config('demo-data.email_domain', 'demo.test');
        $user  = User::query()->where('email', $email)->first() ?? new User;

        $user->forceFill([
            'full_name'         => $name,
            'phone_code'        => '966',
            'phone'             => '966'.$phone,
            'email'             => $email,
            'is_active'         => true,
            'is_ban'            => false,
            'email_verified_at' => now(),
            'phone_verified_at' => now(),
            'password'          => $this->password,
            'user_type'         => $type->value,
            'role_id'           => Role::query()->where('slug', $type->value)->value('id'),
            'gender'            => $gender,
            'remember_token'    => Str::random(10),
        ])->save();

        $this->mark($user);
        $this->users[$key] = $user;
        $this->logins[]    = ['role' => $role, 'name' => $name, 'email' => $email, 'phone' => '0'.$phone];

        return $user;
    }
}
