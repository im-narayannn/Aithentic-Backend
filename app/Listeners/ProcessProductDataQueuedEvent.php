<?php

namespace App\Listeners;

use App\Events\v8\ExportFiles;
use App\Events\v8\ProductDataQueuedEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProcessProductDataQueuedEvent
{
    protected $client;
    protected $indexName;
    protected $userId;

    /**
     * Create the event listener.
     */
    public function __construct() {
        $this->indexName = config('scout.opensearch.index');
        $this->client = app('opensearch');
    }

    /**
     * Handle the event.
     */
    public function handle(ProductDataQueuedEvent $event): void {
        $operation = $event->eventType;
        $data = $event->data;
        $this->userId = $event->userId;

        switch ($operation) {
            case 'insert':
                $this->insertProduct($data);
                break;

            case 'update':
                $this->updateProduct($data);
                break;

            case 'bulkUpload':
                $this->bulkUploadProducts($data);
                break;

            case 'bulkUpdate':
                $this->bulkUpdateProducts($data);
                break;

            default:
                // Handle unknown operation type
                Log::warning("Unknown operation: {$operation}");
                break;
        }
    }

    // Insert a single product
    protected function insertProduct(array $data) {
        // Format dates before inserting into OpenSearch
        $data = $this->formatDatesForOpenSearch($data);
        $params = [
            'index' => $this->indexName,
            'id'    => $data['BrandProductId'],
            'body'  => $data
        ];

        $this->client->index($params);
        $this->fireWebSocketEvent();
    }

    // Update a single product
    protected function updateProduct(array $data) {
        // Format dates before inserting into OpenSearch
        $data = $this->formatDatesForOpenSearch($data);
        $params = [
            'index' => $this->indexName,
            'id'    => $data['BrandProductId'],
            'body'  => [
                'doc' => $data,
                'doc_as_upsert' => true,  // If the document doesn't exist, create it
            ]
        ];

        $this->client->update($params);
        $this->fireWebSocketEvent();
    }

    // Bulk upload products
    protected function bulkUploadProducts(array $data) {
        $params = ['body' => []];

        foreach ($data as $document) {
            // Format dates before inserting into OpenSearch
            $document = $this->formatDatesForOpenSearch($document);
            $params['body'][] = [
                'index' => [
                    '_index' => $this->indexName,
                    '_id'    => $document['BrandProductId'], // Use a unique ID for each document
                ]
            ];

            // Add the document data
            $params['body'][] = $document;
        }

        // Execute the bulk operation
        $this->client->bulk($params);
        $this->fireWebSocketEvent();
    }

    // Bulk update products
    protected function bulkUpdateProducts(array $data) {
        $params = ['body' => []];

        foreach ($data as $document) {
            // Format dates before inserting into OpenSearch
            $document = $this->formatDatesForOpenSearch($document);
            $params['body'][] = [
                'update' => [
                    '_index' => $this->indexName,
                    '_id'    => $document['id'], // Use the document ID for the update
                ]
            ];

            // Add the document update data
            $params['body'][] = [
                'doc' => $document,
                'doc_as_upsert' => true // Enables upsert for this document
            ];
        }

        // Execute the bulk operation
        $this->client->bulk($params);
        $this->fireWebSocketEvent();
    }

    protected function formatDatesForOpenSearch(array $data, array $dateFields = ['CreatedAt', 'UpdatedAt']) {
        foreach ($dateFields as $field) {
            if (!empty($data[$field])) {
                $data[$field] = getHelperFunctions()->formatDateToISO8601($data[$field]);
            }
        }
        return $data;
    }

    protected function fireWebSocketEvent() {
        // Fire the WebSocket event
        $clientId = DB::table('UserClientLink')->where('UserId', $this->userId)->value('ClientId');
        $users = findTeamMembers($clientId, '', ACTIVE);
        foreach ($users as $user) {
            ExportFiles::dispatch(PRODUCT_LISTING, [], $this->userId, PRODUCT_LISTING, $user);
        }
    }
}
