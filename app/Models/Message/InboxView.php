<?php

namespace App\Models\Message;

use Illuminate\Database\Eloquent\Model;

class InboxView extends Model
{
    protected $table = 'v_inbox_message';
    const PUBLIC = 1;
    const PRIVATE = 0;
    const PAGE_COUNT_10 = 10;
}
