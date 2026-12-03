<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class Notification extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'notifications';

    protected $fillable = [
        'user_id',
        'type',      // 'mention', 'reply', 'invite'
        'data',      // array: ['message_id' => '...', 'sender_id' => '...']
        'read_at',   // null (unread) ya timestamp (read)
    ];

    protected $casts = [
        'read_at' => 'datetime',
        'data' => 'array',
    ];
}