<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;
use MongoDB\Laravel\Eloquent\Model;
use MongoDB\Laravel\Eloquent\SoftDeletes;

class TeamMember extends Model
{
    protected $collection = 'team_members';

    use SoftDeletes;

    protected $fillable = [
        'team_id',
        'role',
        'added_by',
        'joined_by',
        'joined_date',
        'deleted_at',
    ];

    protected $casts = [
        'joined_date' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    
   
}
