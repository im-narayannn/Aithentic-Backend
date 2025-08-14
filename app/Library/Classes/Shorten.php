<?php

namespace App\Library\Classes;

use App\Library\Resources\AbstractLayer;

/**
    | ------------------------------------------------
    |  Aithentic Shorten Url Class.
    | ------------------------------------------------
    |
    | This AbstractLayer @ref: App\Library\classes\Resources\AbstractLayer
    |
 */
class Shorten extends AbstractLayer
{

    /**
     *  This used to generate shorturl.
     *
     * @param $key
     * @return string
     * @throws \AshAllenDesign\ShortURL\Exceptions\ShortURLException
     */
    public function short($key): ?string
    {
        return $this->defaultShortUrl($this->options($key));
    }

    /**
     * Finder custom method
     *
     * @param $key
     * @return void|null
     */
    public function finder($key)
    {
        return $this->defaultShortUrl($this->find($key));
    }

    /**
     * @param $object
     * @return null
     */
    public function defaultShortUrl($object)
    {
        return ($object != null) ? $object->default_short_url : null;
    }

    /**
     * @param $key
     * @return mixed
     */
    public function visits($key)
    {
        return $this->findById($key)->visits;
    }
}
