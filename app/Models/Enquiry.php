<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Enquiry extends Model
{
    use SoftDeletes;
    protected $table = 'Enquiry';
    protected $fillable = ['FirstName', 'LastName', 'CompanyName', 'Email', 'RoleId', 'Problem', 'DetailInfo'];

    public function setCreatedAtAttribute()
    {
        $this->attributes['CreatedAt'] = Carbon::now('UTC');
    }

    public function setUpdatedAtAttribute()
    {
        $this->attributes['UpdatedAt'] = Carbon::now('UTC');
    }
}
