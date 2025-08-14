<?php
namespace App\Library\Traits;

trait UnlinkTrait {

    /**
     * @var string
     */
    private $file = '';

    /**
     *  Default method for check file and unlink from path.
     *
     * @param $file
     * @return bool
     */
    public function unlink($file)
    {
        $this->file = $file;
        $this->publicPath(); // unlink public
        $this->basePath(); // unlink base
        $this->storagePath(); // unlink storage
        $this->appPath(); // unlink app
        return true;
    }

    /**
     * @return bool
     */
    private function publicPath()
    {
        if(file_exists(public_path().'/'.$this->file)) {
            return @unlink(public_path().'/'.$this->file);
        }
        return false;
    }

    /**
     * @return bool
     */
    private function basePath()
    {
        if(file_exists(base_path().'/'.$this->file)) {
            return @unlink(base_path().'/'.$this->file);
        }
        return false;
    }

    /**
     * @return bool
     */
    private function storagePath()
    {
        if(file_exists(storage_path().'/'.$this->file)) {
            return @unlink(storage_path().'/'.$this->file);
        }
        return false;
    }

    /**
     * @return bool
     */
    private function appPath()
    {
        if(file_exists(app_path().'/'.$this->file)) {
            return @unlink(app_path().'/'.$this->file);
        }
        return false;
    }
}
