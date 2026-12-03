<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class ChannelReadPosition extends Model
{
    protected $collection = 'channel_read_positions';

    protected $fillable = ['channel_id', 'user_id', 'last_read_message_id', 'read_at'];

    protected $casts = ['read_at' => 'datetime'];
}
