<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Template extends Model
{
    /**
     * @var string
     */
    protected $table = 'Template';

    /**
     * @var string
     */
    protected $primaryKey = 'TemplateId';

    /**
     * @var array
     */
    protected $fillable = ['Title', 'Subject', 'Message', 'Type', 'TemplateStatus'];

    /**
     * const defined
     */
    const CREATED_AT = 'CreatedAt';

    /**
     * const defined
     */
    const UPDATED_AT = 'UpdatedAt';
}
