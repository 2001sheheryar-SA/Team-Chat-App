<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use MongoDB\Laravel\Eloquent\Model;
use MongoDB\Laravel\Eloquent\SoftDeletes;

class Team extends Model
{
    protected $collection = 'teams';

    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'creator_id',
        'name',
        'description',
        'user_ids',
        'deleted_at',
    ];

    protected $casts = [
        'deleted_at' => 'datetime',
    ];

    public function channels(): HasMany
    {
        return $this->hasMany(Channel::class, 'team_id');
    }

   
}
