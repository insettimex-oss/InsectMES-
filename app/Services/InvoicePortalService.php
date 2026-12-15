<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InvoicePortalService
{
    public const OPEN = 'OPEN';
    public const SUBMITTED = 'SUBMITTED';
    public const EXPIRED = 'EXPIRED';
    public const INVOICED = 'INVOICED';

    public function createForDeliveredOrder(int $marketplaceOrderId, ?\DateTimeInterface $deliveredAt = null, bool $force = false): object
    {
        $order = DB::table('marketplace_orders')->where('id', $marketplaceOrderId)->first();
        if ($order === null) {
            throw new \RuntimeException('La orden de Mercado Libre no existe.');
        }

        $existing = DB::table('marketplace_invoice_requests')
            ->where('marketplace_order_id', $marketplaceOrderId)
            ->latest('id')
            ->first();

        if ($existing && ! $force && in_array($existing->status, [self::SUBMITTED, self::INVOICED], true)) {
            return $existing;
        }

        $now = now();
        $deliveryDate = $deliveredAt ?: ($order->delivered_at ? Carbon::parse($order->delivered_at) : $now);
        $expiresAt = $now->copy()->addHours((int) config('services.invoice_portal.window_hours', 72));
        $rawToken = Str::random(64);
        $message = $this->messageText($order, $rawToken, $expiresAt);
        $values = [
            'marketplace_order_id' => $marketplaceOrderId,
            'external_order_id' => (string) $order->external_order_id,
            'buyer_name' => $order->buyer_name ?: $order->buyer_nickname,
            'buyer_email' => $order->buyer_email,
            'status' => self::OPEN,
            'message_status' => 'READY',
            'message_attempts' => $force ? 0 : ($existing?->message_attempts ?? 0),
            'message_last_error' => null,
            'message_external_id' => null,
            'message_path' => null,
            'token_hash' => hash('sha256', $rawToken),
            'token_ciphertext' => encrypt($rawToken),
            'delivered_at' => $deliveryDate,
            'expires_at' => $expiresAt,
            'reactivated_at' => $force ? $now : ($existing?->reactivated_at),
            'message_text' => $message,
            'updated_at' => $now,
        ];

        if ($existing) {
            DB::table('marketplace_invoice_requests')->where('id', $existing->id)->update($values);
            $requestId = (int) $existing->id;
        } else {
            $requestId = (int) DB::table('marketplace_invoice_requests')->insertGetId($values + ['created_at' => $now]);
        }

        return DB::table('marketplace_invoice_requests')->where('id', $requestId)->first();
    }

    public function findByToken(string $orderId, string $token): ?object
    {
        $request = DB::table('marketplace_invoice_requests')
            ->where('external_order_id', $orderId)
            ->where('token_hash', hash('sha256', $token))
            ->latest('id')
            ->first();

        if ($request && $request->status === self::OPEN && Carbon::parse($request->expires_at)->isPast()) {
            DB::table('marketplace_invoice_requests')->where('id', $request->id)->update([
                'status' => self::EXPIRED,
                'updated_at' => now(),
            ]);
            $request->status = self::EXPIRED;
        }

        return $request;
    }

    public function submit(object $request, array $data): object
    {
        if ($request->status !== self::OPEN || Carbon::parse($request->expires_at)->isPast()) {
            throw new \RuntimeException('El enlace de factura ya venció.');
        }

        DB::table('marketplace_invoice_requests')->where('id', $request->id)->update([
            'status' => self::SUBMITTED,
            'submitted_at' => now(),
            'rfc' => strtoupper($data['rfc']),
            'legal_name' => $data['legal_name'],
            'tax_regime' => $data['tax_regime'],
            'postal_code' => $data['postal_code'],
            'cfdi_use' => $data['cfdi_use'],
            'fiscal_email' => $data['fiscal_email'],
            'fiscal_phone' => $data['fiscal_phone'] ?? null,
            'notes' => $data['notes'] ?? null,
            'submitted_payload' => json_encode($data, JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);

        return DB::table('marketplace_invoice_requests')->where('id', $request->id)->first();
    }

    public function link(object $request, ?string $token = null): string
    {
        $token ??= decrypt($request->token_ciphertext);
        $base = rtrim((string) config('services.invoice_portal.base_url'), '/');

        return $base.'/factura/'.rawurlencode((string) $request->external_order_id).'/'.$token;
    }

    private function messageText(object $order, string $token, \DateTimeInterface $expiresAt): string
    {
        $request = (object) ['external_order_id' => $order->external_order_id, 'token_ciphertext' => encrypt($token)];
        $name = $order->buyer_name ?: $order->buyer_nickname ?: 'cliente';
        $deadline = $expiresAt->timezone(config('app.timezone'))->isoFormat('D [de] MMMM [de] YYYY [a las] HH:mm');

        return 'Hola '.$name.'. Tu pedido de Mercado Libre '.$order->external_order_id.' ya fue entregado. Si necesitas factura, solicítala en este enlace: '.$this->link($request, $token).'. Tienes 72 horas, hasta el '.$deadline.'.';
    }
}
