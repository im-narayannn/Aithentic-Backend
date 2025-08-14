<?php

namespace App\Http\Controllers\api\v8;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Http\Requests\{
	CreateAccountRequest,
	RegisterRequest,
	UpdateEmail,
	UpdateProfilePassword,
	LinkExpireRequest,
	ProfileRequest,
	ShareAithenticExperience,
	TwoFactorAuth
};
use App\Models\User\User;
use Carbon\Carbon;
use App\Models\User\UserClientLink;
use App\Models\User\UserRole;
use App\Models\User\UserRoleLink;
use App\Rules\CheckClientDomainExists;
use App\Rules\CheckDomainExists;
use App\Rules\CheckDomainUsed;
use App\Rules\ValidateEmail;
use App\Services\v8\{
	Register as RegisterService,
	Profile as ProfileService,
};
use Illuminate\Support\Facades\Validator;

use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Storage;

/**
 * NEED TO FIX THE SONAR ISSUES LATER
 */
class RegisterController extends Controller { //NOSONAR
	/**
	 * @var string
	 */
	protected $startExecutionTime;

	/**
	 * @var array
	 */
	protected $response = [];

	/**
	 * @var string
	 */
	protected $message = '';

	/**
	 * @var string
	 */
	protected $status = Response::HTTP_OK;

	/**
	 * @var object
	 */
	protected $user;

	/**
	 * @var object
	 */
	protected $subscription;

	/**
	 * @var string
	 */
	protected $subscriptionId = '';
	/**
	 * @var \App\Services\v8\Register
	 */
	protected $register;
	/**
	 * @var \App\Services\v8\profile
	 *
	 */
	protected $profile;

	public function __construct()
	{
		$this->startExecutionTime = microtime(true);
		$this->register = new RegisterService();
		$this->profile = new ProfileService();
		$this->user = auth('api')->user();
	}

