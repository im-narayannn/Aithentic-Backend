<?php

namespace App\Console\Commands;

use App\Models\Transaction\Invoice;
use App\Models\Transaction\InvoiceLog;
use Illuminate\Console\Command;

class DeleteInvoice extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'aithentic:deleteInvoice';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Mark every invoice deleted after a year of creation';

    /**
     * Delete invoices after a year.
     *
     * @return int
     */
    public function handle()
    {
        $invoices = Invoice::where('CreatedAt', '<=', now('UTC')->subYear())->pluck('InvoiceId')->toArray();
        foreach($invoices as $invoice) {
            Invoice::where('InvoiceId', $invoice)->update(['InvoiceStatus' => Invoice::DELETED]);
            $invoiceData = Invoice::find($invoice);
            InvoiceLog::create($invoiceData->toArray());
        }
    }
}
