<?php
namespace App\Library\Traits;

use Illuminate\Support\Facades\Storage;
use App\Library\Traits\UnlinkTrait;

/**
 * This would move Qr code file on S3 bucket.
 */
trait AwsTrait
{
    use UnlinkTrait;

    /**
     * @var string
     */
    public $remotePath='';

    /**
     * @var object
     */
    public $storage;

    /**
     * @param $file
     * @return bool
     */
    public function before($file = null)
    {
        // additional operation should get added.
        $this->remotePath = config('aithentic.utility.storage.technology').'-scan-qr-images/'.$file;
        return true;
    }

    /**
     * This used to move file to s3 bucket.
     *
     * @param $filePath
     * @param $file
     * @return void
     */
    public function move($filePath, $file )
    {
        $this->before($file);
        $locale = Storage::disk('s3')->put($this->remotePath, file_get_contents($file));
            Storage::disk('s3')->setVisibility($this->remotePath, "public");
        $this->after($file);
        return $locale;
    }

    /**
     * @param $file
     * @return void
     */
    public function after($file = null)
    {
        return $this->unlink($file);
    }
}
