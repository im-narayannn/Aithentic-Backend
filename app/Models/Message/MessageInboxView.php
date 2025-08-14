<?php

namespace App\Models\Message;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class MessageInboxView extends Model
{
    /**
     * @var string
     */
    protected $table = 'v_inbox_message_tmp';

    /**
     * @const int
     */
    const PUBLIC = 1;

    /**
     * @const int
     */
    const PRIVATE = 0;

    /**
     * @const int
     */
    const PAGE_COUNT_10 = 10;

    /**
     * @var array
     */
    protected $guarded =[];
    /**
     * @const string
     */
    const ORDERBY = 'ASC';

    /**
     * @var string[]
     */
    protected $appends = ['touser','flags'];

    /**
     * @var array
     */
    private $set = [];

    /**
     * @return false|string[]
     */
    public function getToUserAttribute()
    {
        return $this->transform(explode(',', $this->in_data));
    }
    /**
     * @return false|string[]
     */
    public function getFlagsAttribute()
    {
        $check = DB::table('ClientMessagePublic')->select('IsDeleted','IsFlaged','IsRead','Status')->where([
            'UserId' => auth('api')->user()->UserId,
            'ClientMessageId' => $this->ClientMessageId,
            'InboxOrSent' => 'Inbox',
            'IsDeleted' => false
        ])->first();
        if($check){
            return $check;
        } else {
            DB::table('ClientMessagePublic')->insert([
                'UserId' => auth('api')->user()->UserId,
                'ClientMessageId' => $this->ClientMessageId,
                'InboxOrSent' => 'Inbox',
                'Status' => 'Active'
            ]);
            return DB::table('ClientMessagePublic')->select('IsDeleted','IsFlaged','IsRead','Status')->where([
                'UserId' => auth('api')->user()->UserId,
                'ClientMessageId' => $this->ClientMessageId,
                'InboxOrSent' => 'Inbox'
            ])->first();
        }
        //return $this->transform(explode(',', $this->UserIdTo_flags), 'flags');
    }

    /**
     * @param $array
     * @param $action
     * @return array
     */
    private function transform($resultset, $action = 'indata'){
        foreach($resultset as $arr){
            $result = explode('|',$arr);
            if($action == 'indata'){
                $this->set[] = array('clientId'=> $result[0] ,'name' => $result[1],
                    'email'=> $result[2], 'UserId' => $result[3]);
            } else {
                if (auth('api')->user()->UserId == $result[0]){
                    $this->set =  array('UserId'=> $result[0] ,'isPublic' => $result[1],
                        'isFlag'=> $result[2], 'isRead' => $result[3], 'status' => $result[4]);
                }
            }

        }
        return  $this->set;
    }

}
