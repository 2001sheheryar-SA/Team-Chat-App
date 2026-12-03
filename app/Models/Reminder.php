<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class Reminder extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'reminders';

    protected $fillable = [
        'user_id',
        'message_id',
        'channel_id',
        'company_id',
        'team_id',
        'remind_at',
        'is_triggered',
    ];

    protected $casts = [
        'remind_at' => 'datetime',
        'is_triggered' => 'boolean',
    ];
}