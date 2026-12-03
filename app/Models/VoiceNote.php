<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

/**
 * One recorded voice note.
 *
 * Lifecycle: the note is uploaded first (status "pending"), then the message that
 * carries it is sent with its id (status "attached"). Pending notes that are never
 * sent are removed by the voice:prune command.
 *
 * @property string $company_id
 * @property string $channel_id
 * @property string|null $message_id
 * @property string $uploader_id
 * @property string $disk
 * @property string $path
 * @property string $mime_type
 * @property string $extension
 * @property int $size            bytes
 * @property int $duration        seconds
 * @property array<int, int>|null $waveform  peaks 0..100
 * @property string $checksum     sha256 of the stored file
 * @property string $status       pending | attached
 */
class VoiceNote extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_ATTACHED = 'attached';

    protected $connection = 'mongodb';

    protected $collection = 'voice_notes';

    protected $fillable = [
        'company_id',
        'channel_id',
        'message_id',
        'uploader_id',
        'disk',
        'path',
        'mime_type',
        'extension',
        'size',
        'duration',
        'waveform',
        'checksum',
        'status',
        'attached_at',
    ];

    protected $casts = [
        'size' => 'integer',
        'duration' => 'integer',
        'attached_at' => 'datetime',
    ];

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }
}
