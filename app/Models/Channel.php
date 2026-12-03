<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;
use MongoDB\Laravel\Eloquent\Model;
use MongoDB\Laravel\Eloquent\SoftDeletes;

class Channel extends Model
{
    use SoftDeletes;

    protected $collection = 'channels';

    protected $fillable = [
        'company_id',
        'team_id',
        'creator_id',
        'name',
        'type',
        'description',
        'direct_key',
        'message_permission',
        'allowed_sender_ids',
        'last_message_at',
        'deleted_at',
    ];

    protected $casts = [
        'last_message_at' => 'datetime',
        'deleted_at' => 'datetime',
        //'allowed_sender_ids' => 'array',
    ];

    public const DEFAULT_ANNOUNCEMENT_NAME = 'Announcement';

    public const TEAM_TYPES = ['public', 'private'];

    public const VALID_TYPES = ['public', 'private', 'direct'];

    public const MESSAGE_PERMISSIONS = ['everyone', 'creator_only', 'selected_members'];

    public const DEFAULT_MESSAGE_PERMISSION = 'everyone';

    public static function isValidMessagePermission(string $permission): bool
    {
        return in_array($permission, self::MESSAGE_PERMISSIONS, true);
    }

    public static function isValidType(string $type): bool
    {
        return in_array($type, self::VALID_TYPES, true);
    }

    public function setTypeAttribute(string $value): void
    {
        if (! self::isValidType($value)) {
            throw new InvalidArgumentException(sprintf(
                'Invalid channel type "%s". Allowed types: %s.',
                $value,
                implode(', ', self::VALID_TYPES)
            ));
        }

        $this->attributes['type'] = $value;
    }

    public function setMessagePermissionAttribute(string $value): void
    {
        if (! self::isValidMessagePermission($value)) {
            throw new InvalidArgumentException(sprintf(
                'Invalid message permission "%s". Allowed permissions: %s.',
                $value,
                implode(', ', self::MESSAGE_PERMISSIONS)
            ));
        }

        $this->attributes['message_permission'] = $value;
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(ChannelMember::class, 'channel_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
