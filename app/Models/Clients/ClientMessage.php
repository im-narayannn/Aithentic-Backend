<?php

namespace App\Models\Clients;

use Illuminate\Database\Eloquent\Model;

class ClientMessage extends Model
{
    protected $table = 'ClientMessage';
    protected $primaryKey = 'ClientMessageId';
    protected $fillable = ['ClientMessageId','ClientId','ItemTechId','ClientMessageSubject','ClientMessageDetail','IsPublic','ClientMessageStatus','CreatedBy','UpdatedBy'];


    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const PUBLIC = 1;
    const DELETED = 1;

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt',
    ];

}