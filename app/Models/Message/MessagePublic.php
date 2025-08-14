<?php

namespace App\Models\Message;

use Illuminate\Database\Eloquent\Model;

class MessagePublic extends Model
{
    /**
     * @var string
     */
    protected $table = 'ClientMessagePublic';
    
    /**
     * @var string
     */
    protected $primaryKey = 'ClientMessagePublicId';
    
    /**
     * @var array
     */
    protected $fillable = [
        'UserId',   
        'ClientMessageId', 
        'IsFlaged',
        'InboxOrSent',
        'IsDeleted',
        'IsRead'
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

    /**
     * @var int
     */
    const PAGE_COUNT_10 = 10;
}
