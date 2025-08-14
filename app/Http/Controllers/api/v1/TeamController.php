<?php

namespace App\Http\Controllers\api\v1;

use App\Events\v1\ExportFiles;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\v1\{
  TeamMember as TeamMemberService,
  Technology,
};
use Symfony\Component\HttpFoundation\Response;
use App\Http\Requests\{
  TeamMember as TeamMemberRequest,
  FilterRequest,
  UpdateAssignedUser,
};

class TeamController extends Controller
{
  /**
   * @var array
   */
  protected $response = [];

  /**
   * @var int
   */
  protected $status = Response::HTTP_OK;

  /**
   * @var string
   */
  protected $message = '';

  /**
   * @var string
   */
  protected $startExecutionTime;

  /**
   * @var string
   */
  protected $assignedUsers = 'Assigned Users';

  public function __construct()
  {
    $this->teamMember = new TeamMemberService();
    $this->startExecutionTime = microtime(true);
    $this->technology = new Technology();
  }

  //save Partner
  public function storeOrUpdate(TeamMemberRequest $request)
  {
    try {
      $user = auth('api')->user();
      $data = [];
      if ($user) {
        if ($request->filled('Type') && $request->get('Type') == 'Update') {
          $teamMemberExists = $this->teamMember->findTeamMember($request->get('Id'));
          if ($teamMemberExists) {
            $response = $this->teamMember->update($request);
            if (empty($response)) {
              $status = Response::HTTP_UNPROCESSABLE_ENTITY;
              $msg = trans('message.cannot_delete_team_member');
              return response()->json([
                'status' => $status,
                'message' => $msg,
              ], $status);
            } else {
              $msg = trans('message.team_member_updated_successfully');
            }
          } else {
            $status = Response::HTTP_NOT_FOUND;
            $msg = trans('message.no_team_member_found_with_id');
          }
        } else {
          $response = $this->teamMember->store($request);
          $msg = trans('message.team_member_created_successfully');
        }
        if (empty($response)) {
          $status = Response::HTTP_NOT_FOUND;
          $message = trans('message.problem_occured_while_creating_team_member');
        } else {
          $status = Response::HTTP_OK;
          $message = $msg;
        }
      } else {
        $status = Response::HTTP_NOT_FOUND;
        $message = trans('message.user_not_found');
      }
      return response()->json([
        'status' => $status,
        'message' => $message,
      ], $status);
    } catch (\Exception $e) {
      //app('sentry')->captureException($e);
      return $this->apiException($e);
    }
  }

  //get TeamMember
  public function getTeamMember(Request $request)
  {
    try {
      $user = auth('api')->user();
      $data = [];
      if ($user) {
        $data = $this->teamMember->getTeamMember($request);

        if (empty($data)) {
          $status = Response::HTTP_NOT_FOUND;
          $message = trans('message.problem_occured_while_creating_team_member');
        } else {
          $status = Response::HTTP_OK;
          $message = 'success';
        }
      } else {
        $status = Response::HTTP_NOT_FOUND;
        $message = trans('message.user_not_found');
      }
      return response()->json([
        'status' => $status,
        'message' => $message,
        'data' => $data,
      ], $status);
    } catch (\Exception $e) {
      //app('sentry')->captureException($e);
      return $this->apiException($e);
    }
  }

  //find team member
  public function find(Request $request)
  {
    $this->validate($request, ['Id' => 'required'], ['Id.required' => trans('message.id_is_requried')]);
    try {
      $user = auth('api')->user();
      $teamMember = [];
      if ($user) {
        if ($request->filled('Id')) {
          $teamMember = $this->teamMember->findTeamMember($request->get('Id'));
          if (empty($teamMember)) {
            $status = Response::HTTP_NOT_FOUND;
            $message = trans('message.no_team_member_found_with_id');
          } else {
            $status = Response::HTTP_OK;
            $message = trans('message.team_member_fetched_successfully');
          }
        }
      } else {
        $status = Response::HTTP_NOT_FOUND;
        $message = trans('message.user_not_found');
      }
      return response()->json([
        'status' => $status,
        'message' => $message,
        'data' => $teamMember ?? [],
      ], $status);
    } catch (\Exception $e) {
      //app('sentry')->captureException($e);
      return $this->apiException($e);
    }
  }

  //delete Location
  public function delete(Request $request)
  {
    $this->validate($request, ['Id' => 'required'], ['Id.required' => trans('message.id_is_requried')]);
    try {
      $this->response = $this->teamMember->delete($request);
      if (empty($this->response)) {
        $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
        $this->message = __('message.cannot_delete_team_member');
      } elseif (is_array($this->response) && $this->response['isSubscriberUser']) {
        $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
        $this->message = __('message.cannot_delete_subscriber');
      } elseif ($this->response) {
        $this->message = __('message.deleted_successfully', ['name' => 'Team member']);
      }
      return $this->sendResponse(
        $this->message,
        $this->status,
        $this->response,
        $this->executionTime($this->startExecutionTime, $this->calculateTime())
      );
    } catch (\Exception $e) {
      $this->apiException($e);
    }
  }


