<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class ScheduledMessage extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'scheduled_messages';

    protected $fillable = [
        'user_id',
        'channel_id',
        'body',
        'scheduled_at',
        'status', // 'pending', 'sent', 'failed'
        'sent_at',
        'message_id',
        'error',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'sent_at' => 'datetime',
    ];
}