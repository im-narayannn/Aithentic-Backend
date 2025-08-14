<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

class ValidateItemsToImport implements Rule
{
    /**
     * @var array
     */
    protected $data;

    /**
     * @var int
     */
    protected $totalAssets;

    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($data, $totalAssets)
    {
        $this->data = $data;
        $this->totalAssets = $totalAssets;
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
        $itemsToImport = array_reduce($this->data, fn($pr, $el) => $pr+=is_numeric(isset($el['ItemTechCount']) && $el['ItemTechCount'] ? $el['ItemTechCount'] : 0), 0);
        $totalCreatedAssets = $itemsToImport + $value;
        if($itemsToImport > 100) {
            $this->message = __('message.assets_less_than_100');
            return false;
        }
        if($totalCreatedAssets > $this->totalAssets) {
            $diff = $totalCreatedAssets - $this->totalAssets;
            $this->message = __('message.reduce_assets', ['name' => $diff]);
            return false;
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
        return $this->message;
    }
}
