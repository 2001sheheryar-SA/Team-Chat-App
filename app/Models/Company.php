<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use MongoDB\Laravel\Eloquent\Model;
use MongoDB\Laravel\Eloquent\SoftDeletes;

class Company extends Model
{
    use SoftDeletes;
   

    protected $fillable = [
        'name',
        'creator_id',
        'user_ids',
        'deleted_at'
    ];


     protected $casts = [
      
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];



    public function users()
{
    return $this->belongsToMany(User::class, null, 'company_ids', 'user_ids');
}


public function roles()
{
    return $this->hasMany(UserRoles::class, 'company_id');
}

// public function creator()
//     {
        
//         return $this->belongsTo(User::class, 'creator_id', '_id'); 
      
//     }

    // public function owner(): BelongsTo
    // {
    //     return $this->belongsTo(User::class, 'owner_id');
    // }

    // public function users(): HasMany
    // {
    //     return $this->hasMany(User::class);
    // }

    // public function teams(): HasMany
    // {
    //     return $this->hasMany(Team::class);
    // }
}
