<?php

/**
 * Service Provider for AWS S3 Client Integration
 *
 * This file is part of the Laravel application and is responsible for registering
 * and configuring the AWS S3 Client used throughout the application.
 *
 * @package    App\Providers
 * @author     Lalit kumar <lalit@aithentic.com>
 * @copyright  Copyright (c) 2025 Your Company
 * @license    https://opensource.org/licenses/MIT MIT License
 */

namespace App\Services\v8;

use App\Console\Commands\DownloadTechnologyTemplate;
use App\Events\v8\UpdateUserInRealTime;
use App\Exceptions\CustomException;
use App\Jobs\v8\MetaDataAsset\ProcessUploadedFileJob;
use App\Models\MetadataAssets\MetaDataAssetCreation;
use App\Models\MetadataAssets\MetaDataAssetTemp;
use App\Repository\MetaDataAssetCreationRepository;
use App\Repository\MetaDataAssetTempRepository;
use App\Repository\ValidationMessageRepository;
use App\Services\Traits\v8\BulkUploadFileTrait;
use App\Services\Traits\v8\TechnologyTrait;
use App\Services\Traits\v8\ValidateBulkUploadFileTrait;
use Aws\S3\S3Client;
use Exception;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Str;
use Illuminate\Http\UploadedFile;
use App\Utils\S3Utility;
use Illuminate\Support\Facades\DB;

class BulkUploadService {

    use TechnologyTrait, ValidateBulkUploadFileTrait, BulkUploadFileTrait;

    private const UPLOAD_FOLDER = 'bulk-upload-assets/files/';
    private const INVALID_FILE_ID_MESSAGE = 'Invalid file ID';
    private const FILE_UPLOAD_FAILED = 'File upload failed';
    protected $multipartThreshold = 5 * 1024 * 1024;
    protected $s3Client;
    protected $repository;
    protected $s3Utility;
    protected $metaDataTempRepo;
    protected $validationMessgeRepo;


    public function __construct(
        S3Client $s3Client,
        MetaDataAssetCreationRepository $repository,
        MetaDataAssetTempRepository $metaDataTempRepo,
        S3Utility $s3Utility,
        ValidationMessageRepository $validationMessgeRepo
    ) {
        $this->s3Utility = $s3Utility;
        $this->repository = $repository;
        $this->metaDataTempRepo = $metaDataTempRepo;
        $this->s3Client = $s3Client;
        $this->validationMessgeRepo = $validationMessgeRepo;
    }

