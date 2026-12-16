<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdminNotification extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'content'        => 'array',
        'receivers_data' => 'array',
    ];

    # ## Relations ###
    public function sender(): BelongsTo
    {
        $userModel = config('auth.providers.users.model');

        return $this->belongsTo($userModel, 'admin_id');
    }

    public function receivers(): BelongsToMany
    {
        $userModel = config('auth.providers.users.model');

        return $this->belongsToMany(
            $userModel,
            'notifications',
            'admin_notification_id', // Foreign key on notifications table
            'notifiable_id',         // Foreign key on users table
        )->where('notifications.notifiable_type', $userModel); // Restrict to User notifiable type
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'admin_notification_id');
    }
}
