<?php

namespace App\Models\Address;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class AddressPhone extends Model
{
    use SoftDeletes;

    protected $table = 'AddressPhone';

    protected $fillable = ['AddressBookId', 'PhoneNumber', 'Type'];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED_AT = 'DeletedAt';
}
