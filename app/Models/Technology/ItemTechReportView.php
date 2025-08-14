<?php

namespace App\Models\Technology;

use Illuminate\Database\Eloquent\Model;

class ItemTechReportView extends Model
{
    protected $table = 'v_tech_report_1';
    protected $primaryKey = 'ItemTechId';

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const PAGE_COUNT_10 = 10;
    const DISPOSED = 5;
    const DELETED = 'Deleted';
    const DISPOSEDNAME = 'Disposed';
}
