<?php

namespace App\Models\OCS;

use Illuminate\Database\Eloquent\Model;

class TagClientLink extends Model
{
    protected $connection = 'mysql_ocs';

    protected $table = 'tag_client_link';
    protected $primaryKey = 'ID';
    protected $gaurded = [];
    protected $fillable = ['TAG', 'VERSION', 'CLIENTID', 'CREATED_BY', 'UPDATED_BY'];

    const CREATED_AT = 'CREATED_AT';
    const UPDATED_AT = 'UPDATED_AT';

    const AGENT_DOWNLOADED = 'Agent Downloaded';
    const AGENT_INSTALLED = 'Agent Installed';

    const ALERT_SOURCE_TYPE_FOR_DOWNLOADED = '56';
    const ALERT_SOURCE_TYPE_FOR_INSTALLED = '57';

    const AAD_FILES_DIRECTORY_S3_BASE_PATH = 'AAD/files/';

    public function getDownloadableFiles($clientId)
    {
        return [
            'config' => self::AAD_FILES_DIRECTORY_S3_BASE_PATH . 'config/' . $clientId . '/aithentic.cfg',
            'certificate' => self::AAD_FILES_DIRECTORY_S3_BASE_PATH . 'aithentic.crt',
            'external_x64_exe' => self::AAD_FILES_DIRECTORY_S3_BASE_PATH . 'ocs_x64.exe',
        ];
    }
}
