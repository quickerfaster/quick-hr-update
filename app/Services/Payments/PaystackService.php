<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use App\Models\Plan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Paystack payment gateway integration.
 *
 * Handles transaction initialization, verification, and webhook processing.
 * Paystack is the primary payment gateway for Nigerian businesses.
 *
 * @see https://paystack.com/docs/api/
 */
class PaystackService
{
    protected string $secretKey;
    protected string $baseUrl = 'https://api.paystack.co';

    public function __construct()
    {
        $this->secretKey = config('services.paystack.secret_key');
    }

    /**
     * Initialize a transaction and return the authorization URL.
     */
    public function initializeTransaction(array $data): array
    {
        $response = Http::withToken($this->secretKey)
            ->post("{$this->baseUrl}/transaction/initialize", [
                'email' => $data['email'],
                'amount' => $data['amount'] * 100, // Paystack uses kobo
                'currency' => 'NGN',
                'reference' => $data['reference'],
                'callback_url' => $data['callback_url'] ?? null,
                'metadata' => [
                    'invoice_id' => $data['invoice_id'] ?? null,
                    'plan_id' => $data['plan_id'] ?? null,
                    'company_name' => $data['company_name'] ?? null,
                ],
            ]);

        if (!$response->successful()) {
            Log::error('Paystack initialize failed', ['response' => $response->json()]);
            throw new \RuntimeException('Payment initialization failed: ' . ($response->json('message') ?? 'Unknown error'));
        }

        return $response->json();
    }

    /**
     * Verify a transaction by reference.
     */
    public function verifyTransaction(string $reference): array
    {
        $response = Http::withToken($this->secretKey)
            ->get("{$this->baseUrl}/transaction/verify/{$reference}");

        if (!$response->successful()) {
            Log::error('Paystack verify failed', ['reference' => $reference, 'response' => $response->json()]);
            throw new \RuntimeException('Payment verification failed');
        }

        return $response->json();
    }

    /**
     * Process a Paystack webhook event.
     */
    public function processWebhook(string $payload, string $signature): bool
    {
        // Verify webhook signature
        if (!$this->verifyWebhookSignature($payload, $signature)) {
            Log::warning('Paystack webhook: invalid signature');
            return false;
        }

        $event = json_decode($payload, true);

        if ($event['event'] === 'charge.success') {
            $this->handleChargeSuccess($event['data']);
        }

        return true;
    }

    /**
     * Verify the Paystack webhook signature.
     */
    protected function verifyWebhookSignature(string $payload, string $signature): bool
    {
        return hash_hmac('sha512', $payload, $this->secretKey) === $signature;
    }

    /**
     * Handle a successful charge — mark invoice as paid.
     */
    protected function handleChargeSuccess(array $data): void
    {
        $reference = $data['reference'] ?? null;
        $metadata = $data['metadata'] ?? [];
        $invoiceId = $metadata['invoice_id'] ?? null;

        if ($invoiceId) {
            $invoice = Invoice::find($invoiceId);
            if ($invoice && !$invoice->isPaid()) {
                $invoice->update([
                    'status' => 'paid',
                    'payment_method' => 'paystack',
                    'payment_reference' => $reference,
                    'paid_at' => now(),
                ]);

                Log::info('Invoice marked as paid via Paystack webhook', [
                    'invoice_id' => $invoice->id,
                    'reference' => $reference,
                ]);
            }
        }
    }

    /**
     * Generate a unique payment reference.
     */
    public static function generateReference(): string
    {
        return 'WHR-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -8));
    }
}
