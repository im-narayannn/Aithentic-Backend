<?php

namespace App\Implementations\Connector;

use App\interfaces\ConnectorInterface;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

class AwsConnector implements ConnectorInterface {
    public function getLoginUrl($clientId = null): ?string {
        $replace = ['CLIENT_ID', 'PROJECT_ENVIRONMENT'];
        $withReplace = [$clientId, config('app.instance')];
        
        return str_replace($replace, $withReplace, config('connector.aws.loginUrl'));
    }

    public function getPdfLink(): ?string {
        try {
            $s3 = Storage::disk(S3_PUBLIC_BUCKET);
            return $s3->temporaryUrl('AWS-Connector.pdf', now()->addDay());
        } catch (\Exception $e) {
            // Log the error if the PDF link cannot be generated
            Log::error("Failed to generate PDF link: " . $e->getMessage());
            return null;
        }
    }
}
