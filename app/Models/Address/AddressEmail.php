<?php

namespace App\Models\Address;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class AddressEmail extends Model
{
  use SoftDeletes;

  protected $table = 'AddressEmail';

  protected $fillable = ['AddressBookId', 'Email', 'Type'];

  const CREATED_AT = 'CreatedAt';
  const UPDATED_AT = 'UpdatedAt';
  const DELETED_AT = 'DeletedAt';
}
