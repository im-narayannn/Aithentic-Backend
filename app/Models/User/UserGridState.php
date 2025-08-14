<?php

namespace App\Models\User;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserGridState extends Model
{
    use HasFactory;
    protected $table = 'UserGridState';
    protected $fillable = ['UserId','ClientId','GridModule','GridModuleVersion', 'UserGridName', 'UserGridVersion', 'State', 'Status'];

    protected $casts = [
        'State' => 'json',
    ];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED_AT = 'DeletedAt';
    const ACTIVE = 'Active';
    const INACTIVE = 'Inactive';
    const DELETED = 'Deleted';

    //Grid Module Names
    const ASSET_UPDATES = 'Asset Updates';

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt',
        'DeletedAt'
    ];
}
