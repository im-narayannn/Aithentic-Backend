<?php

namespace App\Models\Contract;

use DateTime;
use Illuminate\Database\Eloquent\Model;

class ContractDraft extends Model
{
    protected $table = 'ContractDraft';
    protected $primaryKey = 'ContractDraftId';

    protected $guarded = [];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const GENERATED = 'Generated';
}
