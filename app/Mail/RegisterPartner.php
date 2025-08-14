<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\Template;

class RegisterPartner extends Mailable
{
  use Queueable, SerializesModels;

  /**
   * Create a new message instance.
   *
   * @return void
   */
  public function __construct($email, $role, $phone, $countrycode, $company, $token, $contractId=null)
  {
    $this->email = $email;
    $this->role = $role;
    $this->company = $company;
    $this->phone = $phone;
    $this->countrycode = $countrycode;
    $this->token = $token;
    $this->contractId = $contractId;
  }

  /**
   * Build the message.
   *
   * @return $this
   */
  public function build()
  {
    $content = Template::where('Type', 'addpartner')->first();
    $email = $this->email;
    $role = $this->role;
    $company = $this->company;
    $phone = $this->phone;
    $countrycode = $this->countrycode;
    $token = $this->token;
    $contractId = $this->contractId;
    return $this->subject($content->Subject)
      ->to($this->email)
      ->from(config('mail.from.address'))
      ->view('mail.register_partner', ['clientName' => auth('api')->user()->userClientLink->userCompany->CompanyName, 'email' => $email, 'role' => $role, 'company' => $company, 'phone' => $phone, 'countrycode' => $countrycode, 'token' => $token, 'contractId' => $contractId, 'body' => $content->Message]);
  }
}