	//RegisterPostRequest
	public function register(RegisterRequest $request) {
		try {
			$this->response = $this->register->store($request);
			$this->message = __('message.please_verify_your_mail.');
			$this->response['DateTime'] = Carbon::now()->toDateTimeString();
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

	//member types
	public function getClientRoles() {
		try {
			$this->response = $this->register->getClientRoles();
			$this->message = __('message.client_roles_fetched_successfully');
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

	//Create Account Request
	public function CreateAccount(CreateAccountRequest $req) {
		try {
			$this->response = $this->register->createAccount($req);
			if ($this->response) {
				$this->message = __('message.account_created');
			} else {
				$this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
				$this->message = __('message.something_went_wrong_please_try_again');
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

	public function ResendEmail(Request $req) { //NOSONAR
		$validator = $this->getValidationFactory()->make($req->all(), ['Email' => 'required|email|max:255|exists:User'], [
			'Email.required' => 'Email is required.',
			'Email.unique' => 'This Email is already registered.',
			'Email.regex' => 'Only Business Email Are Authorised For Registeration!',
		]);

		if ($validator->fails()) {
			return response()->json(
				['status' => Response::HTTP_UNPROCESSABLE_ENTITY, 'message' => $validator->errors()],
				Response::HTTP_UNPROCESSABLE_ENTITY
			);
		}
		try {
			$this->response = $this->register->resendEmail($req);
			if (!$this->response) {
				return $this->sendError(
					__('message.something_went_wrong_please_try_again'),
					Response::HTTP_UNPROCESSABLE_ENTITY,
					$this->executionTime($this->startExecutionTime, $this->calculateTime())
				);
			}
			return $this->sendResponse(
				__('message.please_verify_your_mail.'),
				$this->status,
				$this->response,
				$this->executionTime($this->startExecutionTime, $this->calculateTime())
			);
		} catch (\Exception $e) {
			return $this->apiException($e);
		}
	}
	/**
  	| need to refector later
	 */
	/**
     * @SuppressWarnings("php:S134")
     */
	public function Verify($id, Request $req) //NOSONAR
	{
		try {
			if (!empty($id) && $id !== null) {
				$decrypted_id = base64_decode($id);
				if (empty($decrypted_id)) {
					return $this->sendError(
						__('message.something_went_wrong_please_try_again'),
						Response::HTTP_UNPROCESSABLE_ENTITY,
						$this->executionTime($this->startExecutionTime, $this->calculateTime())
					);
				} else {
					$r = Clients::getdata($decrypted_id);
					$predate = explode("-", $r['date']);
					$currdate = explode("-", date("Y-m-d"));
					if (($currdate[0] - $predate[0]) == 0 && ($currdate[1] - $predate[1]) == 0) {
						if (($currdate[2] - $predate[2]) <= 3) {
							$result['token'] = $decrypted_id;
							return $this->sendResponse(__('message.user_can_create_account'), Response::HTTP_OK, $result);
						} else {
							return $this->sendError(__('message.link_expired'), Response::HTTP_NOT_FOUND);
						}
					} else {
						return $this->sendError(__('message.link_expired'), Response::HTTP_NOT_FOUND);
					}
				}
			} else {
				return $this->sendError(__('message.null_email'), Response::HTTP_BAD_REQUEST);
			}
		} catch (\Exception $e) {
			return $this->apiException($e);
		}
	}

	//Update Email Request
	public function UpdateEmail(UpdateEmail $req) {
		try {
			$this->response = $this->register->updateEmail($req);
			if (!$this->response) {
				return $this->sendError(
					__('message.something_went_wrong_please_try_again'),
					Response::HTTP_UNPROCESSABLE_ENTITY,
					$this->executionTime($this->startExecutionTime, $this->calculateTime())
				);
			}
			return $this->sendResponse(
				__('message.email_updated'),
				$this->status,
				$this->response,
				$this->executionTime($this->startExecutionTime, $this->calculateTime())
			);
		} catch (\Exception $e) {
			return $this->apiException($e);
		}
	}

	//send otp
	public function sendOtp(Request $request) {
		$request->validate([
			'Email' => 'required|email|max:255|exists:User',
			'MobileNo' => 'required'
		], [
			'Email.required' => 'Email is required.',
			'Email.exists' => 'This Email is not registered.',
			'MobileNo.required' => 'Phone number is requried'
		]);
		try {
			$this->response = $this->register->sendOtp($request);
			if (empty($this->response)) {
				return $this->sendError(
					__('message.something_went_wrong_please_try_again'),
					Response::HTTP_UNPROCESSABLE_ENTITY,
					$this->executionTime($this->startExecutionTime, $this->calculateTime())
				);
			}

			return $this->sendResponse(
				__('message.otp_sent_successfully'),
				$this->status,
				$this->response,
				$this->executionTime($this->startExecutionTime, $this->calculateTime())
			);
		} catch (\Exception $e) {
			return $this->apiException($e);
		}
	}

	//verify otp
	public function verifyOtp(Request $request) { //NOSONAR
		$request->validate([
			'Otp' => 'required|numeric',
			'Email' => 'required|email|max:255|exists:User',
		], [
			'Otp.required' => 'OTP is required.',
			'Otp.numeric' => 'OTP should be required.',
			'Otp.max' => 'max 6 number OTP requried',
			'Otp.min' => 'max 6 number OTP requried',
			'Email.required' => 'Email is required.',
			'Email.exists' => 'This Email is not registered.',
			'MobileNo.required' => 'Phone number is requried'
		]);
		try {
			$otpExist = $this->register->otpExist($request);

			if ($otpExist) {
				$this->response = $this->register->verifyOtp($otpExist);
				if (empty($this->response)) {
					return $this->sendError(
						__('message.otp_expired'),
						Response::HTTP_UNPROCESSABLE_ENTITY,
						$this->executionTime($this->startExecutionTime, $this->calculateTime())
					);
				}
				return $this->sendResponse(
					__('message.otp_is_verified'),
					$this->status,
					$this->response,
					$this->executionTime($this->startExecutionTime, $this->calculateTime())
				);
			} else {
				return $this->sendError(
					__('message.wrong_otp'),
					Response::HTTP_UNPROCESSABLE_ENTITY,
					$this->executionTime($this->startExecutionTime, $this->calculateTime())
				);
			}
		} catch (\Exception $e) {
			return $this->apiException($e);
		}
	}


	public function SaveProfile(ProfileRequest $req) {
		$req->validate([
			'ProfilePic' => 'bail|nullable|image|mimes:jpeg,png,jpg,gif,svg',
		]);
		try {
			$this->response = $this->profile->getAction($req, 'store');
			if ($this->response) {
				return $this->sendResponse(
					__('message.profile_saved_successfully'),
					Response::HTTP_OK,
					$this->response,
					$this->executionTime($this->startExecutionTime, $this->calculateTime())
				);
			} else {
				return $this->sendError(
					__('message.something_went_wrong_please_try_again'),
					Response::HTTP_UNPROCESSABLE_ENTITY,
					$this->executionTime($this->startExecutionTime, $this->calculateTime())
				);
			}
		} catch (\Exception $e) {
			return $this->apiException($e);
		}
	}

	public function updateCompanyImage(Request $req) {
		$req->validate([
			'ProfilePic' => 'bail|nullable|image|mimes:jpeg,png,jpg,gif,svg',
		]);
		try {
				$this->response = $this->profile->getAction($req, 'updateImage');
			if ($this->response) {
				$userRole = UserRoleLink::where('UserId', $this->user->UserId)->first();
				if ($this->user->UserType == User::TEAM_MEMBER && $userRole->RoleId == UserRole::ADMIN) {
					$subscriber = UserClientLink::where('ClientId', $this->user->userClientLink->ClientId)->first()->user;
					User::where('UserId', $subscriber->UserId)->update(['ProfilePic' => $this->response]);
				}
				User::where('UserId', $this->user->UserId)->update(['ProfilePic' => $this->response]);
				return $this->sendResponse(
					__('message.image_update_successful'),
					Response::HTTP_OK,
					Storage::temporaryUrl('images/' . $this->response, now()->addWeek()),
					$this->executionTime($this->startExecutionTime, $this->calculateTime())
				);
			} else {
				return $this->sendError(
					__('message.something_went_wrong_please_try_again'),
					Response::HTTP_UNPROCESSABLE_ENTITY,
					$this->executionTime($this->startExecutionTime, $this->calculateTime())
				);
			}
		} catch (\Exception $e) {
			return $this->apiException($e);
		}
	}

	public function UpdateProfileFlag(Request $req) {
		try {
			$this->response = $this->register->updateProfileValue();
			if ($this->response) {
				updateUserRedis($this->user->UserId);
				return $this->sendResponse(
					__('message.profile_update_successfull'),
					Response::HTTP_OK,
					$this->response,
					$this->executionTime($this->startExecutionTime, $this->calculateTime())
				);
			} else {
				return $this->sendError(
					__('message.something_went_wrong_please_try_again'),
					Response::HTTP_UNPROCESSABLE_ENTITY,
					$this->executionTime($this->startExecutionTime, $this->calculateTime())
				);
			}
		} catch (\Exception $e) {
			return $this->apiException($e);
		}
	}

	/**
	 * Update personal profile password
	 * @param Request
	 * @return JSON
	 */
	public function updatePassword(UpdateProfilePassword $req) {
		try {
			$this->response = $this->profile->getAction($req, 'updatePassword');
			if ($this->response) {
				return $this->sendResponse(
					__('message.password_changed'),
					Response::HTTP_OK,
					$this->response,
					$this->executionTime($this->startExecutionTime, $this->calculateTime())
				);
			}
			return $this->sendError(
				__('message.something_went_wrong_please_try_again'),
				Response::HTTP_UNPROCESSABLE_ENTITY,
				$this->executionTime($this->startExecutionTime, $this->calculateTime())
			);
		} catch (\Exception $e) {
			return $this->apiException($e);
		}
	}

	/**
	 * get all currencies
	 */
	public function getCurrencies(Request $req) {
		try {
			$this->response = $this->profile->getAction($req, 'getCurrencies');
			return $this->sendResponse(
				__('message.currencies_fetched_successful'),
				$this->status,
				$this->response,
				$this->executionTime($this->startExecutionTime, $this->calculateTime())
			);
		} catch (\Exception $e) {
			return $this->apiException($e);
		}
	}

	/**
	 * get all dateformats
	 */
	public function getDateFormats(Request $req) {
		try {
			$this->response = $this->profile->getAction($req, 'getDateFormats');
			return $this->sendResponse(
				__('message.fetched_successfully', ['name' => 'Date formats']),
				$this->status,
				$this->response,
				$this->executionTime($this->startExecutionTime, $this->calculateTime())
			);
		} catch (\Exception $e) {
			return $this->apiException($e);
		}
	}

	/**
	 * get all languages
	 */
	public function getLanguages(Request $req) {
		try {
			$this->response = $this->profile->getAction($req, 'getLanguages');
			return $this->sendResponse(
				__('message.fetched_successfully', ['name' => 'Languages']),
				$this->status,
				$this->response,
				$this->executionTime($this->startExecutionTime, $this->calculateTime())
			);
		} catch (\Exception $e) {
			return $this->apiException($e);
		}
	}

	/**
	 * get all timezones
	 */
	public function getTimeZones(Request $req) {
		try {
			$this->response = $this->profile->getAction($req, 'getTimeZones');
			return $this->sendResponse(
				__('message.fetched_successfully', ['name' => 'Time zones']),
				$this->status,
				$this->response,
				$this->executionTime($this->startExecutionTime, $this->calculateTime())
			);
		} catch (\Exception $e) {
			return $this->apiException($e);
		}
	}

	//check if link expired
	public function linkExpired(LinkExpireRequest $req) {
		try {
			$this->response = $this->register->linkExpired($req);
			return $this->sendResponse(
				$this->response['message'],
				$this->response['status'],
				$this->response,
				$this->executionTime($this->startExecutionTime, $this->calculateTime())
			);
		} catch (\Exception $e) {
			return $this->apiException($e);
		}
	}

	//2 factor auth update
	public function updateTwoFactor(TwoFactorAuth $req) {
		try {
			$this->response = $this->register->updateTwoFactor($req);
			if (!$this->response) {
				return $this->sendError(
					__('message.something_went_wrong_please_try_later'),
					$this->status,
					$this->executionTime($this->startExecutionTime, $this->calculateTime())
				);
			}
			return $this->sendResponse(
				__('message.updated_successfully', ['name' => 'Two factor']),
				$this->status,
				$this->response,
				$this->executionTime($this->startExecutionTime, $this->calculateTime())
			);
		} catch (\Exception $e) {
			return $this->apiException($e);
		}
	}

	//check if link expired
	public function resendLink(LinkExpireRequest $req) {
		$req->validate([
			'Token' => 'required',
			'Email' => 'required',
		], [
			'Email.required' => 'Email is required.',
			'Token.required' => 'Token is required.',
		]);
		try {
			$this->response = $this->register->resendLink($req);
			if (empty($this->response)) {
				return $this->sendError(
					__('message.user_already_registred'),
					$this->status,
					$this->executionTime($this->startExecutionTime, $this->calculateTime())
				);
			}
			return $this->sendResponse(
				__('message.link_sent'),
				$this->status,
				$this->response,
				$this->executionTime($this->startExecutionTime, $this->calculateTime())
			);
		} catch (\Exception $e) {
			return $this->apiException($e);
		}
	}

	//create, update or delete domain from company profile
	//insert entry in companyDomain table
	public function createUpdateDomains(Request $req) { //NOSONAR
		try {
			if ($req->Type != 'Delete') {
				$validator = $this->getValidationFactory()->make($req->all(), ['BusinessUrl' => [new ValidateEmail(true), new CheckDomainExists($req->CompanyName)]]);

				if ($validator->fails()) {
					return response()->json(
						['status' => Response::HTTP_UNPROCESSABLE_ENTITY, 'errors' => $validator->errors()],
						Response::HTTP_UNPROCESSABLE_ENTITY
					);
				}
			}

			if ($req->Type == 'Save') {
				$this->response = $this->profile->getAction($req, 'createDomains');
				$this->message = __('message.created_successfully', ['name' => 'Domain']);
			} else {
				$this->response = $this->profile->getAction($req, 'deleteOrUpdateDomain');
				$this->message = $req->Type == 'Update' ? __('message.updated_successfully', ['name' => 'Domain']) : __('message.deleted_successfully', ['name' => 'Domain']);
			}
			if (!$this->response) {
				return $this->sendError(
					__('message.something_went_wrong_please_try_later'),
					$this->status,
					$this->executionTime($this->startExecutionTime, $this->calculateTime())
				);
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
	 * check if domain can be deleted or not
	 *
	 * @return \Illuminate\Http\JsonResponse
	 */
	public function checkDomainUsed(Request $request): \Illuminate\Http\JsonResponse {
		try {
			$validator = Validator::make($request->all(), ['CompanyDomainName' => [new CheckDomainUsed($request->CompanyDomainId)]]);
			if ($validator->fails()) {
				$errors = $validator->errors();
				return response()->json(['errors' => $errors], Response::HTTP_UNPROCESSABLE_ENTITY);
			}

			return $this->sendResponse(
				__('message.validated'),
				Response::HTTP_OK,
				true,
				$this->executionTime($this->startExecutionTime, $this->calculateTime())
			);
		} catch (\Exception $e) {
			return $this->apiException($e);
		}
	}

	//get domains list to display in company profile
	public function getDomains(Request $req) {
		try {
			$this->response = $this->profile->getAction(
				$req,
				'getDomains'
			);
			$message = $this->message != $this->response
				? __('message.no_data_found')
				: __('message.fetched_successfully', ['name' => 'Domain']);

			return $this->sendResponse(
				$message,
				$this->status,
				$this->response,
				$this->executionTime($this->startExecutionTime, $this->calculateTime())
			);
		} catch (\Exception $e) {
			return $this->apiException($e);
		}
	}

	//update the company domains form company profile
	    /**
     * @SuppressWarnings("php:S134")
     */
	public function updateCleintDomains(Request $req) { //NOSONAR
		try {
			$domains = $req->domains;
			if (isset($domains) && count($domains) > 0) {
				foreach ($domains as $value) {
					if (!empty($value) && array_key_exists('new', $value) && array_key_exists('old', $value)) {
						$validator = Validator::make($value, ["new" => [new CheckClientDomainExists($value['new'])]]);
						if ($validator->fails()) {
							$errors = $validator->errors();
							return response()->json(['errors' => $errors], Response::HTTP_UNPROCESSABLE_ENTITY);
						}
					} else {
						return response()->json(['errors' => __('message.invalid_data')], Response::HTTP_UNPROCESSABLE_ENTITY);
					}
				}
			} else {
				return response()->json(['errors' =>  __('message.invalid_data')], Response::HTTP_UNPROCESSABLE_ENTITY);
			}
			$this->response = $this->profile->getAction($req, 'updateCleintDomains');
			$this->message = !$this->response ? __('message.no_data_found') : __('message.updated_successfully', ['name' => 'Domain']);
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

	// send email to subscriber/admin when user register with same company and role
	public function clientExistsMail(Request $req) {
		try {
			$this->response = $this->register->clientExistsMail($req);
			$this->message = !$this->response ? __('message.no_data_found') : __('message.details_sent_to_admin');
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
	 * get TimeZone to be applied
	 *
	 * @return object
	 */
	public function getTzApplied(Request $req): object {
		try {
			$this->response = $this->profile->getAction($req, 'tzApplied');
			$this->message != $this->response ? __('message.no_data_found') : __('message.fetched_successfully', ['name' => 'TimeZone']);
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
	 * share aithentic experience invitation email
	 *
	 * @return object
	 */
	public function shareAithenticExperience(ShareAithenticExperience $req) {
		try {
			$this->response = $this->register->shareAithenticExperience($req);
			$this->message = !$this->response ? __('message.no_data_found') : __('message.sent_successfully', ['name' => 'Invite']);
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
}
