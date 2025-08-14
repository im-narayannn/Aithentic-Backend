<?php

namespace App\Models\Message;

use Illuminate\Database\Eloquent\Model;

class MessageContract extends Model
{
    /**
     * @var string
     */
    protected $table = 'ClientMessageContract';
    
    /**
     * @var string
     */
    protected $primaryKey = 'ClientMessageContractId';

    /**
     * @var array
     */
    protected $fillable = [
        'ClientMessageId',
        'ContractId',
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
