<?php

namespace App\Models\Message;

use Illuminate\Database\Eloquent\Model;

class SentView extends Model
{
    protected $table = 'v_sent_message';
    
    const PUBLIC = 1;
    const PAGE_COUNT_10 = 10;
}
