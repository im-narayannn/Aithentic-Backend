<?php

namespace App\Services\v8;

use Illuminate\Support\Facades\Storage;

/**
 * @SuppressWarnings("php:S112")
 */
class StorageService
{

    /**
     * @var string
     */
    protected $conn = 'mysql_dwh';

    /**
     * The database connection name for the SIP database.
     *
     * @var string
     */
    protected $sipConnection = 'mysql_sip';


    /**
     * @var integer
     */
    protected $clientId;

    public function handleUploadInStream($storageDriver, $visibility, $filePath, $stream, $contentType)
    {
        try {

            Storage::disk($storageDriver)->put($filePath, $stream, [
                'visibility' => $visibility,
                'ContentType' => $contentType
            ]);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function generateTempUrl($filePath)
    {
        return Storage::disk(S3_PRIVATE_BUCKET)->temporaryUrl($filePath, now()->addDays(7));
    }
}
