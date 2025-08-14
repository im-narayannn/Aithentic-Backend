<?php

namespace App\Models\User;

use Illuminate\Database\Eloquent\Model;

class UserMetaData extends Model
{
    protected $table = 'UserMetadata';
    protected $fillable = ['UserId','EnableMobile','EnableEmail'];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED_AT = 'DeletedAt';
}
