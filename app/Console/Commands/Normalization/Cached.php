<?php

namespace App\Console\Commands\Normalization;

use App\Console\Commands\Normalization\Services\KeyGenerator;
use App\Console\Commands\Normalization\Services\ResponseBuilder;
use App\Console\Commands\Normalization\Services\DataRetriever;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Log;

class Cached
{
    /**
     * @var object The input request object containing parameters for the operation.
     */
    private $request;

    /**
     * @var KeyGeneratorInterface The interface responsible for generating unique cache keys.
     */
    private $keyGenerator;

    /**
     * @var DataRetrieverInterface The interface responsible for retrieving data based on the request.
     */
    private $dataRetriever;

    /**
     * @var ResponseBuilderInterface The interface responsible for building the response structure.
     */
    private $responseBuilder;

     /**
     * @var string The input module object containing parameters for the operation.
     */
    private $module;

    /**
     * Constructor to initialize the Cached class with required dependencies.
     *
     * @param object $request The input request object.
     * @param KeyGenerator $keyGenerator Service for generating unique keys.
     * @param DataRetriever $dataRetriever Service for retrieving data.
     * @param ResponseBuilder $responseBuilder Service for building response data.
     */
    public function __construct(KeyGenerator $keygenerator,DataRetriever $dataRetriever,ResponseBuilder $responseBuilder, object $request, string $module)
    {
        $this->request = $request;
        $this->module = $module;
        $this->keyGenerator = $keygenerator;
        $this->dataRetriever = $dataRetriever;
        $this->responseBuilder = $responseBuilder;
    }

    /**
     * Main process method to handle caching and data retrieval.
     *
     * @return array The response array containing data and additional information.
     * @throws \Exception If an error occurs during processing.
     */
    public function process(): array
    {
        try {
            $response = $this->dataRetriever->retrieve($this->request);
            // Build and return the response
            return $this->responseBuilder->buildResponse($response);
        } catch (\Exception $e) {
            Log::channel('queue_custom_channel')->error('Error in Cached::process: ' . $e->getMessage());
            throw $e;
        }
    }
}
