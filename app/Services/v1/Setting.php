<?php

namespace App\Services\v1;

use App\Models\Setting as SettingModel;
use App\Models\User\UserRole as UserRoleModel;
use App\Models\Functions as FunctionModel;
use App\Models\Countries as CountriesModel;
use App\Models\Cities as CitiesModel;
use App\Models\Clients\Client;
use App\Models\CMS\ContextPage;
use App\Models\CMS\Page;
use App\Models\State as StateModel;
use DB;
use Symfony\Component\HttpFoundation\Response;

class Setting
{

    protected $response = [];

    /**
     * @return mixed
     */
    public function getAction($request, $action)
    {
        switch ($action) {
            case "getTermsAndConditions":
                $this->response = $this->getPrivacyPolicyOrTermsAndConditions($request);
                break;
            case "getSuggestedArticles":
                $this->response = $this->getSuggestedArticles($request);
                break;
            case "getinfoContext":
                $this->response = $this->getinfoContext($request);
                break;
            case "getinfoContextUpdated":
                $this->response = $this->getinfoContextUpdated($request);
                break;
            case "getFunction":
                $this->response =  $this->getFunction();
                break;
            case "getUserRoles":
                $this->response = $this->getUserRoles($request);
                break;
            case "getPartnerOrUserStatus":
                $this->response = $this->getPartnerOrUserStatus($request);
                break;
            case "getStates":
                $this->response = $this->getStates($request);
                break;
            case "getCities":
                $this->response = $this->getCities($request);
                break;
            case "getCountries":
                $this->response = $this->getCountries();
        }
        return $this->response;
    }

    /**
     * get privacy policy
     * @return collection
     */
    private function getPrivacyPolicyOrTermsAndConditions($type)
    {
        if ($type == "privacy") {
            $terms = SettingModel::where('Type', SettingModel::PRIVACY)->first();
        } else {
            $terms = SettingModel::where('Type', SettingModel::TERMS)->first();
        }
        return $terms ? $terms->Text : '';
    }
    /**
     * get infocontextUpdated
     */
   private function getinfoContextUpdated($request)
   {
    try {

        if($request->get('ContextPageId')){
            $contextStatus = ContextPage::whereIn('ContextPageId' , $request->ContextPageId)
            ->where('ClientRoleId', auth('api')->user()->userClientLink->userClient->RoleId)
            ->update([
                    'ContextPageStatus' => ContextPage::PUBLISH,
            ]);
                return $contextStatus;
        }
    } catch (\Exception $e) {
        throw new \Exception($e->getMessage());
    }
   }

