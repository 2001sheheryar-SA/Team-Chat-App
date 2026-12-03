<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class SavedMessage extends Model
{
    protected $collection = 'saved_messages';

    protected $fillable = ['message_id', 'user_id'];
}
