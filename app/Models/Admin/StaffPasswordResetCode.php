<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;

class StaffPasswordResetCode extends Model
{
    protected $fillable = [
        'staff_id',
        'code_hash',
        'status',
        'used_at',
    ];

    protected $hidden = [
        'code_hash',
    ];

    protected function casts(): array
    {
        return [
            'used_at' => 'datetime',
        ];
    }

    public function staff()
    {
        return $this->belongsTo(Staff::class)->withTrashed();
    }
}
