<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use MongoDB\Laravel\Eloquent\Model;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class UserRoles extends Model
{
    use HasFactory;
   
    protected $table = 'roles';

    protected $fillable = [
        'user_id',
        'company_id',
        'roles',
    ];

       public function user()    { return $this->belongsTo(User::class, 'user_id'); }
    public function company() { return $this->belongsTo(Company::class, 'company_id'); }

   

   
    
}
