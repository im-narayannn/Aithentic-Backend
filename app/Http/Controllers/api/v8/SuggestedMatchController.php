<?php

namespace App\Http\Controllers\api\v8;

use App\Exceptions\CustomException;
use App\Http\Controllers\Controller;
use App\Services\v8\AADService;
use App\Services\v8\SuggestedMatchService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use InvalidArgumentException;

class SuggestedMatchController extends Controller {
    /**
     * @var object
     */
    private $startExecutionTime;

    /**
     * @var array
     */
    private $response;

    /**
     * @var string
     */
    private $message;

    /**
     * @var object
     */
    private $suggestedMatchService;

    /**
     * @var int $status
     */
    protected $status = Response::HTTP_OK; // 200


    /**
     * This used to initialize the initial objects
     *
     */
    public function __construct(SuggestedMatchService $suggestedMatchService) {
        $this->startExecutionTime = microtime(true);
        $this->suggestedMatchService = $suggestedMatchService;
    }

    public function getSuggestedMatchesListing(Request $req) {
        try {
            $this->response = $this->suggestedMatchService->getAction($req, 'getSuggestedMatchesListing');
            $this->message = __('message.fetched_successfully', ['name' => 'Suggested Matches']);
            return $this->sendResponse(
                $this->response['message'],
                $this->response['status'],
                $this->response['data'],
                executionTime: $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function getSuggestedMatchesMetaStatus(Request $req) {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId ?? throw new CustomException(
                'ClientId not found',
                Response::HTTP_UNAUTHORIZED
            );
            $dataSourceId = $req->dataSourceId ?? throw new InvalidArgumentException(
                'DataSourceId not found',
                Response::HTTP_UNAUTHORIZED
            );
            $data = [
                'ClientId' => $clientId,
                'DataSourceId' => $dataSourceId,
            ];
            return $this->suggestedMatchService->getAction($data, 'getSuggestedMatchesMetaStatus');
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    public function getFilterOptions(Request $req) {
        try {
            $this->response = $this->suggestedMatchService->getAction($req, 'getFilterOptions');
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Filters']),
                $this->status,
                $this->response,
                executionTime: $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }
}
