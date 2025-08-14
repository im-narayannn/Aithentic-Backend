<?php

namespace App\Jobs\v7;

use App\Events\v7\ExportFilesV7 as ExportFiles;
use App\Models\Company\CompanyAddress;
use App\Models\Company\CompanyContact;
use App\Models\Company\CompanyDomain;
use App\Models\Contract\Contract;
use App\Models\Partner\Partner;
use App\Models\Partner\PartnerCompanyAddress;
use App\Models\Partner\PartnerContact;
use App\Models\Partner\PartnerDomain;
use App\Models\User\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CreatePartnerV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @var int
     */
    protected $clientId;

    /**
     * @var int
     */
    protected $contractId;

    /**
     * @var mixed
     */
    protected $user;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($clientId, $contractId, $user)
    {
        $this->clientId = $clientId;
        $this->contractId = $contractId;
        $this->user = $user;
    }

    /**
     * create partner on accept/active contract
     *
     * @return void
     */
    public function handle()
    {
        try {
            $contract = Contract::find($this->contractId);
            $partner = Partner::firstOrCreate(['ClientId' => $this->clientId, 'CompanyId' => $contract->CompanyIdFrom, 'RoleId' => $contract->ContractType->ClientRoleIdFrom]);
            $companyAddress = CompanyAddress::where('CompanyId', $contract->CompanyIdFrom)
                            ->join('AddressBook as ab', 'ab.AddressBookId', '=', 'CompanyAddress.AddressBookId')
                            ->where('LocationReference', '*Main Office')
                            ->first();
            $user = User::find($contract->CreatedBy);
            PartnerCompanyAddress::firstOrCreate(['PartnerId' => $partner->PartnerId, 'CompanyAddressId' => $companyAddress->CompanyAddressId, 'CreatedBy' => $this->user->UserId, 'UpdatedBy' => $this->user->UserId, 'ClientIdAddedBy' => $this->clientId]);
            $companyContact = CompanyContact::firstOrCreate([
                'ContactEmail' => $user->Email,
                'CompanyId' => $contract->CompanyIdFrom
            ], [
                'ContactName' => $user->FirstName.' '.$user->LastName,
                'ClientIdAddedBy' => $this->clientId
            ]);
            $emailDomain = substr($user->Email, strpos($user->Email, '@')+1);
            $companyDomain = CompanyDomain::where('CompanyId', $contract->CompanyIdFrom)->where('CompanyDomainName', 'like', "%{$emailDomain}%")->first();
            PartnerContact::firstOrCreate(['PartnerId' => $partner->PartnerId, 'CompanyContactId' => $companyContact->CompanyContactId]);
            PartnerDomain::firstOrcreate(['PartnerId' => $partner->PartnerId, 'CompanyDomainId' => $companyDomain->CompanyDomainId]);
            if ($partner) {
                $teamMembers = findTeamMembers($this->clientId, $this->user->UserId);
                foreach($teamMembers as $member) {
                    ExportFiles::dispatch(PARTNER_LISTING, [], $this->user, CREATE, $member, $partner->PartnerId);
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
}