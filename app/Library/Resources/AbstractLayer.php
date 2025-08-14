<?php

namespace App\Library\Resources;

use App\Models\Item\ItemTechQr;
use AshAllenDesign\ShortURL\Classes\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
     | ------------------------------------------------
     |  Shorten Url Libaray customization
     | ------------------------------------------------
     |
     | This Layer @ref: https://github.com/ash-jc-allen/short-url
     |
 */

abstract class AbstractLayer
{
    /**
     * @var Builder
     */
    private $builder;

    /**
     * @var string
     * @note This url has to be replaced by Enviornment variable
     */
    public $url= '';

    /**
     * Initialization builder and url.
     *
     * @return mixed
     */
    public function __construct()
    {
        $this->builder =  new Builder();
        $this->url = config('aithentic.utility.asset_detail_url');
    }

    /**
     * Builder assignment.
     *
     * @return Builder
     */
    protected function builder(): Builder
    {
        return $this->builder;
    }

    /**
     * This used to return url string.
     *
     * @param $key
     * @return string
     */
    protected function url($key): string
    {
        return $this->environment($key, config('aithentic.utility.domain_prefix'));
    }

    /**
     * This used to make new URL
     *
     * @param $key
     * @return \AshAllenDesign\ShortURL\Models\ShortURL
     * @throws \AshAllenDesign\ShortURL\Exceptions\ShortURLException
     */
    protected function options($key): \AshAllenDesign\ShortURL\Models\ShortURL
    {
        return $this->builder()->destinationUrl($this->url($key))
        ->urlKey($key)
        ->secure()
        ->trackIPAddress()
        ->trackVisits()
        ->trackDeviceType()
        ->trackBrowser()
        ->redirectStatusCode(302)
        ->make();
    }

    /**
     * This used to find by key
     *
     * @param $key
     * @return \AshAllenDesign\ShortURL\Models\ShortURL|null
     */
    protected function find($key): ?\AshAllenDesign\ShortURL\Models\ShortURL
    {
        return \AshAllenDesign\ShortURL\Models\ShortURL::findByKey($key);
    }

    /**
     * This used to find shorturl by shortId
     *
     * @param $id
     * @return mixed
     */
    protected function findById($id)
    {
        return \AshAllenDesign\ShortURL\Models\ShortURL::find($id);
    }

    /**
     * This used to set environment key
     * 
     * @param $key
     * @param $appEnv
     * @return string
     */
    private function environment($key, $appEnv)
    {
        return sprintf($this->url, $appEnv, $key);
    }
}
