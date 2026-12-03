<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class PinnedMessage extends Model
{
    protected $collection = 'pinned_messages';

    protected $fillable = ['channel_id', 'message_id', 'user_id'];
}
