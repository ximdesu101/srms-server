<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Staff extends Authenticatable
{
    use HasApiTokens, HasFactory, SoftDeletes;

    protected $table = 'staffs';

    protected $fillable = [
        'staff_id',
        'tin',
        'first_name',
        'middle_name',
        'last_name',
        'suffix',
        'sex',
        'religion',
        'ethnic_group',
        'region',
        'province',
        'city_municipality',
        'barangay',
        'username',
        'password',
        'position',
        'fund_source',
        'nature_of_appointment',
        'hiring_arrangement',
        'item_status',
        'degree_finished',
        'minor',
        'post_graduate',
        'prc_specialization',
        'profile_picture',
        'status',
        'activated_at',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'password'     => 'hashed',
            'activated_at' => 'datetime',
        ];
    }

    public function activationCodes()
    {
        return $this->hasMany(StaffActivationCode::class);
    }

    public function passwordResetCodes()
    {
        return $this->hasMany(StaffPasswordResetCode::class);
    }

    public function notifications()
    {
        return $this->morphMany(\App\Models\Notification::class, 'notifiable')->orderByDesc('created_at');
    }

    public function getFullNameAttribute(): string
    {
        return trim(implode(' ', array_filter([
            $this->first_name,
            $this->middle_name,
            $this->last_name,
            $this->suffix,
        ])));
    }
}