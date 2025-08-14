<?php

namespace App\Mail;

use App\Models\User\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class CancelContractRequest extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @var int
     */
    protected $contractId;

    /**
     * @var string
     */
    protected $contractRef;

    /**
     * @var string
     */
    protected $companyName;

    /**
     * @var string
     */
    protected $action;

    /**
     * @var object
     */
    protected $template;
    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($contractId, $contractRef, $companyName, $template, $receiverId, $action)
    {
        $this->contractId = $contractId;
        $this->contractRef = $contractRef;
        $this->companyName = $companyName;
        $this->template = $template;
        $this->receiverId = $receiverId;
        $this->action = $action;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        if ($this->action == 'CancelRequest') {
            return $this->view('mail.cancel_contract', ['type' => $this->template->Type, 'body' => $this->template->Message, 'contractId' => $this->contractId, 'contractRef' => $this->contractRef, 'companyName' => $this->companyName])
                ->from(config('mail.from.address'))
                ->to(User::find($this->receiverId)->Email)
                ->subject($this->template->Subject);
        } else {
            return $this->view('mail.accept_contract_cancel', ['type' => $this->template->Type, 'body' => $this->template->Message, 'contractId' => $this->contractId, 'contractRef' => $this->contractRef, 'companyName' => $this->companyName])
                ->from(config('mail.from.address'))
                ->to(User::find($this->receiverId)->Email)
                ->subject($this->template->Subject);
        }
    }
}
