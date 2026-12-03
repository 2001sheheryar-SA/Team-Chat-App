<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class MessageReaction extends Model
{
    protected $collection = 'message_reactions';

    protected $fillable = ['message_id', 'user_id', 'emoji','reactions'];
}
