<?php

namespace App\Http\Controllers\api\v7;

use App\Events\v7\ExportFilesV7 as ExportFiles;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\v7\{
  TeamMember as TeamMemberService,
  Technology,
};
use Symfony\Component\HttpFoundation\Response;
use App\Http\Requests\{
  TeamMember as TeamMemberRequest,
  FilterRequest,
  UpdateAssignedUser,
};
use App\Models\User\User;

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
   /**
     * @var \App\Services\v7\TeamMember
     */
    protected $teamMember;
     /**
     * @var \App\Services\v7\Technology
     */
    protected $technology;

  public function __construct() {
    $this->teamMember = new TeamMemberService();
    $this->startExecutionTime = microtime(true);
    $this->technology = new Technology();
  }

  //save Partner
  public function storeOrUpdate(TeamMemberRequest $request) {
    try {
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
            $status = Response::HTTP_BAD_REQUEST;
            $msg = trans('message.no_team_member_found_with_id');
          }
        } else {
          $response = $this->teamMember->store($request);
          $msg = trans('message.team_member_created_successfully');
        }
        if (empty($response)) {
          $status = Response::HTTP_UNPROCESSABLE_ENTITY;
          $message = trans('message.problem_occured_while_creating_team_member');
        } else {
          $status = Response::HTTP_OK;
          $message = $msg;
        }
      return response()->json([
        'status' => $status,
        'message' => $message,
      ], $status);
    } catch (\Exception $e) {
      return $this->apiException($e, $request);
    }
  }

  //get TeamMember
  public function getTeamMember(Request $request) {
    try {
      $data = [];
        $data = $this->teamMember->getTeamMember($request);

        if (empty($data)) {
          $status = Response::HTTP_UNPROCESSABLE_ENTITY;
          $message = trans('message.problem_occured_while_creating_team_member');
        } else {
          $status = Response::HTTP_OK;
          $message = 'success';
        }
      return response()->json([
        'status' => $status,
        'message' => $message,
        'data' => $data,
      ], $status);
    } catch (\Exception $e) {
      return $this->apiException($e, $request);
    }
  }

  //find team member
  public function find(Request $request) {
    $this->validate($request, ['Id' => 'required'], ['Id.required' => trans('message.id_is_requried')]);
    try {
      $teamMember = [];
        if ($request->filled('Id')) {
          $userExist = User::where('UserId', $request->Id)
                      ->where('UserStatus', '!=', 'Deleted')
                      ->exists();
          if (!$userExist) {
            return $this->sendError(
              __('message.not_exists',['name' => 'User']),
              Response::HTTP_BAD_REQUEST,
              $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
          }
          $teamMember = $this->teamMember->findTeamMember($request->get('Id'));
          if (empty($teamMember)) {
            $status = Response::HTTP_BAD_REQUEST;
            $message = trans('message.no_team_member_found_with_id');
          } else {
            $status = Response::HTTP_OK;
            $message = trans('message.team_member_fetched_successfully');
          }
        }
      return response()->json([
        'status' => $status,
        'message' => $message,
        'data' => $teamMember ?? [],
      ], $status);
    } catch (\Exception $e) {
      return $this->apiException($e, $request);
    }
  }

  //delete Location
  public function delete(Request $request) {
    $this->validate($request, ['Id' => 'required'], ['Id.required' => trans('message.id_is_requried')]);
    try {
      $userExist = User::where('UserId', $request->Id)->exists();
      if (!$userExist) {
        return $this->sendError(
          __('message.not_exists',['name' => 'User']),
          Response::HTTP_BAD_REQUEST,
          $this->executionTime($this->startExecutionTime, $this->calculateTime())
        );
      }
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
      return $this->apiException($e, $request);
    }
  }


  //getTeam Member Location
  public function getTeamMemberLocation(FilterRequest $request) {
    try {
      $data = [];
        $data = $this->teamMember->getTeamMemberLocation($request);
        if (empty($data)) {
          $status = Response::HTTP_UNPROCESSABLE_ENTITY;
          $message = trans('message.problem_occured_while_creating_team_member');
        } else {
          $status = Response::HTTP_OK;
          $message = 'success';
        }
      return response()->json([
        'status' => $status,
        'message' => $message,
        'data' => $data,
      ], $status);
    } catch (\Exception $e) {
      return $this->apiException($e, $request);
    }
  }

  //get Team Member According to Status
  public function getTeamMemberAccStatus(Request $request) {
    try {
      $data = [];
        $data = $this->teamMember->getTeamMemberAccStatus($request);

        if (empty($data)) {
          $status = Response::HTTP_UNPROCESSABLE_ENTITY;
          $message = trans('message.problem_occured_while_creating_team_member');
        } else {
          $status = Response::HTTP_OK;
          $message = 'success';
        }
      return response()->json([
        'status' => $status,
        'message' => $message,
        'data' => $data,
      ], $status);
    } catch (\Exception $e) {
      return $this->apiException($e, $request);
    }
  }
  //activiate Deactiviate Team Member
  public function activiateDeactiviateTeamMember(Request $request) {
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
      $userExist = User::where('UserId', $request->Id)->exists();
      if (!$userExist) {
        return $this->sendError(
          __('message.not_exists',['name' => 'User']),
          Response::HTTP_BAD_REQUEST,
          $this->executionTime($this->startExecutionTime, $this->calculateTime())
        );
      }
      $data = [];
      $data = $this->teamMember->activiateDeactiviateTeamMember($request);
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
      return $this->apiException($e, $request);
    }
  }

  //get Team Member Permission
  public function getTeamMemberPermission(Request $request) {
    try {
      $data = [];
        $data = $this->teamMember->getTeamMemberPermission($request);
        if (empty($data)) {
          $status = Response::HTTP_UNPROCESSABLE_ENTITY;
          $message = trans('message.problem_occured_while_creating_team_member');
        } else {
          $status = Response::HTTP_OK;
          $message = 'success';
        }
      return response()->json([
        'status' => $status,
        'message' => $message,
        'data' => $data,
      ], $status);
    } catch (\Exception $e) {
      return $this->apiException($e, $request);
    }
  }

  //get TeamMember In Asc Desc Order

  public function getTeamMemberInAscDescOrder(Request $request) {
    try {
      $data = [];
      $status = Response::HTTP_OK;
      if ($request->Export) {
        broadcast(new ExportFiles(TEAM_MEMBER, (object)$request->all(), auth('api')->user()));
        $message = __('message.data_exported', ['name' => TEAM_MEMBER]);
        $data = [];
      } else {
        $data = $this->teamMember->getTeamMemberInAscDescOrder($request);
        if (empty($data)) {
          $status = Response::HTTP_BAD_REQUEST;
          $message = __('message.not_found', ['name' => 'User']);
        } else {
          $message = __('message.fetched_successfully', ['name' => 'Users']);
        }
      }
      return response()->json([
        'status' => $status,
        'message' => $message,
        'data' => $data,
      ], $status);
    } catch (\Exception $e) {
      return $this->apiException($e, $request);
    }
  }

  public function assignedUsers(Request $request) {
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
      return $this->apiException($e, $request);
    }
  }

  public function updateAssignedUsers(UpdateAssignedUser $request) {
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
          if (empty($this->response)) {
            $this->message = __('message.not_found', ['name' => $this->assignedUsers]);
          } else {
            if ($request->ItemAssignedId) {
              $this->message = __('message.updated_successfully', ['name' => $this->assignedUsers]);
            } else {
              $this->message = __('message.created_successfully', ['name' => $this->assignedUsers]);
            }
          }
      }
      return $this->sendResponse(
        $this->message,
        $this->status,
        $this->response,
        $this->executionTime($this->startExecutionTime, $this->calculateTime())
      );
    } catch (\Exception $e) {
      return $this->apiException($e, $request);
    }
  }

  public function deleteAssignedUsers(Request $request) {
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
      return $this->apiException($e, $request);
    }
  }

  /**
   * validate bulk team members
   */
  public function validateBulk(Request $request) {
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
      return $this->apiException($e, $request);
    }
  }

  /**
   * create bulk team members
   */
  public function createBulk(Request $request) {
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
      return $this->apiException($e, $request);
    }
  }

  /**
   * Resend Team member invitation
   */
  public function resendTeamMemberInvite(Request $request)
  {
      try {
          if (!User::where('Email', $request->Email)->exists()) {
              return $this->sendError(
                  __('message.email_does_not_exist'),
                  Response::HTTP_BAD_REQUEST,
                  $this->executionTime($this->startExecutionTime, $this->calculateTime())
              );
          }
          $this->response = $this->teamMember->resendTeamMemberInvite($request);
          return $this->sendResponse(
              __('message.link_send', ['name' => 'resent']),
              Response::HTTP_OK,
              $this->response ?? [],
              $this->executionTime($this->startExecutionTime, $this->calculateTime())
          );
      } catch (\Exception $e) {
          return $this->apiException($e, $request);
      }
  }

  /**
   * validate assigned users bulk import data
   */
  public function validateBulkAssignedUsers(Request $request) {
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
      return $this->apiException($e, $request);
    }
  }

  /**
   * insert assigned users bulk import data
   */
  public function insertBulkAssignedUsers(Request $request) {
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
      return $this->apiException($e, $request);
    }
  }

  /**
   * Retrieve the listing of asset history for a particular team member or assigned user.
   */
  public function getAssetHistory(Request $request) {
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
      return $this->sendResponse(
          __('message.shared_asset_fetched_successfully', ['name' => 'Asset history']),
          Response::HTTP_OK,
          $this->response ?? [],
          $this->executionTime($this->startExecutionTime, $this->calculateTime())
        );
    } catch (\Exception $e) {
      return $this->apiException($e, $request);
    }
  }
  
  public function getlocations(Request $request) {
      try {
          $this->response = $this->teamMember->getlocations($request);
          $this->message = __('message.location_fetched_successfully');
          return $this->sendResponse(
              $this->message,
              $this->status,
              $this->response,
              $this->executionTime(
                  $this->startExecutionTime,
                  $this->calculateTime()
              )
          );
      } catch (\Exception $e) {
          return $this->apiException($e, $request);
      }
  }
}
