<?php

namespace App\Services\v7;

use App\Events\v7\ExportFilesV7;
use Aws\S3\S3Client;
use Exception;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel;
use Symfony\Component\HttpFoundation\Response;

class BulkUploadService {
    /**
     * Handles exporting a template file.
     *
     * @param  \Illuminate\Http\Request  $request
     * @throws \Exception If broadcasting fails.
     */
    public function downloadTemplate($request) {
        try {
            $request->merge(['ExportType' => Excel::XLSX]);
            // Broadcast an event to start file export
            broadcast(new ExportFilesV7(TECHNOLOGY_TEMPLATE, (object)$request->all(), auth('api')->user()));
            return ['status' => Response::HTTP_OK];
        } catch (\Exception $e) {
            // Throw an error if something goes wrong
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

     /**
     * Handle the multipart file upload to S3 for different modules.
     */
    public function upload($request, $module) {
        $request->validate([
            'file' => 'required|file',
        ]);

        try {
            $file = $request->file('file');
            $filePath = $file->getRealPath();
            $fileName = uniqid() . '_' . $file->getClientOriginalName();
            $bucket = config('filesystems.disks.s3.bucket');
            $partSize = 5 * 1024 * 1024; // 5 MB per part
            $header = '';

            // Initialize S3 client
            $s3Client = new S3Client([
                'region' => config('filesystems.disks.s3.region'),
                'version' => 'latest',
                'credentials' => [
                    'key' => config('filesystems.disks.s3.key'),
                    'secret' => config('filesystems.disks.s3.secret'),
                ],
            ]);

            // Define dynamic path based on module
            $s3Path = "{$module}/" . generateClientFolderName() . $fileName;

            // Initiate multipart upload
            $uploadId = $s3Client->createMultipartUpload([
                'Bucket' => $bucket,
                'Key' => $s3Path,
            ])['UploadId'];

            $fileHandle = fopen($filePath, 'r');
            $parts = [];
            $partNumber = 1;

            // Read and store the header row
            if (!feof($fileHandle)) {
                $header = fgets($fileHandle);
            }

            while (!feof($fileHandle)) {
                $data = $header; // Include header in each part

                // Read lines and accumulate until reaching part size
                while (strlen($data) < $partSize && !feof($fileHandle)) {
                    $line = fgets($fileHandle);
                    $data .= $line;
                }

                // Upload each part
                $result = $s3Client->uploadPart([
                    'Bucket' => $bucket,
                    'Key' => $s3Path,
                    'UploadId' => $uploadId,
                    'PartNumber' => $partNumber,
                    'Body' => $data,
                ]);

                // Store the ETag and PartNumber for the uploaded part
                $parts[] = [
                    'PartNumber' => $partNumber,
                    'ETag' => $result['ETag'],
                ];

                $partNumber++;
            }

            fclose($fileHandle);

            // Complete the multipart upload
            $s3Client->completeMultipartUpload([
                'Bucket' => $bucket,
                'Key' => $s3Path,
                'UploadId' => $uploadId,
                'MultipartUpload' => ['Parts' => $parts],
            ]);

            return [
                'message' => 'File uploaded successfully.',
                'fileName' => $fileName,
                'url' => Storage::disk('s3')->url($s3Path),
                'status' => Response::HTTP_OK
            ];

        } catch (Exception $e) {
            // Abort multipart upload if error occurs
            if (isset($uploadId)) {
                $s3Client->abortMultipartUpload([
                    'Bucket' => $bucket,
                    'Key' => $s3Path,
                    'UploadId' => $uploadId,
                ]);
            }

            return [
                'error' => $e->getMessage(),
                'status' => Response::HTTP_UNPROCESSABLE_ENTITY
            ];
        }
    }
}
