<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use MongoDB\Laravel\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;
   public const STATUS_MODES = ['online', 'away', 'offline', 'dnd'];
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'display_name',
        'title',
        'name',
        'email',
        'company_ids',
        'password',
        'email_verified_at',
        'ip_address',
        'user_agent',
        'file_path',
        'profile_pic',
        'mime_type',
        'file_size',
        'avatar_path',
        'show_email',
        'status_mode',
        'custom_status',
        'preferences',
        'notification_prefs',
        'password_changed_at',
        'status_changed_at',
        'job_responsibilities',
        'alias',
        'remember_token',
        'last_activity',
        // 'two_fa',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

     /**
     * Defaults for new users. Everything profile-related is embedded in this document.
     */
    protected $attributes = [
        'show_email' => false,
        'status_mode' => 'online',
        'custom_status' => null,
        'preferences' => [
            'msg_input_send' => false,
            'click_reminder' => 'selection',
            'left_click' => 'open_menu',
            'open_company_in_new_tab' => false,
        ],
        'notification_prefs' => ['muted_channel_ids' => []],
        'job_responsibilities' => [],
        'alias' => null,
        // 'two_fa' => 0,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'show_email' => 'boolean',
            'password_changed_at' => 'datetime',
            'status_changed_at' => 'datetime',
            'job_responsibilities' => 'array',
        ];
    }


    //  public function company(): HasMany
    // {
    //     return $this->hasMany(Company::class);
    // }

   public function companies()
{
    return $this->belongsToMany(Company::class, null, 'user_ids', 'company_ids');
}

public function roles()
{
    return $this->hasMany(UserRoles::class, 'user_id');
}

public function createdCompany()
    {
       
        return $this->hasOne(Company::class, 'creator_id', '_id');
        
       
    }

// public function companies()
//     {
//         $ids = $this->company_ids ?? [];

//         // If using MongoDB, '_id' is typically used. Change to 'id' if using MySQL/PostgreSQL.
//         return Company::whereIn('_id', $ids);
//     }




    // public function workspaces(): HasMany
    // {
    //     return $this->hasMany(Workspace::class, 'owner_id');
    // }
}