    /**
     * Handles exporting a template file.
     *
     * @param  \Illuminate\Http\Request  $request
     * @throws \Exception If broadcasting fails.
     */
    public function downloadTemplate() {
        try {
            $user = auth('api')->user();
            // Broadcast an event to start file export
            $url = (new DownloadTechnologyTemplate(TECHNOLOGY_TEMPLATE, $user))->handle();
            $payload = [
                'url' => $url,
                'user' => $user->UserId,
                'event' => TECHNOLOGY_TEMPLATE,
            ];
            broadcast(new UpdateUserInRealTime($user->UserId, $payload));
            return ['status' => Response::HTTP_OK];
        } catch (\Exception $e) {
            // Throw an error if something goes wrong
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    public function initiateUpload(string $fileName, int $fileSize, bool $forcefullyUpload): array
    {

        $checksum = null;
        if(!$forcefullyUpload){

            // Step 1: Generate checksum using filename, filesize, and MIME typ
            Log::info(BULK_FILE_UPLOAD, ['fileName' => $fileName, 'fileSize' => $fileSize]);
            $checksumInput = $fileName . '|' . $fileSize . '|csv';
            $checksum = hash('sha256', $checksumInput);

            // Step 2: Check if this checksum already exists
            $exists = $this->repository->findBy('Checksum', $checksum);

            if ($exists) {
                return [
                    'error' => 'File with same content already exists',
                    'status' => Response::HTTP_UNPROCESSABLE_ENTITY,
                ];
            }
        }

        $fileId = Str::uuid()->toString();
        $fileKey = self::UPLOAD_FOLDER. $fileName;

        $uploadId = null;

        if ($fileSize >= $this->multipartThreshold) {
            $multipartData = $this->s3Utility->initiateMultipartUpload($fileKey);
            $uploadId = $multipartData['upload_id'];
        }

        $user = auth('api')->user();
        $clientId = $user->userClientLink->ClientId;

        // Add related data to MetaDataAssetCreation table
        // Prepare the process data for insertion
        $processData = [
            'ClientId' =>   $clientId,
            'UpdatedBy' =>  $user->UserId,
            'CreatedBy' =>  $user->UserId,
            'FileId' => $fileId, // We make it for the client App
            'FileKey' => $fileKey,
            'UploadId' => $uploadId, // We get it from AWS S3
            'Checksum' => $checksum,
            'MetaDataAssetCreationStatus' => MetaDataAssetCreation::STATUS_PENDING,
        ];

        // Create a new metadata asset record and return the result
        $this->repository->create($processData);

        return [
            "message" => 'File upload initiated successfully',
            'status' => Response::HTTP_OK,
            'file_id' => $fileId,
        ];
    }

    public function simpleUpload(string $fileId, UploadedFile $file)
    {
        try {
            $upload = $this->repository->findBy('FileId', $fileId);

            if (!$upload) {
                throw new CustomException(self::INVALID_FILE_ID_MESSAGE, Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $isUploaded = $this->s3Utility->simpleUpload($upload->FileKey, $file->get());
            if (!$isUploaded) {
                throw new CustomException(self::FILE_UPLOAD_FAILED, Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            // Update the status in the database
            $this->repository->updateStatus($upload->MetaDataAssetCreationId, MetaDataAssetCreation::STATUS_UPLOADED);

            // Process the uploaded file
            ProcessUploadedFileJob::dispatch($upload->FileKey, $fileId);
            return [
                'status' => Response::HTTP_OK,
                'message' => 'File uploaded successfully',
            ];
        } catch (Exception $e) {
            Log::channel(BULK_FILE_UPLOAD)->error(self::FILE_UPLOAD_FAILED, [
                'error' => $e->getMessage(),
            ]);
            throw new CustomException(self::FILE_UPLOAD_FAILED . ': ' . $e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function uploadChunk(string $fileId, UploadedFile $chunk, int $chunkNumber): array
    {
        try {
            $upload = $this->repository->findBy('FileId', $fileId);

            if (!$upload || !$upload->UploadId) {
                throw new CustomException('Invalid file ID or not a multipart upload', Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $params = [
                'Bucket' => config('filesystems.disks.s3-private.bucket'),
                'Key' => $upload->FileKey,
                'UploadId' => $upload->UploadId,
                'PartNumber' => $chunkNumber,
                'Body' => $chunk->get(),
            ];

            return $this->s3Utility->uploadPart($params);
        } catch (Exception $e) {
            Log::channel(BULK_FILE_UPLOAD)->error("Failed to update status", [
                'error' => $e->getMessage(),
            ]);
            throw new CustomException('Failed to update status: ' . $e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function completeUpload(string $fileId, array $parts)
    {
        $upload = $this->repository->findBy('FileId', $fileId);

        if (!$upload) {
            throw new CustomException(self::INVALID_FILE_ID_MESSAGE, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($upload->UploadId) {
            $params = [
                'Bucket' => config('filesystems.disks.s3-private.bucket'),
                'Key' => $upload->FileKey,
                'UploadId' => $upload->UploadId,
                'MultipartUpload' => [
                    'Parts' => $parts,
                ],
            ];

            $this->s3Utility->completeMultipartUpload($params);
        }

        $this->repository->updateStatus($upload->MetaDataAssetCreationId, MetaDataAssetCreation::STATUS_UPLOADED);

        // Process the uploaded file
        ProcessUploadedFileJob::dispatch($upload->FileKey, $fileId);

        return [
            'status' => Response::HTTP_OK,
            'message' => 'File uploaded successfully',
        ];
    }

    public function cancelUpload(string $fileId): bool
    {
        $upload = $this->repository->findBy('FileId', $fileId);

        if (!$upload) {
            throw new CustomException(Self::INVALID_FILE_ID_MESSAGE);
        }

        if ($upload->UploadId) {
            $this->s3Utility->abortMultipartUpload($upload->FileKey, $upload->UploadId);
        }

        $this->repository->updateStatus($fileId, MetaDataAssetCreation::STATUS_CANCELLED);
        return true;
    }

    public function getRecordsToImportViaTechGroup($data) {
        $perPage = $data['PerPage'] ?? 10;

        $metaDataAssetRecord = $this->repository->getValidatedFileById($data['file_id']);

        if (!$metaDataAssetRecord) {
            throw new CustomException(self::INVALID_FILE_ID_MESSAGE, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $recordsQuery = $this->repository->getAssetValidationSummaryQueryBuilder($metaDataAssetRecord->MetaDataAssetCreationId);

        Log::channel(BULK_FILE_UPLOAD)->info("-------------------------------------------");


        Log::channel(BULK_FILE_UPLOAD)->info("Start of sorting");
        $recordsQuery = self::applySortingWithoutRequest($recordsQuery, $data['sortModel']);
        Log::channel(BULK_FILE_UPLOAD)->info("End of sorting");

        Log::channel(BULK_FILE_UPLOAD)->info("Start of filtering");
        $recordsQuery = self::applyAdvancedFiltersWithoutRequestObject($data['filterModel'], $recordsQuery);
        Log::channel(BULK_FILE_UPLOAD)->info("End of filtering");

        Log::channel(BULK_FILE_UPLOAD)->info("Start of pagination");
        $recordsData = $recordsQuery->paginate($perPage);
        Log::channel(BULK_FILE_UPLOAD)->info("End of pagination");


        $fileName = getHelperFunctions()->getFileNameFromS3Key($metaDataAssetRecord->FileKey);

        return [
            'status' => Response::HTTP_OK,
            'data' => $recordsData,
            'file_name' => $fileName,
        ];
    }

    public function getValidationSummary($request)
    {
        try {
            $metaData = $this->repository->getValidatedFileById($request->file_id);

            if (!$metaData) {
                throw new CustomException(self::INVALID_FILE_ID_MESSAGE, Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $summaryData = $this->metaDataTempRepo->getValidationSummaryData($request, $metaData->MetaDataAssetCreationId);

            $recordsQuery = $this->metaDataTempRepo->paginateValidatedAssets($request, $metaData);

            $recordsQuery = self::applySortingWithoutRequest($recordsQuery, $request->sortModel);

            $recordsQuery = self::applyAdvancedFiltersWithoutRequestObject($request->filterModel, $recordsQuery);

            $recordsData = $recordsQuery->paginate($request->PerPage);

            return [
                'data' => $recordsData,
                'counts' => [
                    'Error' => $summaryData['severity_counts']->get('Error', 0),
                    'Warning' => $summaryData['severity_counts']->get('Warning', 0),
                    'Ready' => $summaryData['without_issues_count'],
                ],
            ];
        } catch (\Throwable $e) {
            Log::channel(BULK_FILE_UPLOAD)->error("getValidationSummary failed", ['error' => $e->getMessage()]);
            throw new CustomException('Error fetching validation summary: ' . $e->getMessage());
        }
    }

    public function discard(string $fileId): bool
    {
        $upload = $this->repository->getValidatedFileById('FileId', $fileId);

        if (!$upload) {
            throw new CustomException(self::INVALID_FILE_ID_MESSAGE, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Move all related records in MetaDataAssetTemp to Archive table is pending
        $this->repository->updateStatus($upload->MetaDataAssetCreationId, MetaDataAssetCreation::STATUS_DISCARDED);

        return true;
    }

    public function getValidationResults(string $fileId, $techTypeId, $techGroupId): array
    {

        $uploadFildeCollection = $this->repository->getValidatedFileById($fileId);

        if (!$uploadFildeCollection) {
            throw new CustomException(self::INVALID_FILE_ID_MESSAGE, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->validationMessgeRepo->getValidationResults($uploadFildeCollection->MetaDataAssetCreationId, $techTypeId, $techGroupId);
    }

    public function validateUpload($request)
    {
        $fileId = $request->file_id;

        $metaData = $this->repository->getValidatedFileById($fileId);

        if (!$metaData) {
            throw new CustomException(self::INVALID_FILE_ID_MESSAGE, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($request->has('TechGroupId') && $request->has('TechTypesId')) {
            return $this->validateByTechGroupAndTechType($request->TechGroupId, $request->TechTypesId, $metaData);
        } elseif ($request->has('Data')) {
            return $this->validateByData($request->Data, $metaData);
        } else {
            throw new CustomException('Invalid request parameters', Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    private function validateByTechGroupAndTechType(int $techGroupId, int $techTypeId, $metaData)
    {
        // Mark relevant rows as pending and validating
        DB::table('MetaDataAssetTemp')
            ->where([
                ['MetaRequestId', '=', $metaData->MetaDataAssetCreationId],
                ['TechGroupId', '=', $techGroupId],
                ['TechTypeId', '=', $techTypeId],
                ['ValidationStatus', '=', MetaDataAssetTemp::VALIDATION_STATUS_INVALID],
            ])
            ->update([
                'Status'           => MetaDataAssetTemp::STATUS_PENDING,
                'ValidationStatus' => MetaDataAssetTemp::VALIDATION_STATUS_VALIDATING,
            ]);

        return $this->processAndValidateBatches($metaData);
    }

    private function validateByData(array $data, $metaData)
    {
        $batchSize = defined('BATCH_SIZE') ? BATCH_SIZE : 1000;
        $updateCols = null;
        $batch = [];

        foreach ($data as $row) {
            $tempData = $this->transformRow($row, $metaData->MetaDataAssetCreationId, $metaData);

            $record = array_merge(
                ['MetaDataAssetTempId' => $row['MetaDataAssetTempId']],
                $tempData,
                [
                    'ValidationStatus' => MetaDataAssetTemp::VALIDATION_STATUS_VALIDATING,
                    'Status'           => MetaDataAssetTemp::STATUS_PENDING,
                ]
            );

            $updateCols ??= array_diff(array_keys($record), ['MetaDataAssetTempId']);
            $batch[] = $record;

            if (count($batch) >= $batchSize) {
                MetaDataAssetTemp::upsert($batch, ['MetaDataAssetTempId'], $updateCols);
                $batch = [];
            }
        }

        if ($batch) {
            MetaDataAssetTemp::upsert($batch, ['MetaDataAssetTempId'], $updateCols);
        }

        return $this->processAndValidateBatches($metaData);
    }

    private function processAndValidateBatches($metaData)
    {
        $this->metaDataTempRepo->processTechMappingsInBatches($metaData->MetaDataAssetCreationId);

        $groupedValidateBatchId = $this->metaDataTempRepo->getGroupedValidateBatchId($metaData->MetaDataAssetCreationId);

        foreach ($groupedValidateBatchId as $batch) {
            $batchId = $batch->ValidateBatchId;
            $assetsData = $this->metaDataTempRepo->getAssetsByBatchId($metaData->MetaDataAssetCreationId, $batchId);

            if (empty($assetsData)) {
                continue;
            }

            // Assuming this is a heavy operation, break into smaller parts if needed
            return $this->validateAssets($assetsData, $metaData->ClientId, $metaData->CreatedBy);
        }
        return true;
    }
}
