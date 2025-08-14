<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class StatusList extends Model
{
    use SoftDeletes;

    const ALL = 1;
    const Active = 2;
    const InActive = 3;
    const Invited = 4;
    const CANCELLED = 5;
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED_AT = 'DeletedAt';

}
