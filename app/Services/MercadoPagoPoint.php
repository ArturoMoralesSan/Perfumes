<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Cliente de la terminal Mercado Pago Point (Orders API, type=point, modo PDV).
 *
 * Docs: https://www.mercadopago.com.mx/developers/es/docs/mp-point/payment-processing
 */
class MercadoPagoPoint
{
    private const BASE_URL = 'https://api.mercadopago.com';

    public function configured(): bool
    {
        return filled($this->token());
    }

    public function webhookConfigured(): bool
    {
        return filled(config('services.mercadopago_point.webhook_secret'));
    }

    /**
     * Terminales de la cuenta (solo modelos compatibles con Point: Newland N950, PAX A910).
     *
     * @return array<int, array<string, mixed>>
     */
    public function terminals(): array
    {
        $response = $this->client()->get('/terminals/v1/list', ['limit' => 50]);

        return $this->ok($response)['data']['terminals'] ?? [];
    }

    /** Pone la terminal en modo PDV (integrada al punto de venta). */
    public function enablePdvMode(string $terminalId): void
    {
        $this->ok($this->client()->patch('/terminals/v1/setup', [
            'terminals' => [['id' => $terminalId, 'operating_mode' => 'PDV']],
        ]));
    }

    /**
     * Manda un cobro a la terminal. Devuelve la orden creada.
     *
     * @return array<string, mixed>
     */
    public function createOrder(string $terminalId, string $externalReference, float $amount, string $description): array
    {
        $response = $this->client()
            ->withHeaders(['X-Idempotency-Key' => (string) Str::uuid()])
            ->post('/v1/orders', [
                'type' => 'point',
                'external_reference' => $externalReference,
                'description' => Str::limit($description, 140, ''),
                'expiration_time' => config('services.mercadopago_point.expiration', 'PT5M'),
                'transactions' => [
                    'payments' => [['amount' => number_format($amount, 2, '.', '')]],
                ],
                'config' => [
                    'point' => [
                        'terminal_id' => $terminalId,
                        'print_on_terminal' => config('services.mercadopago_point.print_on_terminal', 'no_ticket'),
                    ],
                ],
            ]);

        return $this->ok($response);
    }

    /** @return array<string, mixed> */
    public function getOrder(string $orderId): array
    {
        return $this->ok($this->client()->get("/v1/orders/{$orderId}"));
    }

    /**
     * Cancela un cobro pendiente. Si la terminal ya lo tomó, la cancelación es asíncrona
     * (llega después por webhook order.canceled).
     *
     * @return array<string, mixed>
     */
    public function cancelOrder(string $orderId): array
    {
        $response = $this->client()
            ->withHeaders([
                'X-Idempotency-Key' => (string) Str::uuid(),
                'x-allow-cancelable-status' => 'at_terminal',
            ])
            ->post("/v1/orders/{$orderId}/cancel");

        return $this->ok($response);
    }

    /**
     * Valida la firma x-signature del webhook:
     * HMAC-SHA256 de "id:{data.id};request-id:{x-request-id};ts:{ts};" con la clave secreta.
     */
    public function validSignature(?string $signature, ?string $requestId, ?string $dataId): bool
    {
        $secret = (string) config('services.mercadopago_point.webhook_secret');

        if ($secret === '' || ! $signature) {
            return false;
        }

        $parts = [];

        foreach (explode(',', $signature) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, null);
            $parts[$key] = $value;
        }

        if (empty($parts['ts']) || empty($parts['v1'])) {
            return false;
        }

        $manifest = '';

        if ($dataId !== null && $dataId !== '') {
            $manifest .= 'id:'.strtolower($dataId).';';
        }

        if ($requestId) {
            $manifest .= 'request-id:'.$requestId.';';
        }

        $manifest .= 'ts:'.$parts['ts'].';';

        return hash_equals(hash_hmac('sha256', $manifest, $secret), (string) $parts['v1']);
    }

    private function token(): ?string
    {
        return config('services.mercadopago_point.access_token');
    }

    private function client(): PendingRequest
    {
        if (! $this->configured()) {
            throw new RuntimeException('Falta configurar el Access Token de Mercado Pago (MERCADOPAGO_POINT_ACCESS_TOKEN en .env).');
        }

        return Http::baseUrl(self::BASE_URL)
            ->withToken($this->token())
            ->acceptJson()
            ->asJson()
            ->timeout(15);
    }

    /** @return array<string, mixed> */
    private function ok(Response $response): array
    {
        if ($response->successful()) {
            return $response->json() ?? [];
        }

        $code = $response->json('errors.0.code') ?? $response->json('error') ?? $response->status();

        $message = match ($code) {
            'already_queued_order_for_terminal' => 'La terminal ya tiene un cobro pendiente. Cancélalo o termínalo en la terminal.',
            'unauthorized', 401 => 'Mercado Pago rechazó el Access Token. Revisa la configuración.',
            'forbidden_checking_terminal_owner' => 'La terminal no pertenece a esta cuenta de Mercado Pago.',
            'cannot_cancel_order' => 'El cobro ya no se puede cancelar desde aquí; cancélalo en la terminal.',
            default => 'Mercado Pago respondió con error ('.$code.'): '.($response->json('errors.0.message') ?? $response->json('message') ?? 'sin detalle'),
        };

        throw new RuntimeException($message);
    }
}
