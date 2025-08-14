<?php

namespace App\Models\Technology;

use App\Models\User\User;
use App\Models\User\UserRole;
use App\Models\User\UserRoleLink;
use Illuminate\Database\Eloquent\Model;

class ItemAssigned extends Model
{
    public $timestamps = false;
    public $primaryKey = 'ItemAssignedId';
    protected $table = 'ItemAssigned';

    protected $fillable = [
        'FirstName',
        'LastName',
        'AssignedEmail',
        'AssignedEmployeeId',
        'UserId',
        'ClientId',
    ];

    const PAGE_COUNT_10 = 10;
    const DELETED = 'Deleted';
    const FULL_NAME_CONCAT = "CONCAT(FirstName, ' ', LastName) = ?";

    private $userId;

    public function fetchUserId($userId) {
        $this->userId = $userId;
        return $this;
    }

    /**
     * This function checks if an `ItemAssignedId` is linked to a user. If there is no `UserId`
     * associated with the `ItemAssignedId`, it returns the first and last name from the
     * `ItemAssigned` record. If a `UserId` is present, it retrieves the corresponding user's
     * full name from the `User` table.
     */
    public function getAssigneeName($itemAssignedId) {
        // Retrieve the assigned user based on the ItemAssignedId
        $user = $this->where('ItemAssignedId', $itemAssignedId)
            ->first();

        // Check if the user has no associated UserId
        if (is_null($user->UserId)) {
            // Return the full name from the ItemAssigned record
            return $user->FirstName . ' ' . $user->LastName;
        } else {
            // Retrieve the full name from the User record if UserId is not null
            $fullName = User::where('UserId', $user->UserId)
                ->first();

            return $fullName->FirstName . ' ' . $fullName->LastName;
        }
    }

    public function itemTech() {
        $userId = auth('api')->user() ? auth('api')->user()->UserId : $this->userId;

        return $this->hasMany(
            'App\Models\Technology\ItemTech',
            'ItemAssignedId',
            'ItemAssignedId'
        )
            ->where('ItemTech.ItemTechStatus', '=', 'Active')
            ->when(
                UserRoleLink::where('UserId', $userId)->first()->RoleId === UserRole::ASSET_USER,
                fn($q) => $q->where('ItemAssigned.UserId', $userId)
            )
            ->whereNotIn(
                'ItemTech.LifeCycleStatusId',
                [ItemTech::DISPOSED, ItemTech::CANCELLED]
            );
    }
}
