<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class MessageForward extends Model
{
    protected $collection = 'message_forwards';

    protected $fillable = [
        'message_id',
        'channel_id',
        'forwarded_by',
        'recipient_user_id',
    ];
}
