<?php

declare(strict_types=1);

namespace App\Models\PollModels;

use MongoDB\Laravel\Eloquent\Model;

/**
 * @property string      $id
 * @property string      $company_id
 * @property string      $channel_id
 * @property string      $creator_id
 * @property string      $title
 * @property string|null $description
 * @property array       $questions
 * @property string      $audience_responses
 * @property string      $results_visibility
 * @property bool        $start_now
 * @property \Carbon\Carbon|null $start_at
 * @property \Carbon\Carbon|null $close_at
 * @property string      $status
 * @property string|null $schedule_token
 */
class Poll extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'polls';

    // Lifecycle
    public const STATUS_DRAFT      = 'draft';       // phase 1 done
    public const STATUS_CONFIGURED = 'configured';  // phase 2 done
    public const STATUS_SCHEDULED  = 'scheduled';   // phase 3 done, jobs queued
    public const STATUS_ACTIVE     = 'active';
    public const STATUS_CLOSED     = 'closed';
    public const STATUS_CANCELLED  = 'cancelled';

    public const EDITABLE_STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_CONFIGURED,
        self::STATUS_SCHEDULED,
    ];

    // Question types
    public const TYPE_OPEN_ENDED = 'open_ended';
    public const TYPE_CHOICE     = 'choice';
    public const TYPE_RATING     = 'rating';

    public const QUESTION_TYPES = [
        self::TYPE_OPEN_ENDED,
        self::TYPE_CHOICE,
        self::TYPE_RATING,
    ];

    // Configuration
    public const RESPONSES_PUBLIC    = 'public';
    public const RESPONSES_ANONYMOUS = 'anonymous';

    public const VISIBILITY_OWNER      = 'owner_only';
    public const VISIBILITY_AFTER_CLOSE = 'after_close';
    public const VISIBILITY_REALTIME   = 'real_time';

    protected $fillable = [
        'company_id',
        'channel_id',
        'creator_id',
        'title',
        'description',
        'questions',
        'audience_responses',
        'results_visibility',
        'start_now',
        'start_at',
        'close_at',
        'status',
        'schedule_token',
        'started_at',
        'closed_at',
    ];

    protected $casts = [
      //  'questions'  => 'array',
        'start_now'  => 'boolean',
        'start_at'   => 'datetime',
        'close_at'   => 'datetime',
        'started_at' => 'datetime',
        'closed_at'  => 'datetime',
    ];

    protected $hidden = ['schedule_token'];

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE_STATUSES, true);
    }

    public function questions()
    {
        return $this->hasMany(PollQuestion::class, 'poll_id');
    }
}
