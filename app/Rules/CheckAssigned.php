<?php

namespace App\Rules;

use App\Models\Technology\ItemAssigned;
use Illuminate\Contracts\Validation\Rule;

class CheckAssigned implements Rule
{
    /**
     * @var integer
     */
    protected $itemAssignedId;

    /**
     * @var string
     */
    protected $msg;

    /**
     * @var string
     */
    protected $email;

    /**
     * @var string
     */
    protected $employeeId;

    /**
     * @var string
     */
    protected $lastName;

    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($itemAssignedId, $lastName, $email, $employeeId)
    {
        $this->itemAssignedId = $itemAssignedId;
        $this->lastName = $lastName;
        $this->email = $email;
        $this->employeeId = $employeeId;
    }

    /**
     * Determine if the validation rule passes.
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value)
    {
        if($value) {
            //check email with same client id
            $emailCheck = ItemAssigned::where('ClientId', auth('api')->user()->userClientLink->ClientId)
            ->where('ItemAssignedId', '!=', $this->itemAssignedId)
            ->when(!$this->employeeId && !$this->email && !$this->lastName, fn($q) => $q->where('FirstName', $value)->whereNull('LastName')->whereNull('AssignedEmail')->whereNull('AssignedEmployeeId'))
            ->when(!$this->employeeId && !$this->lastName && $this->email, fn($q) => $q->where('FirstName', $value)->where('AssignedEmail', $this->email)->whereNull('LastName')->whereNull('AssignedEmployeeId'))
            ->when($this->employeeId && !$this->lastName && !$this->email, fn($q) => $q->where('FirstName', $value)->whereNull('AssignedEmail')->whereNull('LastName')->where('AssignedEmployeeId', $this->employeeId))
            ->when(!$this->employeeId && $this->lastName && !$this->email, fn($q) => $q->where('FirstName', $value)->whereNull('AssignedEmail')->where('LastName', $this->lastName)->whereNull('AssignedEmployeeId'))
            ->when($this->employeeId && $this->lastName && !$this->email, fn($q) => $q->where('FirstName', $value)->whereNull('AssignedEmail')->where('LastName', $this->lastName)->where('AssignedEmployeeId', $this->employeeId))
            ->when($this->employeeId && !$this->lastName && $this->email, fn($q) => $q->where('FirstName', $value)->where('AssignedEmail', $this->email)->whereNull('LastName')->where('AssignedEmployeeId', $this->employeeId))
            ->when(!$this->employeeId && $this->lastName && $this->email, fn($q) => $q->where('FirstName', $value)->where('AssignedEmail', $this->email)->where('LastName', $this->lastName)->whereNull('AssignedEmployeeId'))
            ->when($this->employeeId && $this->email && $this->lastName, fn($q) => $q->where('FirstName', $value)->where('LastName', $this->lastName)->where('AssignedEmail', $this->email)->where('AssignedEmployeeId', $this->employeeId))
            ->where('ItemAssignedStatus', '<>', ItemAssigned::DELETED)
            ->first();
            if ($emailCheck) {
                $this->msg = __('message.already_exists', ['name' => 'Member']);
                return false;
            }
            return true;
        }
        return true;
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return $this->msg;
    }
}
