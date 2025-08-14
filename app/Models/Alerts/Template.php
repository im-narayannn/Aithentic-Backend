<?php

namespace App\Models\Alerts;

use Illuminate\Database\Eloquent\Model;

class Template extends Model
{
    protected $table = 'AlertTemplate';
    protected $primaryKey = 'AlertTemplateId';

    protected $fillable = [
        'Title',
        'TemplateDesc',
        'AlertSourceTypeId',
        'TemplateStatus'
    ];

    const INACTIVE = 2;
    const ACTIVE = 1;
    const DELETED = 3;
    const TEMPLATE_WELCOME = 15;
    const TEMPLATE_SETUP = 16;

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt'
    ];
}
