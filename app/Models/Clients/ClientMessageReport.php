<?php

namespace App\Models\Clients;

use Illuminate\Database\Eloquent\Model;

class ClientMessageReport extends Model
{
    protected $table = 'v_messages_report_1';
    
    const PAGE_COUNT = 50;

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt',
    ];

}
