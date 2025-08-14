<?php

namespace App\Http\Controllers\api\v1;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Services\v1\Setting;
use Symfony\Component\HttpFoundation\Response;
use App\Http\Requests\CountryStateCityRequest;

class SettingController extends Controller
{
    /**
     * @var array
     */
    protected $response = [];

    /**
     * @var object
     */
    protected $settingService;

    /**
     * @var object
     */
    protected $startExecutionTime;

    /**
     * @var object
     */
    protected $endExecutionTime;

    /**
     * @var int
     */
    protected $status = Response::HTTP_OK;

    /**
     * @var string
     */
    protected $message = '';

    /**
     * @var authUser
     */
    protected $user;


    public function __construct()
    {
        $this->settingService = new Setting;
        $this->startExecutionTime = microtime(true);
    }

    public function getPrivacyPolicy()
    {
        try {
            $this->response = $this->settingService->getAction('privacy', 'getTermsAndConditions');
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->endExecutionTime)
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function getTermsAndConditions()
    {
        try {
            $this->response = $this->settingService->getAction('terms', 'getTermsAndConditions');
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->endExecutionTime)
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * if id, name is in request param then return suggested article associated to that id, name
     * else return all suggested articles
     * @param Request req
     * @return object
     */
    public function getSuggestedArticles(Request $req)
    {
        try {
            $this->response = $this->settingService->getAction($req, 'getSuggestedArticles');
            if (empty($this->response)) {
                $this->status = Response::HTTP_NOT_FOUND;
                $this->message = __('message.no_suggestedarticle_found');
            } else {
                $this->message = __('message.suggestedarticle_fetched_successful');
            }
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }
    /**
     * get infoContext
     */
    public function getinfoContext(Request $request)
    {
        try {
            $this->response = $this->settingService->getAction($request , 'getinfoContext');
            if (empty($this->response)) {
                $this->status = Response::HTTP_NOT_FOUND;
                $this->message = __('message.not_found' , ['name' => $request->get('PageName')]);
            }
            else{
                $this->message = __('message.fetched_successfully' , ['name' => $request->get('PageName')]);
            }
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Throwable $th) {
            return $this->apiException($th);
        }
    }
    //get info context updated
    public function getinfoContextUpdated(Request $request)
    {
        try {
            $this->response = $this->settingService->getAction($request , 'getinfoContextUpdated');
            if (empty($this->response)) {
                $this->status = Response::HTTP_NOT_FOUND;
                $this->message = __('message.not_found', ['name' => 'Info Context']);
            }
            else{
                $this->message = __('message.fetched_successfully' , ['name' => 'Info Context']);
            }
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Throwable $th) {
            return $this->apiException($th);
        }
    }
    //get function
    public function getFunction()
    {
        try {
            $this->response = $this->settingService->getAction("", "getFunction");
            if (empty($this->response)) {
                $this->status = Response::HTTP_NOT_FOUND;
                $this->message = trans('message.problem_occured_while_fetching_team_member');
            } else {
                $this->message = 'success';
            }
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    //get user Roles
    public function getUserRoles(Request $request)
    {
        try {
            $this->response = $this->settingService->getAction($request, "getUserRoles");
            if (empty($this->response)) {
                $this->status = Response::HTTP_NOT_FOUND;
                $this->message = trans('message.problem_occured_while_fetching_team_member');
            } else {
                $this->message = 'success';
            }
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    // get Partner  or User Status

    public function getPartnerOrUserStatus(Request $request)
    {
        try {
            $this->response = $this->settingService->getAction($request, "getPartnerOrUserStatus");
            if (empty($this->response)) {
                $this->status = Response::HTTP_NOT_FOUND;
                $this->message = trans('message.problem_occured_while_fetching_team_member_status');
            } else {
                $this->message = 'success';
            }
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    //get countries
    public function getCountriesStatesCities(CountryStateCityRequest $request)
    {
        try {
            if ($request->Type == 'State') {
                $this->response = $this->settingService->getAction($request, 'getStates');
                $this->message = trans('message.problem_occured_while_fetching_States');
            } elseif ($request->get('Type') == 'City') {
                $this->response = $this->settingService->getAction($request, 'getCities');
                $this->message = trans('message.problem_occured_while_fetching_cities');
            } else {
                $this->response = $this->settingService->getAction("", "getCountries");
                $this->message = trans('message.problem_occured_while_fetching_countries');
            }
            if (empty($this->response)) {
                $this->status = Response::HTTP_NOT_FOUND;
            } else {
                $this->message = 'success';
            }
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * unmatch ocs assets against created assets for automation testing purposes
     */
    public function disconnectSubscriptionConnector(Request $req)
    {
        $validator = $this->getValidationFactory()->make($req->all(), ['Email' => 'required|exists:User'], [
            'Email.required' => trans('message.combined_required_field_validation', ['name' => 'Email']),
            'Email.exists' => trans('message.invalid_data'),
        ]);

        if ($validator->fails()) {
            return response()->json(
                ['status' => Response::HTTP_UNPROCESSABLE_ENTITY, 'message' => $validator->errors()],
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
        try {
            $this->response =  $this->settingService->disconnectSubscriptionConnector($req);
            return $this->sendResponse(
                __('message.updated_successfully', ['name' => 'Connectors']),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            $this->apiException($e);
        }
    }
}
