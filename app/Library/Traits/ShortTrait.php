<?php
namespace App\Library\Traits;

use App\Library\Classes\Shorten;

trait ShortTrait {

    /**
     * @var object
     */
    protected $shorten;

    /**
     * @return void
     */
    public function beforeInit()
    {
        $this->shorten = new Shorten();
    }

    /**
     * @param $code
     * @return string|void|null
     * @throws \AshAllenDesign\ShortURL\Exceptions\ShortURLException
     */
    public function getInitilize($code)
    {
        $this->beforeInit();
        return ($this->shorten->finder($code) != null)
            ? $this->shorten->finder($code)
            : $this->shorten->short($code);
    }

    /**
     * Magic method call on undefined property.
     *
     * @param $property
     * @param $args
     * @return string|void|null
     * @throws \AshAllenDesign\ShortURL\Exceptions\ShortURLException
     */
    public function __call($property, $args)
    {
        if($property === 'initialize')
            return call_user_func_array([$this, 'getInitilize'],$args);
        else
            throw new \Exception('Property not initialize.');
    }
}
