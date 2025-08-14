<?php

namespace App\Models\Message;

use Illuminate\Database\Eloquent\Model;

class MessageItemTech extends Model
{
    /**
     * @var string
     */
    protected $table = 'ClientMessageItemTech';
    
    /**
     * @var string
     */
    protected $primaryKey = 'ClientMessageItemTechId';

    /**
     * @var array
     */
    protected $fillable = [
        'ClientMessageId',
        'ItemTechId',
        'Status'
    ];

    /**
     * @var array
     */
    protected $casts = [
        'CreatedAt' => 'datetime:Y-m-d H:i:s'
    ];

    /**
     * @var string
     */
    const CREATED_AT = 'CreatedAt';

    /**
     * @var string
     */
    const UPDATED_AT = 'UpdatedAt';
}