    /**
     *  get infoContext
     */
    private function getinfoContext($request)
    {
        try {
            if ($request->get('PageName')) {
                $pageId = Page::where('PageName', '=', $request->get('PageName'))
                    ->join('PageSectionLink as psl', 'Page.PageId', '=', 'psl.PageId')
                    ->join('ContextPage as cp', 'psl.PageSectionLinkId', '=', 'cp.PageSectionLinkId')
                    ->join('Section as s', 's.SectionId', '=', 'psl.SectionId')
                    ->whereIn('cp.ContextPageStatus', ['Published', 'Active'])
                    ->where('cp.ClientRoleId', auth('api')->user()->userClientLink->userClient->RoleId)
                    ->select('cp.ContextContent', 's.SectionName', 'cp.ContextPageId','cp.ContextPageStatus', 'Page.PageName', 'cp.ClientRoleId')
                    ->get()->groupBy('SectionName');
                return $pageId;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function getSuggestedArticles($req)
    {
        try {
            if ($req->filled('Id')) {
                return DB::table('SuggestedArticle')->find($req->Id);
            } else {
                $articles = DB::table('SuggestedArticle')
                ->when($req->filled('SearchInput'), fn($q) => $q->where(fn($q) => $q->where('Question', 'like', '%' . $req->SearchInput . '%')
                                    ->orWhere('AnswerText', 'like', '%' . $req->SearchInput . '%')
                        ))
                ->selectRaw('(case when DisplayOrder is null then CreatedAt else DATE_SUB("3000-01-01", interval DisplayOrder YEAR) end) as OrderColumn, Question, SuggestedArticleId, Answer')
                ->where('DeletedAt', null)
                ->where('FeaturedArticle', SettingModel::FEATURED)
                ->where('SuggestedArticleStatus', SettingModel::ACTIVE)
                ->orderByDesc('OrderColumn');

                if ($articles->count() == 0) {
                    return null;
                } else {
                    return $articles->paginate(SettingModel::LIMIT_10);
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * get functions
     *
     */
    private function getFunction()
    {
        $functions = FunctionModel::get(['FunctionId', 'FunctionName']);
        return $functions;
    }

    /**
     * get user roles
     *
     * @return object
     */
    private function getUserRoles($request)
    {
        if(isset($request->PartnerClientId) && $request->PartnerClientId) {
            $client = Client::where('ClientId', $request->PartnerClientId)->first();
            $clientRoleId = $client->RoleId;
        } else {
            $clientRoleId = $request->get('ClientRoleId');
        }
        $roles = UserRoleModel::where('ClientRoleId', $clientRoleId)
            ->where('UserRoleStatus', '<>', UserRoleModel::DELETED)
            ->orderBy('UserRoleName', 'asc')
            ->get(['UserRoleId', 'UserRoleName']);
        return $roles;
    }



    /**
     *  get Status according to Table and column name
     *
     */
    private function getPartnerOrUserStatus($request)
    {
        if ($request->get('Type') == 'Partner') {
            $tableName = 'Partner';
            $columnName = 'PartnerStatus';
        } else {
            $tableName = 'User';
            $columnName = 'UserStatus';
        }
        if ($tableName && $columnName) {
            $enumStr = DB::select(DB::raw('SHOW COLUMNS FROM ' . $tableName . ' WHERE Field = "' . $columnName . '"'))[0]->Type;

            preg_match_all("/'([^']+)'/", $enumStr, $matches);

            return isset($matches[1]) ? $matches[1] : [];
        }
    }

    //getCountries

    private function getCountries()
    {
        try {
            $countries = CountriesModel::get();
            return $countries;
        } catch (\Exception $e) {
            return response()->json([
                'data' => $e->getMessage(),
                'message' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }


    //get State

    private function getStates($request)
    {
        try {

            $states = StateModel::when(
                $request->has('Multiple'),
                fn ($data) => $data->whereIn('CountryName', $request->CountryName)
                    ->join('Country as c', 'States.CountryId', '=', 'c.CountryId')
                    ->get(),
                fn ($data) => $data->where('CountryId', $request->CountryId)->get()
            );
            // $states = StateModel::when($request->has('Multiple'),
            //          CountriesModel::join('Country as c', 'StateModel.CountryId', '=' ,'c.CountryId')
            //          ->pluck('C.CompanyName')
            // fn($data) => $data->whereIn('CountryName', $request->CountryName)->get(),
            //         fn ($data) => $data->where('CountryName', $request->CountryName)->get()


            return $states;
        } catch (\Exception $e) {
            return response()->json([
                'data' => $e->getMessage(),
                'message' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    //get cities

    private function getCities($request)
    {
        try {
            $cities = CitiesModel::when(
                $request->has('Multiple'),
                fn ($data) => $data->whereIn('s.StateName', $request->StateName)
                    ->join('States as s', 'City.StatesId', '=', 's.StatesId')
                    ->join('Country as c', 's.CountryId', '=', 'c.CountryId')
                    ->get(),
                fn ($data) => $data->where('StatesId', $request->StateId)->get()
            );
            return $cities;
        } catch (\Exception $e) {
            return response()->json([
                'data' => $e->getMessage(),
                'message' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * disconnect all connection of google and microsoft connector
     */
    public function disconnectSubscriptionConnector($req)
    {
        try {
            $clientId = DB::table('User')
                            ->join('UserClientLink as ucl', 'ucl.UserId', '=', 'User.UserId')
                            ->where('Email', $req->Email)->value('ClientId');
            $productTenants = DB::connection('mysql_sip')->table('SipIntegrationClient')
                                ->where('ClientId', $clientId)->select('IntegrationClientId', 'ProductTenantId')->get();
            foreach ($productTenants as $value) {
                $tenantId = $value->ProductTenantId . '_' . $clientId;
                DB::connection('mysql_sip')->table('SipIntegrationClient')
                                ->where('IntegrationClientId', $value->IntegrationClientId)
                                ->update(['ProductTenantId' => $tenantId]);
            }
            return true;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}
