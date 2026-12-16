<?php

namespace App\Models;

use App\Enums\UserType;
use App\Observers\UserObserver;
use App\Support\Auth\UserTypes;
use App\Traits\SearchAndFilterAbilities;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Modules\Media\Traits\HasMedia;
use Tymon\JWTAuth\Contracts\JWTSubject;

#[ObservedBy(UserObserver::class)]
class User extends Authenticatable implements HasLocalePreference, JWTSubject
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasMedia, Notifiable, SearchAndFilterAbilities, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $guarded = [];

    protected array $media_keys = [
        'image' => [
            'multiple'    => false,
            'max_width'   => 500,
            'max_height'  => 500,
            'max_size_kb' => 2048,
            'extensions'  => ['jpg', 'jpeg', 'png', 'webp'],
            'placeholder' => 'https://ui-avatars.com/api/?name=U&background=dbeafe&color=1d4ed8&size=200',
        ],
    ];

    public array $searchableFields = [
        'role_id',
        'is_active',
        'full_name',
        'email',
        'phone',
        'created_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at'       => 'datetime',
            'password'                => 'hashed',
            'is_active'               => 'boolean',
            'is_admin_active_user'    => 'boolean',
            'is_ban'                  => 'boolean',
            'birth_date'              => 'date',
            'allow_notifications'     => 'boolean',
            'last_login_at'           => 'datetime',
            'last_password_change_at' => 'datetime',
            'token_version'           => 'integer',
        ];
    }

    # ## JWTAuth ###
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    /** `tv`: the token version the guard checks (persisted across refresh by config/jwt.php). */
    public function getJWTCustomClaims(): array
    {
        return ['tv' => (int) ($this->token_version ?? 0)];
    }

    # ## Language ###
    /**
     * The language of what is sent to this user outside a request (mail, SMS, push, queued notifications).
     * Inside a request the language comes from Accept-Language (App\Http\Middleware\SetLocale).
     */
    public function preferredLocale(): string
    {
        return in_array($this->locale, config('app.locales', ['ar', 'en']), true) ? $this->locale : config('app.locale');
    }

    # ## Accessors ###
    public function getIsInactiveUserAttribute(): bool
    {
        return (! $this->attributes['is_active']) || ($this->attributes['is_ban']);
    }

    # ## Scopes ###
    public function scopeActive($query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeAllowNotifications($query): Builder
    {
        return $query->where('allow_notifications', true);
    }

    public function scopeAdmin($query): void
    {
        $query->whereIn('user_type', self::adminTypes())
            ->orWhereHas('role', fn ($r) => $r->whereIn('slug', self::adminTypes()));
    }

    # ## Relations ###
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'permission_user', 'user_id', 'permission_id');
    }

    # ## Helpers ###
    /** @return list<string> super admin, supervisor and the project's extra staff types */
    public static function adminTypes(): array
    {
        return [UserType::SUPER_ADMIN->value, UserType::SUPERVISOR->value, ...UserTypes::staff()];
    }

    public function isAdminAccount(): bool
    {
        $admin = self::adminTypes();
        $this->loadMissing('role');

        return in_array($this->user_type, $admin, true) || in_array($this->role?->slug, $admin, true);
    }

    public function hasRole(string $roleName): bool
    {
        return $this->role && $this->role->name === $roleName;
    }

    public function hasPermissions(array $permissions): bool
    {
        if (@$this?->permissions && @$this?->permissions->contains('name', $permissions)) {
            return true;
        }

        if ($this->role && @$this?->role?->permissions->contains('name', $permissions)) {
            return true;
        }

        return false;
    }

    public function syncPermissions($permissions): void
    {
        try {
            $this->permissions()->sync($permissions);
        } catch (\Exception $e) {
            log_activity('error', 'Error while syncing permissions for user: '.$e->getMessage());
        }
    }
}
