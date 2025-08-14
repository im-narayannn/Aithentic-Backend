<?php

namespace App\Http\Controllers\web;

use App\Http\Controllers\Controller;
use App\Models\User\UserClientLink;
use App\Models\User\UserRole;
use Illuminate\Http\Request;
use App\Services\v8\{
    Payment,
    Setting as settingService,
};

class SettingController extends Controller
{
    protected $setting;
    protected $payment;
    public function __construct()
    {
        $this->setting = new settingService();
        $this->payment = new Payment;
    }

    public function getPrivacyPolicy()
    {
      $policy = $this->setting->getPrivacyPolicyOrTermsAndConditions('privacy');
      $view = 'setting.privacy_policy';
      return view($view,compact('policy'));
    }

    public function getTermsAndConditions()
    {
      $terms = $this->setting->getPrivacyPolicyOrTermsAndConditions('terms');
      $view = 'setting.terms_and_condition';
      return view($view,compact('terms'));
    }

    public function downloadInvoice(Request $req) {
      try {
        $data = $this->payment->getInvoice($req);
        $data['ClientId'] = $req->ClientId;
        $data['CustomerCompany'] = $req->CustomerCompany;
        $data['CustomerName'] = UserClientLink::where('ClientId', $req->ClientId)
                                    ->join('User as u', 'u.UserId', 'UserClientLink.UserId')
                                    ->join('UserRoleLink as url', 'url.UserId', 'u.UserId')
                                    ->whereIn('url.RoleId', [UserRole::SUPPLIERSUBSCRIBER, UserRole::ENDUSERSUBSCRIBER, UserRole::MANUSUBSCRIBER, UserRole::SUPPORTSUBSCRIBER])
                                    ->selectRaw('concat(u.FirstName," ",u.LastName) as Name')->first()->Name;
        $this->payment->downloadInvoice($data);
        return response()->download(storage_path('app/public/Invoices/'. 'Invoice_'.$data['InvoiceNumber'].'.pdf'), 'Invoice_'.$data['InvoiceNumber'].'.pdf', ['Content-Type' => 'application/pdf']);
      } catch (\Exception $e) {
        return $e->getMessage();
      }
    }
}