  //getTeam Member Location
  public function getTeamMemberLocation(FilterRequest $request)
  {
    try {
      $user = auth('api')->user();
      $data = [];
      if ($user) {
        $data = $this->teamMember->getTeamMemberLocation($request);

        if (empty($data)) {
          $status = Response::HTTP_NOT_FOUND;
          $message = trans('message.problem_occured_while_creating_team_member');
        } else {
          $status = Response::HTTP_OK;
          $message = 'success';
        }
      } else {
        $status = Response::HTTP_NOT_FOUND;
        $message = trans('message.user_not_found');
      }
      return response()->json([
        'status' => $status,
        'message' => $message,
        'data' => $data,
      ], $status);
    } catch (\Exception $e) {
      //app('sentry')->captureException($e);
      return $this->apiException($e);
    }
  }

  //get Team Member According to Status
  public function getTeamMemberAccStatus(Request $request)
  {
    try {
      $user = auth('api')->user();
      $data = [];
      if ($user) {
        $data = $this->teamMember->getTeamMemberAccStatus($request);

        if (empty($data)) {
          $status = Response::HTTP_NOT_FOUND;
          $message = trans('message.problem_occured_while_creating_team_member');
        } else {
          $status = Response::HTTP_OK;
          $message = 'success';
        }
      } else {
        $status = Response::HTTP_NOT_FOUND;
        $message = trans('message.user_not_found');
      }
      return response()->json([
        'status' => $status,
        'message' => $message,
        'data' => $data,
      ], $status);
    } catch (\Exception $e) {
      //app('sentry')->captureException($e);
      return $this->apiException($e);
    }
  }
  //activiate Deactiviate Team Member
  public function activiateDeactiviateTeamMember(Request $request)
  {
    $this->validate(
      $request,
      ['Id' => 'required|exists:User,UserId', 'Status' => 'required'],
      [
        'Id.required' => trans('message.id_is_requried'),
        'status.required' => trans('message.status_is_requried'),
        'status.exists' => trans('message.status_does_not_exist')
      ]
    );
    try {
      $user = auth('api')->user();
      $data = [];

      $data = $this->teamMember->activiateDeactiviateTeamMember($request, $request->get('Id'));
      if (empty($data)) {
        $status = Response::HTTP_UNPROCESSABLE_ENTITY;
        $message = trans('message.cannot_delete_team_member');
      } else {
        $status = Response::HTTP_OK;
        $message = __('message.status_updated_successfully');
      }

      return response()->json([
        'status' => $status,
        'message' => $message,
      ], $status);
    } catch (\Exception $e) {
      //app('sentry')->captureException($e);
      return $this->apiException($e);
    }
  }

  //get Team Member Permission
  public function getTeamMemberPermission(Request $request)
  {
    try {
      $user = auth('api')->user();
      $data = [];
      if ($user) {
        $data = $this->teamMember->getTeamMemberPermission($request);

        if (empty($data)) {
          $status = Response::HTTP_NOT_FOUND;
          $message = trans('message.problem_occured_while_creating_team_member');
        } else {
          $status = Response::HTTP_OK;
          $message = 'success';
        }
      } else {
        $status = Response::HTTP_NOT_FOUND;
        $message = trans('message.user_not_found');
      }
      return response()->json([
        'status' => $status,
        'message' => $message,
        'data' => $data,
      ], $status);
    } catch (\Exception $e) {
      //app('sentry')->captureException($e);
      return $this->apiException($e);
    }
  }

  //get TeamMember In Asc Desc Order

  public function getTeamMemberInAscDescOrder(Request $request)
  {
    try {
      $data = [];
      if ($request->Export) {
        broadcast(new ExportFiles(TEAM_MEMBER, (object)$request->all(), auth('api')->user()));
        $status = Response::HTTP_OK;
        $message = __('message.data_exported', ['name' => TEAM_MEMBER]);
        $data = [];
      } else {
        $data = $this->teamMember->getTeamMemberInAscDescOrder($request);
        if (empty($data)) {
          $status = Response::HTTP_NOT_FOUND;
          $message = __('message.not_found', ['name' => 'User']);
        } else {
          $status = Response::HTTP_OK;
          $message = __('message.fetched_successfully', ['name' => 'Users']);
        }
      }
      return response()->json([
        'status' => $status,
        'message' => $message,
        'data' => $data,
      ], $status);
    } catch (\Exception $e) {
      //app('sentry')->captureException($e);
      return $this->apiException($e);
    }
  }

