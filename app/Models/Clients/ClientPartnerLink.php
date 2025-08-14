<?php

namespace App\Models\Clients;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClientPartnerLink extends Model
{
  use SoftDeletes;

  protected $table = 'ClientPartnerLink';

  protected $fillable = ['ClientPartnerLinkId','PartnerId','ClientId'];

  protected $hidden = [
    'CreatedAt',
    'UpdatedAt',
    'DeletedAt'
  ];

  const CREATED_AT = 'CreatedAt';
  const UPDATED_AT = 'UpdatedAt';
  const DELETED_AT = 'DeletedAt';
}
