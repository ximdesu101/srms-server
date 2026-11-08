<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FormCard extends Model
{
    use HasFactory;

    public const CATEGORY_SCHOOL_FORMS = 'school_forms';
    public const CATEGORY_ADMIN_FORMS  = 'admin_forms';

    public const CATEGORIES = [
        self::CATEGORY_SCHOOL_FORMS,
        self::CATEGORY_ADMIN_FORMS,
    ];

    protected $fillable = [
        'code',
        'name',
        'description',
        'icon_name',
        'category',
    ];

    /**
     * Scope: only school form cards.
     */
    public function scopeSchoolForms($query)
    {
        return $query->where('category', self::CATEGORY_SCHOOL_FORMS);
    }

    /**
     * Scope: only administrative form cards.
     */
    public function scopeAdminForms($query)
    {
        return $query->where('category', self::CATEGORY_ADMIN_FORMS);
    }
}
