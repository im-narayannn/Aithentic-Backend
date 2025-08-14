<?php

namespace App\Models\Clients;

use Illuminate\Database\Eloquent\Model;

class ClientMessageLink extends Model
{
    protected $table = 'ClientMessageLink';
    protected $fillable = ['ClientMessageLinkId', 'ClientMessageId', 'UserIdFrom', 'UserIdTo', 'IsPublic', 'CreatedBy', 'UpdatedBy'];


    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt',
    ];

}
