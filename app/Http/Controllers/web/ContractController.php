<?php

namespace App\Http\Controllers\web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\v8\Contract;
use Symfony\Component\HttpFoundation\Response;


class ContractController extends Controller
{
    /**
     * get my contract html created by this user
     */
    public function getContractHtml(Request $req, $ContractTermId)
    {
        try {
            $file = Contract::getContractHtml($ContractTermId);
            $content_types = 'application/pdf';
            if ($file) {
                $message = __('message.fetched_successfully', ['name' => 'Contract Pdf']);
            } else {
                $message = __('message.not_found', ['name' => 'Contract Pdf']);
            }

            // return view('contract.index', compact('html'));
            return response(file_get_contents($file), Response::HTTP_OK)
                ->header('Content-Type', $content_types);
        } catch (\Exception $e) {
            return 'No pdf found';
        }
    }



    /**
     * get my contract html created by this user
     */
    public function dynamicContarctHtmlContent($ContractId)
    {
        try {
            $file = Contract::dynamicContarctHtmlContent($ContractId);
            $content_types = 'application/pdf';
            if ($file) {
                $message = __('message.fetched_successfully', ['name' => 'Contract Pdf']);
            } else {
                $message = __('message.not_found', ['name' => 'Contract Pdf']);
            }

            return response(file_get_contents($file), Response::HTTP_OK)
                ->header('Content-Type', $content_types);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return 'No pdf found';
        }
    }



    /**
     * get user terms and conditions and privacy policy doc
     * accepted by the user
     */
    public function getPrivacyPolicyAndTermsPdf()
    {
        try {
            $file = Contract::getPrivacyPolicyAndTermsPdf();
            $content_types = 'application/pdf';
            if ($file) {
                $message = __('message.fetched_successfully', ['name' => 'Contract Pdf']);
            } else {
                $message = __('message.not_found', ['name' => 'Contract Pdf']);
            }

            return response(file_get_contents($file), Response::HTTP_OK)
                ->header('Content-Type', $content_types);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return 'No pdf found';;
        }
    }


    /**
     * download contract doc
     *
     */
    public function downloadContractPdf(Request $req, $ContractId)
    {
        try {
            $res = Contract::downloadContractPdf($ContractId);

            $headers = array(
                'Content-Type: application/pdf',
            );
            return response()->download($res, 'Contract-' . $ContractId . '.pdf', $headers);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return 'No pdf found';
        }
    }


    /**
     * download user terms and conditions and privacy policy doc
     * accepted by the user
     */

    public function downloadTermsPdf()
    {
        try {
            $res = Contract::downloadTermsPdf();
            $headers = array(
                'Content-Type: application/pdf',
            );

            return response()->download($res, 'terms.pdf', $headers);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return 'No pdf found';
        }
    }
}
