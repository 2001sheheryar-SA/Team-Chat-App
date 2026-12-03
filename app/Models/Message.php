<?php

namespace App\Models;

use App\Models\PollModels\Poll;
use MongoDB\Laravel\Eloquent\Model;
use MongoDB\Laravel\Eloquent\SoftDeletes;

class Message extends Model
{
    use SoftDeletes;

    protected $collection = 'messages';

    protected $fillable = [
        'channel_id',
        'user_id',
        'parent_id',
        'body',
        'attachments',
        'embeds',
        'mentions',
        'is_important',
        'is_forwarded',
        'forwarded_from_message_id',
        'forwarded_by',
        'recipient_user_ids',
        'edited_at',
        'deleted_at',
        'poll_id',
        'is_code',
    ];

    protected $casts = [
        // 'attachments' => 'array',
        // 'embeds' => 'array',
        // 'mentions' => 'array',
        'edited_at' => 'datetime',
        'deleted_at' => 'datetime',
        'is_important' => 'boolean',
        'is_forwarded' => 'boolean',
        'recipient_user_ids' => 'array',
    ];


    public function attachments()
    {
        return $this->hasMany(MessageAttachment::class);
    }

    public function replies()
    {
        return $this->hasMany(Message::class, 'parent_id', 'id');
    }

    /**
     * Get the parent message that this message is replying to (Parent).
     */
    public function parent(){
        return $this->belongsTo(Message::class, 'parent_id', 'id');
    }

   public function emojireactions()
{
    return $this->hasOne(MessageReaction::class, 'message_id');
}

public function poll()
{
    return $this->belongsTo(Poll::class, 'poll_id', '_id');
}
}
