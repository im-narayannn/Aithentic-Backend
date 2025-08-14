<?php

namespace App\Jobs\v8;

use App\Events\v8\ExportFiles;
use App\Mail\AccountCreated;
use App\Mail\SystemNotification;
use App\Models\Alerts\Alert;
use App\Models\Clients\Client;
use App\Models\Clients\ClientAlertConfig;
use App\Models\Company\CompanyClientLink;
use App\Models\OCS\TagClientLink;
use App\Models\Request\CancellationRequest;
use App\Models\Request\SuspendRequest;
use App\Models\Template;
use App\Models\User\User;
use App\Models\User\UserClientLink;
use App\Models\User\UserRole;
use Carbon\Carbon;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class SystemAlert implements ShouldQueue { //NOSONAR
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $userId;
    protected $clientId;
    protected $type;
    protected $startDate;
    protected $endDate;
    protected $userRole;
    protected $connectorName;
    protected $isWebSockets = false;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($clientId, $userId, $type, $startDate = null, $endDate = null, $userRole = null, $connectorName = null)
    {
        $this->clientId = $clientId;
        $this->userId = $userId;
        $this->type = $type;
        $this->startDate = getFromDateAttribute($startDate);
        $this->endDate = getFromDateAttribute($endDate);
        $this->userRole = $userRole;
        $this->connectorName = $connectorName;
    }

    /**
     * create password, location, team-member, partner alert and send alert to user email as well as alertnate email
     *
     * @return void
     */
    /**
     * @SuppressWarnings("php:S134")
     */
    public function handle() //NOSONAR
    {
        $user = User::find($this->userId);
        $clientId = $this->clientId;
        $emails = array($user->Email ?? '');
        //get logo from s3 bucket
        $logo = Storage::disk('s3')->url('Aithentic-Logo/logo.png');
        //get logo from s3 bucket
        $alertSettings = ClientAlertConfig::where('ClientId', $clientId)->first();
        if ($alertSettings && $alertSettings->EmailAlert && $alertSettings->EmailBusiness) {
            array_push($emails, $alertSettings->EmailBusiness);
        }
        if ($this->type == 'PasswordUpdated') {
            $template = DB::table('AlertTemplate')->where('AlertSourceTypeId', Alert::PASSWORD_UPDATED)->first()->TemplateDesc;
            $mailTemplate = Template::where('Type', 'changepassword')->first();
            $users = array($this->userId);
            $alertType = Alert::PASSWORD_UPDATED;
            Mail::send(new SystemNotification($emails, $mailTemplate));
        } elseif ($this->type == 'TeamMembersAdded') {
            $template = DB::table('AlertTemplate')->where('AlertSourceTypeId', Alert::TEAM_MEMBER_ADDED)->first()->TemplateDesc;
            $mailTemplate = Template::where('Type', 'addteammember')->first();
            $users = UserClientLink::where('ClientId', $clientId)->pluck('UserId')->toArray();
            array_push($emails, ...(User::whereIn('UserId', $users)->where('UserId', '<>', $this->userId)->pluck('Email')->toArray()));
            $alertType = Alert::TEAM_MEMBER_ADDED;
            // Mail::send(new SystemNotification($emails, $mailTemplate));
        } elseif ($this->type == 'TeamMembersUpdated') {
            $template = DB::table('AlertTemplate')->where('AlertSourceTypeId', Alert::TEAM_MEMBER_UPDATED)->first()->TemplateDesc;
            $mailTemplate = Template::where('Type', 'updateteammember')->first();
            $users = UserClientLink::where('ClientId', $clientId)->pluck('UserId')->toArray();
            array_push($emails, ...(User::whereIn('UserId', $users)->where('UserId', '<>', $this->userId)->pluck('Email')->toArray()));
            $alertType = Alert::TEAM_MEMBER_UPDATED;
            // Mail::send(new SystemNotification($emails, $mailTemplate));
        } elseif ($this->type == 'LocationAdded') {
            $template = DB::table('AlertTemplate')->where('AlertSourceTypeId', Alert::LOCATION_ADDED)->first()->TemplateDesc;
            $mailTemplate = Template::where('Type', 'addlocation')->first();
            $users = UserClientLink::where('ClientId', $clientId)->pluck('UserId')->toArray();
            array_push($emails, ...(User::whereIn('UserId', $users)->where('UserId', '<>', $this->userId)->pluck('Email')->toArray()));
            $alertType = Alert::LOCATION_ADDED;
            // Mail::send(new SystemNotification($emails, $mailTemplate));
        } elseif ($this->type == 'LocationUpdated') {
            $template = DB::table('AlertTemplate')->where('AlertSourceTypeId', Alert::LOCATION_UPDATED)->first()->TemplateDesc;
            $mailTemplate = Template::where('Type', 'updatelocation')->first();
            $users = UserClientLink::where('ClientId', $clientId)->pluck('UserId')->toArray();
            array_push($emails, ...(User::whereIn('UserId', $users)->where('UserId', '<>', $this->userId)->pluck('Email')->toArray()));
            $alertType = Alert::LOCATION_UPDATED;
            // Mail::send(new SystemNotification($emails, $mailTemplate));
        } elseif ($this->type == 'PartnerAdded') {
            $template = DB::table('AlertTemplate')->where('AlertSourceTypeId', Alert::PARTNER_ADDED)->first()->TemplateDesc;
            $mailTemplate = Template::where('Type', 'addpartner')->first();
            $users = UserClientLink::where('ClientId', $clientId)->pluck('UserId')->toArray();
            array_push($emails, ...(User::whereIn('UserId', $users)->where('UserId', '<>', $this->userId)->pluck('Email')->toArray()));
            $alertType = Alert::PARTNER_ADDED;
            // Mail::send(new SystemNotification($emails, $mailTemplate));
        } elseif ($this->type == 'Setup') {
            $template = DB::table('AlertTemplate')->where('AlertSourceTypeId', Alert::SETUP)->first()->TemplateDesc;
            $users = array($this->userId);
            $alertType = Alert::SETUP;
        } elseif ($this->type == 'Welcome') {
            $template = DB::table('AlertTemplate')->where('AlertSourceTypeId', Alert::WELCOME)->first()->TemplateDesc;
            $users = array($this->userId);
            array_push($emails, User::find($this->userId)->Email);
            $alertType = Alert::WELCOME;
            // Welcome Email
            $mailTemplate = Template::where('Type', 'welcome')->first();
            Mail::send(new SystemNotification($emails, $mailTemplate));
        } elseif ($this->type == 'Restore') {
            $template = DB::table('AlertTemplate')->where('AlertSourceTypeId', Alert::ACCOUNT_REACTIVATED)->first()->TemplateDesc;
            $mailTemplate = Template::where('Type', 'restore')->first();
            $users = array($this->userId);
            array_push($emails, User::find($this->userId)->Email);
            $alertType = Alert::ACCOUNT_REACTIVATED;
            Mail::send(new SystemNotification($emails, $mailTemplate));
        } elseif ($this->type == SuspendRequest::SUSPENDED) {
            $template = DB::table('AlertTemplate')->where('AlertSourceTypeId', Alert::ACCOUNT_SUSPENDED)->first()->TemplateDesc;
            $mailTemplate = Template::where('Type', SuspendRequest::SUSPENDED)->first();
            $companyId = CompanyClientLink::where('ClientId', $clientId)->pluck('CompanyId');
            //All team Members of Subscriber
            $users = UserClientLink::join(USER_TABLE_ALIAS, 'u.UserId', '=', 'UserClientLink.UserId')
                                        ->where('u.UserStatus', ACTIVE)
                                        ->where("CompanyId", $companyId)
                                        ->distinct()
                                        ->pluck('UserId')->toArray();
            array_push($emails, ...(User::whereIn('UserId', $users)->pluck('Email')->toArray()));
            $alertType = Alert::ACCOUNT_REACTIVATED;
            // Mail::send(new SystemNotification($emails, $mailTemplate, $this->startDate, $this->endDate, $logo));
        } elseif ($this->type == SuspendRequest::SUSPEND_REQUESTED) {
            $template = DB::table('AlertTemplate')->where('AlertSourceTypeId', Alert::ACCOUNT_SUSPEND_REQUESTED)->first()->TemplateDesc;
            $mailTemplate = Template::where('Type', SuspendRequest::SUSPEND_REQUESTED)->first();
            $companyId = CompanyClientLink::where('ClientId', $clientId)->pluck('CompanyId');

            //All team Members of Subscriber
            $users = UserClientLink::join(USER_TABLE_ALIAS, 'u.UserId', '=', 'UserClientLink.UserId')
                                    ->where('u.UserStatus', ACTIVE)
                                    ->where("CompanyId", $companyId)->distinct()->pluck('UserId')->toArray();
            //send email to admin also
            $adminEmail = User::leftJoin('UserRoleLink', 'UserRoleLink.UserId', '=', 'User.UserId')
                ->whereIn('UserRoleLink.UserId', $users)
                ->whereIn('UserRoleLink.RoleId', [UserRole::ADMIN || UserRole::MANUADMIN  || UserRole::SUPPLIERADMIN || UserRole::SUPPORTADMIN])
                ->pluck('User.Email')->toArray();
            $subscriberEmail = User::find($this->userId)->Email;
            $emailArray = array_merge($emails, $adminEmail);
            $alertType = Alert::ACCOUNT_SUSPEND_REQUESTED;
            // Mail::send(new SystemNotification($emailArray, $mailTemplate, $this->startDate, $logo));
        } elseif ($this->type == SuspendRequest::WITHDRAWSUSPEND) {
            $template = DB::table('AlertTemplate')->where('AlertSourceTypeId', Alert::ACCOUNT_SUSPEND_WITHDRAWN)->first()->TemplateDesc;
            $mailTemplate = Template::where('Type', SuspendRequest::WITHDRAWSUSPEND)->first();
            $companyId = CompanyClientLink::where('ClientId', $clientId)->pluck('CompanyId');
            //All team Members of Subscriber
            $users = UserClientLink::join(USER_TABLE_ALIAS, 'u.UserId', '=', 'UserClientLink.UserId')
                                        ->where('u.UserStatus', ACTIVE)
                                        ->where("CompanyId", $companyId)
                                        ->distinct()->pluck('UserId')->toArray();
            $adminEmail = User::leftJoin('UserRoleLink', 'UserRoleLink.UserId', '=', 'User.UserId')
                ->whereIn('UserRoleLink.UserId', $users)
                ->whereIn('UserRoleLink.RoleId', [UserRole::ADMIN || UserRole::MANUADMIN || UserRole::SUPPLIERADMIN || UserRole::SUPPORTADMIN])
                ->pluck('User.Email')->toArray();
            $subscriberEmail = User::find($this->userId)->Email;
            $emailArray = array_merge($emails, $adminEmail);
            $alertType = Alert::ACCOUNT_SUSPEND_WITHDRAWN;
            // Mail::send(new SystemNotification($emailArray, $mailTemplate, $this->startDate, $logo));
        } elseif ($this->type == SuspendRequest::SUSPEND_REACTIVATED) {
            $template = DB::table('AlertTemplate')->where('AlertSourceTypeId', Alert::ACCOUNT_CONTRACT_REACTIVATED)->first()->TemplateDesc;
            $mailTemplate = Template::where('Type', SuspendRequest::SUSPEND_REACTIVATED)->first();
            $companyId = CompanyClientLink::where('ClientId', $clientId)->pluck('CompanyId');
            //All team Members of Subscriber
            $users = UserClientLink::join(USER_TABLE_ALIAS, 'u.UserId', '=', 'UserClientLink.UserId')
                                        ->where('u.UserStatus', ACTIVE)
                                        ->where("CompanyId", $companyId)
                                        ->distinct()->pluck('UserId')->toArray();
            array_push($emails, ...(User::whereIn('UserId', $users)->pluck('Email')->toArray()));
            $alertType = Alert::ACCOUNT_CONTRACT_REACTIVATED;
            // Mail::send(new SystemNotification($emails, $mailTemplate, $this->startDate, $logo));
        } elseif ($this->type == SuspendRequest::CANCEL_REQUESTED) {
            $template = DB::table('AlertTemplate')->where('AlertSourceTypeId', Alert::ACCOUNT_CANCELLED)->first()->TemplateDesc;
            $mailTemplate = Template::where('Type', SuspendRequest::CANCEL_REQUESTED)->first();
            $companyId = CompanyClientLink::where('ClientId', $clientId)->pluck('CompanyId');
            $users = UserClientLink::join(USER_TABLE_ALIAS, 'u.UserId', '=', 'UserClientLink.UserId')
                                        ->where('u.UserStatus', ACTIVE)
                                        ->where("CompanyId", $companyId)
                                        ->distinct()->pluck('UserId')->toArray();
            $adminEmail = User::leftJoin('UserRoleLink', 'UserRoleLink.UserId', '=', 'User.UserId')
                ->whereIn('UserRoleLink.UserId', $users)
                ->whereIn('UserRoleLink.RoleId', [UserRole::ADMIN || UserRole::MANUADMIN || UserRole::SUPPLIERADMIN || UserRole::SUPPORTADMIN])
                ->pluck('User.Email')->toArray();
            $subscriberEmail = User::find($this->userId)->Email;
            $emailArray = array_merge($emails, $adminEmail);
            $alertType = Alert::ACCOUNT_CANCELLED;
            // Mail::send(new SystemNotification($emailArray, $mailTemplate, $this->startDate, $logo));
        } elseif ($this->type == CancellationRequest::ACCOUNT_CANCEL_REQUESTED) {
            $users = UserClientLink::join(USER_TABLE_ALIAS, 'u.UserId', '=', 'UserClientLink.UserId')
                                        ->where('u.UserStatus', ACTIVE)
                                        ->where('ClientId', $clientId)->pluck('UserId')->toArray();
            $alertType = CancellationRequest::ALERT_TEMPLATE_ID;
            $template  = DB::table('AlertTemplate')->where('AlertSourceTypeId', $alertType)->first()->TemplateDesc;
        } elseif (
            $this->type == TagClientLink::ALERT_SOURCE_TYPE_FOR_DOWNLOADED ||
            $this->type == TagClientLink::ALERT_SOURCE_TYPE_FOR_INSTALLED
        ) {
            $alertType = $this->type;
            // Using same $userRole for OS Name also in OCS alerts
            $osName = $this->userRole;
            $users = UserClientLink::join(USER_TABLE_ALIAS, 'u.UserId', '=', 'UserClientLink.UserId')
                                    ->where('u.UserStatus', ACTIVE)
                                    ->where('ClientId', $this->clientId)
                                    ->pluck('u.UserId')
                                    ->toArray();
            $template  = DB::table('AlertTemplate')
                ->where('AlertSourceTypeId', $alertType)
                ->first()
                ->TemplateDesc;
            $template = str_replace('<OSName>', $osName, $template);
            $this->isWebSockets = true; // Emit Pusher event
        } elseif ($this->type == Alert::CONNECTOR) {
            // please dont confuse userrole variable,
            // we are passing productid &
            // type in userrole variable to mitigate the requirement
            $users = UserClientLink::join(USER_TABLE_ALIAS, 'u.UserId', '=', 'UserClientLink.UserId')
                        ->where('u.UserStatus', ACTIVE)
                        ->where('ClientId', $this->clientId)
                        ->pluck('u.UserId')->toArray();
            $productAndType = explode('||', $this->userRole);
            $productId = $productAndType[1];
            $alertType = Alert::CONNECTOR;
            $type = $productAndType[0];
            $template  = DB::table('AlertTemplate')
                ->where('AlertSourceTypeId', $this->type)
                ->first()
                ->TemplateDesc;
            if ($type == 'Create') {
                $template = str_replace(['<ProductId>', '<Type>'], [$productId, 'created'], $template);
                // update createdAt here as we cannot update createdAt while creating
                // subscription connector ProductTenantId
                // as this API belong to Techwave team and they are not available as of now
                // So we are updating it while creating alert
                DB::connection('mysql_sip')->table('SipIntegrationClient')
                ->where([
                    'BrandProductId' => $productAndType[2],
                    'ClientId' => $user->userClientLink->ClientId
                ])->update(['CreatedAt' => now('UTC')]);
            } elseif ($type == 'Deleted') {
                $template = str_replace(['<ProductId>', '<Type>'], [$productId, 'deleted'], $template);
            } else {
                $template = str_replace(['<ProductId>', '<Type>'], [$productId, 'activated'], $template);
            }
            $this->isWebSockets = true; // Emit Pusher event
        } elseif ($this->type == Alert::SUBSCRIPTION_CONNECTOR_FAILED || $this->type == Alert::SUBSCRIPTION_CONNECTOR_ENCRYPTION) {
            $templateId = ($this->type == Alert::SUBSCRIPTION_CONNECTOR_FAILED)
                            ? Alert::SUBCRIPTION_CONNECTOR
                            : Alert::CONNECTOR_ENCRYPTION;
            $replacements = ['<ConnectorName>' => $this->connectorName];
            if ($this->type == Alert::SUBSCRIPTION_CONNECTOR_ENCRYPTION) {
                $replacements['<prefix>'] = 'MS';
            }
            // Get the User IDs of Admin and Subscriber of respective Client
            $users = UserClientLink::join('UserRoleLink', 'UserClientLink.UserId', '=', 'UserRoleLink.UserId')
                ->join('User as u', 'UserClientLink.UserId', '=', 'u.UserId')
                ->where('UserClientLink.clientId', $this->clientId)
                ->whereIn('UserRoleLink.RoleId', [UserRole::ADMIN, UserRole::ENDUSERSUBSCRIBER])
                ->where('u.UserStatus', 'Active')
                ->pluck('UserClientLink.UserId')
                ->toArray();
            // Get the alert template from the database
            $templateFormat = DB::table('AlertTemplate')
                ->where('AlertTemplateId', $templateId)
                ->first();
            $alertType = Alert::CONNECTOR;
            $template = str_replace(array_keys($replacements), array_values($replacements), $templateFormat->TemplateDesc);
            $this->isWebSockets = true; // Emit Pusher event
        } else {
            return null;
        }

        foreach ($users as $user) {
            $isAlertPermission = checkAlertsPermission($user, SYSTEM_ALERTS);
            if ($isAlertPermission) {
                $alert = Alert::create(
                    [
                        'ClientId' => $clientId,
                        'UserId' => $user,
                        'AlertSourceTypeId' => $alertType,
                        'AlertType' => 'System',
                        'EntityId' => 0,
                        'Content' => $template,
                        'CreatedAt' => Carbon::now('UTC'),
                        'UpdatedAt' => Carbon::now('UTC')
                    ]
                );

                $data = Alert::with('source')
                    ->where('AlertId', $alert->AlertId)
                    ->selectRaw(
                        'UserId,
                        AlertId,
                        ClientId,
                        AlertSourceTypeId,
                        EntityId as EI,
                        IsRead,
                        Content,
                        AlertType,
                        Status,
                        UpdatedAt,
                        CreatedAt'
                    )
                    ->first()
                    ->toArray();
                if ($this->isWebSockets) {
                    $moduleName = $this->type == Alert::SUBSCRIPTION_CONNECTOR_ENCRYPTION ? ALERT::SUBSCRIPTION_CONNECTOR_ENCRYPTION : MESSAGE_ALERT;
                    ExportFiles::dispatch($moduleName, [], $user, CREATE, $user, $data);
                }
            }
        }
    }

    public function failed(Exception $e)
    {
        Log::channel('queue_custom_channel')->info($e->getMessage());
    }
}
