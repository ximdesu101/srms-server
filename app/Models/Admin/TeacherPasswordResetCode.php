<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;

class TeacherPasswordResetCode extends Model
{
    protected $fillable = [
        'teacher_id',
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

    public function teacher()
    {
        return $this->belongsTo(Teacher::class)->withTrashed();
    }
}
