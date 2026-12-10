<?php

namespace App\Http\Controllers;

use App\Services\Payments\PaystackService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class PaymentWebhookController extends Controller
{
    /**
     * Handle Paystack webhook events.
     *
     * Paystack sends POST requests to this endpoint for all transaction events.
     * We verify the signature and process charge.success events.
     */
    public function paystack(Request $request, PaystackService $paystack): Response
    {
        $payload = $request->getContent();
        $signature = $request->header('x-paystack-signature');

        if (!$signature) {
            return response('Missing signature', 400);
        }

        try {
            $paystack->processWebhook($payload, $signature);
        } catch (\Exception $e) {
            Log::error('Paystack webhook error', ['error' => $e->getMessage()]);
            return response('Error processing webhook', 500);
        }

        return response('OK', 200);
    }
}