  public function assignedUsers(Request $request)
  {
    try {
      if ($request->Export) {
        broadcast(new ExportFiles(ASSIGNED_USERS_EXPORT, (object)$request->all(), auth('api')->user()));
        $status = Response::HTTP_OK;
        $message = __('message.data_exported', ['name' => $this->assignedUsers]);
        return response()->json([
          'status' => $status,
          'message' => $message,
          'data' => [],
        ], $status);
      }
      $this->response = $this->teamMember->assignedUsers($request);
      $this->message = empty($this->response) ?
        __('message.not_found', ['name' => $this->assignedUsers]) :
        __('message.fetched_successfully', ['name' => $this->assignedUsers]);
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

  public function updateAssignedUsers(UpdateAssignedUser $request)
  {

    try {
      $this->response = $this->teamMember->updateAssignedUsers($request);
      if (is_array($this->response) && array_key_exists('exists', $this->response)) {
        $this->message = $this->response['message'];
        $this->status = $this->response['status'];
            $this->response = [
                'validation error' => $this->response['validation error'] ?? null,
                'validation warning' => $this->response['validation warning'] ?? null
            ];
      } else {
        $this->message = empty($this->response) ? __('message.not_found', ['name' => $this->assignedUsers]) : $this->message = $request->ItemAssignedId ? __('message.updated_successfully', ['name' => $this->assignedUsers]) : __('message.created_successfully', ['name' => $this->assignedUsers]);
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

  public function deleteAssignedUsers(Request $request)
  {
    try {
      $this->response = $this->teamMember->deleteAssignedUsers($request);
      if (empty($this->response)) {
        $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
        $this->message = __('message.can_not_removed', ['name' => $this->assignedUsers]);
      } else {
        $this->status = Response::HTTP_OK;
        $this->message = __('message.delete_successfully', ['name' => $this->assignedUsers]);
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
   * validate bulk team members
   */
  public function validateBulk(Request $request)
  {
    try {
      $this->response = $this->teamMember->validateBulk($request);
      $this->message = __('message.validated_successfully');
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
   * create bulk team members
   */
  public function createBulk(Request $request)
  {
    try {
      $this->response = $this->teamMember->createBulk($request);
      $this->message = __('message.validated_successfully');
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
   * Resend Team member invitation
   */
  public function resendTeamMemberInvite(Request $request)
  {
    try {
      $this->response = $this->teamMember->resendTeamMemberInvite($request);
      return (!$this->response) ?
        $this->sendError(
          __('message.something_went_wrong_please_try_again'),
          Response::HTTP_INTERNAL_SERVER_ERROR,
          $this->executionTime($this->startExecutionTime, $this->calculateTime())
        ) :
        $this->sendResponse(
          __('message.link_send', ['name' => 'resent']),
          Response::HTTP_OK,
          $this->response,
          $this->executionTime($this->startExecutionTime, $this->calculateTime())
        );
    } catch (\Exception $e) {
      return $this->apiException($e);
    }
  }

  /**
   * validate assigned users bulk import data
   */
  public function validateBulkAssignedUsers(Request $request)
  {
    try {
      $this->response =  $this->teamMember->validateBulkAssignedUsers($request);
      if (!empty($this->response)) {
        $this->message = __('message.validated_successfully');
      } else {
        $this->message = __('message.invalid_data');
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
   * insert assigned users bulk import data
   */
  public function insertBulkAssignedUsers(Request $request)
  {
    try {
      $this->response =  $this->teamMember->insertBulkAssignedUsers($request);
      $this->message = __('message.created_successfully', ['name' => $this->assignedUsers]);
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
   * Retrieve the listing of asset history for a particular team member or assigned user.
   */
  public function getAssetHistory(Request $request)
  {
    try {
      if ($request->Export) {
        broadcast(new ExportFiles(ASSET_HISTORY_EXPORT, (object)$request->all(), auth('api')->user()));
        $status = Response::HTTP_OK;
        $message = __('message.data_exported', ['name' => $this->assignedUsers]);
        return response()->json([
          'status' => $status,
          'message' => $message,
          'data' => [],
        ], $status);
      }else{
        $this->response =  $this->teamMember->getAssetHistory($request);
      }
      return (!$this->response) ?
        $this->sendError(
          __('message.something_went_wrong_please_try_again'),
          Response::HTTP_INTERNAL_SERVER_ERROR,
          $this->executionTime($this->startExecutionTime, $this->calculateTime())
        ) :
        $this->sendResponse(
          __('message.shared_asset_fetched_successfully', ['name' => 'Asset history']),
          Response::HTTP_OK,
          $this->response,
          $this->executionTime($this->startExecutionTime, $this->calculateTime())
        );
    } catch (\Exception $e) {
      return $this->apiException($e);
    }
  }
}
