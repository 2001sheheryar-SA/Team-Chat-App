<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use MongoDB\Laravel\Eloquent\Model;
use MongoDB\Laravel\Eloquent\SoftDeletes;

class ChannelMember extends Model
{
    use SoftDeletes;

    protected $collection = 'channel_members';

    protected $fillable = [
        'channel_id',
        'added_by',
        'joined_by',
        'joined_date',
        'is_recent',
        'deleted_at',
    ];

    protected $casts = [
        'joined_date' => 'datetime',
        'is_recent' => 'boolean',
        'deleted_at' => 'datetime',
    ];

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }

    public function joinedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'joined_by');
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
