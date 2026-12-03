<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;
use MongoDB\Laravel\Eloquent\SoftDeletes;

class MessageAttachment extends Model
{
    use SoftDeletes;

    protected $collection = 'messages_attachments';

    protected $fillable = [
        'message_id' ,
        'name' ,
        'mime_type' ,
        'size',
        'path' ,
        'deleted_at',
        'user_id',
        'company_id',
        
    ];

    protected $casts = [
        // 'attachments' => 'array',
        // 'embeds' => 'array',
        // 'mentions' => 'array',
        'edited_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    // Include the computed url whenever the attachment is turned into JSON.
    protected $appends = ['url'];

    // Always build the url from the path and the current request host.
    // This also fixes old rows that still have the wrong stored url.
    public function getUrlAttribute($value): ?string
    {
        if (! $this->path) {
            return $value;
        }

        // return rtrim(request()->getSchemeAndHttpHost(), '/') . '/storage/' . ltrim($this->path, '/');
        return rtrim(request()->getSchemeAndHttpHost(), '/') . '/api/v1/attachments/' . ltrim($this->path, '/');
    }
}
