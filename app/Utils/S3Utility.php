<?php

namespace App\Utils;

use App\Exceptions\CustomException;
use Aws\S3\S3Client;
use Exception;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use League\Csv\Reader;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class S3Utility
{
    /**
     * The S3 client instance.
     *
     * @var S3Client
     */
    protected $s3Client;

    /**
     * The S3 bucket name.
     *
     * @var string
     */
    protected $bucket;

    /**
     * Create a new S3Utility instance.
     *
     * @param S3Client $s3Client
     */
    public function __construct(S3Client $s3Client)
    {
        $this->s3Client = $s3Client;
        $this->bucket = config('filesystems.disks.s3-private.bucket');

        if (!$this->bucket) {
            throw new CustomException('S3 bucket not configured in filesystems.disks.s3-private.bucket', Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Initiate a multipart upload and return the upload ID and file key.
     *
     * @param string $fileKey
     * @return array
     * @throws \Aws\Exception\AwsException
     */
    public function initiateMultipartUpload(string $fileKey): array
    {
        $result = $this->s3Client->createMultipartUpload([
            'Bucket' => $this->bucket,
            'Key' => $fileKey,
        ]);

        return [
            'upload_id' => $result['UploadId'],
            'file_key' => $fileKey,
        ];
    }

    /**
     * Upload a part of a multipart upload.
     *
     * @param array $params
     * @return array
     * @throws \Aws\Exception\AwsException
     */
    public function uploadPart(array $params): array
    {
        $params['Bucket'] = $this->bucket; // Ensure bucket is set
        $result = $this->s3Client->uploadPart($params);

        return [
            'ETag' => $result['ETag'],
            'PartNumber' => $params['PartNumber'],
            'status' => Response::HTTP_OK,
        ];
    }

    /**
     * Complete a multipart upload.
     *
     * @param array $params
     * @return bool
     * @throws \Aws\Exception\AwsException
     */
    public function completeMultipartUpload(array $params): bool
    {
        $params['Bucket'] = $this->bucket; // Ensure bucket is set
        $this->s3Client->completeMultipartUpload($params);

        return true;
    }

    /**
     * Abort a multipart upload.
     *
     * @param string $fileKey
     * @param string $uploadId
     * @return bool
     * @throws \Aws\Exception\AwsException
     */
    public function abortMultipartUpload(string $fileKey, string $uploadId): bool
    {
        $this->s3Client->abortMultipartUpload([
            'Bucket' => $this->bucket,
            'Key' => $fileKey,
            'UploadId' => $uploadId,
        ]);

        return true;
    }

    /**
     * Perform a simple (single-part) upload to S3.
     *
     * @param string $fileKey
     * @param mixed $fileContent
     * @return bool
     */
    public function simpleUpload(string $fileKey, $fileContent): bool
    {
        try {
            $this->s3Client->putObject([
                'Bucket' => $this->bucket,
                'Key' => $fileKey,
                'Body' => $fileContent,
            ]);

            return true;
        } catch (Throwable $e) {
            Log::channel('bulk_file_upload')->info('S3 file upload failed', [
                'fileKey' => $fileKey,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
    /**
     * Count the number of rows in a CSV file stored in S3.
     *
     * @param string $fileKey
     * @return int
     * @throws \RuntimeException
     */
    public function countCsvRowsFromS3(string $fileKey): int
    {
        $stream = Storage::disk('s3-private')->readStream($fileKey);

        if (!$stream) {
            throw new CustomException("Unable to open file: {$fileKey}");
        }

        $lineCount = 0;

        // Skip empty lines and header if needed
        while (($line = fgets($stream)) !== false) {
            if (trim($line) !== '') {
                $lineCount++;
            }
        }

        fclose($stream);

        // Subtract header row if your CSV includes one
        return max(0, $lineCount - 1);
    }

    /**
     * Read CSV records from a file in S3 (or any supported disk).
     *
     * @param string $disk
     * @param string $fileKey
     * @return \League\Csv\Statement|iterable
     * @throws \RuntimeException
     */
    public static function readCsvRecordsFromStorage(string $disk, string $fileKey): iterable
    {
        $stream = Storage::disk($disk)->readStream($fileKey);

        if (!$stream) {
            throw new CustomException("Failed to read file from {$disk}: {$fileKey}");
        }

        try {
            $csv = Reader::createFromStream($stream);
            $csv->setHeaderOffset(0);
            return $csv->getRecords();
        } catch (Throwable $e) {
            throw new CustomException("CSV parsing failed for {$fileKey}: " . $e->getMessage());
        }
    }

    public function readCsvFromS3UsingSelect(string $fileKey): int
    {
        try {

            $result = $this->s3Client->selectObjectContent([
                'Bucket' => config('filesystems.disks.s3-private.bucket'),
                'Key' => $fileKey,
                'ExpressionType' => 'SQL',
                'Expression' => 'SELECT * FROM S3Object LIMIT 1',
                'InputSerialization' => [
                    'CSV' => [
                        'FileHeaderInfo' => 'NONE',
                    ],
                    'CompressionType' => 'NONE',
                ],
                'OutputSerialization' => [
                    'CSV' => [],
                ],
            ]);

            foreach ($result['Payload'] as $event) {
                if (isset($event['Records']['Payload'])) {
                    return (int) trim((string) $event['Records']['Payload']);
                }
            }

            return 0;
        } catch (Exception $e) {
            throw new \Exception("S3 Select error: " . $e->getMessage());
        }
    }
}
