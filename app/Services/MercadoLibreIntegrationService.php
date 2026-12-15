<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class MercadoLibreIntegrationService
{
    private const API = 'https://api.mercadolibre.com';

    public function __construct(private readonly InvoicePortalService $invoicePortal) {}

    public function authorizationUrl(int $userId): string
    {
        $clientId = config('services.mercadolibre.client_id');
        $redirect = config('services.mercadolibre.redirect_uri');
        if (! $clientId || ! $redirect) {
            throw ValidationException::withMessages(['mercadolibre' => 'Faltan ML_CLIENT_ID o ML_REDIRECT_URI en el entorno.']);
        }
        $state = Str::random(64);
        Cache::put('ml.oauth.state.'.hash('sha256', $state), $userId, now()->addMinutes(10));

        return 'https://auth.mercadolibre.com.mx/authorization?'.http_build_query([
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => $redirect,
            'state' => $state,
        ]);
    }

    /** @return array{seller_id: string, expires_in: int} */
    public function completeAuthorization(string $code, string $state, ?int $userId = null): array
    {
        $stateUserId = Cache::pull('ml.oauth.state.'.hash('sha256', $state));
        if (! $stateUserId || ($userId !== null && (int) $stateUserId !== $userId)) {
            throw ValidationException::withMessages(['mercadolibre' => 'La autorización de Mercado Libre expiró o no coincide.']);
        }
        $response = Http::asForm()->acceptJson()->post(self::API.'/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => config('services.mercadolibre.client_id'),
            'client_secret' => config('services.mercadolibre.client_secret'),
            'code' => $code,
            'redirect_uri' => config('services.mercadolibre.redirect_uri'),
        ]);
        if ($response->failed()) {
            throw ValidationException::withMessages(['mercadolibre' => 'Mercado Libre rechazó la autorización: '.mb_substr($response->body(), 0, 500)]);
        }
        $token = $response->json();
        $sellerId = (string) ($token['user_id'] ?? '');
        if ($sellerId === '' || empty($token['access_token']) || empty($token['refresh_token'])) {
            throw ValidationException::withMessages(['mercadolibre' => 'La respuesta de autorización no contiene los tokens esperados.']);
        }
        $account = DB::table('marketplace_accounts')->where('seller_id', $sellerId)->first();
        $values = [
            'name' => 'Mercado Libre '.$sellerId,
            'site_id' => config('services.mercadolibre.site_id', 'MLM'),
            'seller_id' => $sellerId,
            'access_token' => encrypt($token['access_token']),
            'refresh_token' => encrypt($token['refresh_token']),
            'token_expires_at' => now()->addSeconds((int) ($token['expires_in'] ?? 10800)),
            'scope' => $token['scope'] ?? null,
            'status' => 'CONNECTED',
            'last_error' => null,
            'active' => true,
            'updated_at' => now(),
        ];
        if ($account) {
            DB::table('marketplace_accounts')->where('id', $account->id)->update($values);
        } else {
            DB::table('marketplace_accounts')->insertGetId($values + ['code' => 'ML-'.$sellerId, 'marketplace' => 'MERCADOLIBRE', 'created_at' => now()]);
        }

        return ['seller_id' => $sellerId, 'expires_in' => (int) ($token['expires_in'] ?? 10800)];
    }

    public function processPendingWebhooks(int $limit = 50): array
    {
        $events = DB::table('marketplace_webhook_events')->whereIn('status', ['RECEIVED', 'FAILED'])->orderBy('created_at')->limit($limit)->get();
        $summary = ['processed' => 0, 'failed' => 0];
        foreach ($events as $event) {
            try {
                $this->processWebhook((int) $event->id);
                $summary['processed']++;
            } catch (Throwable $exception) {
                $summary['failed']++;
                DB::table('marketplace_webhook_events')->where('id', $event->id)->update([
                    'status' => 'FAILED', 'attempts' => DB::raw('attempts + 1'), 'last_error' => mb_substr($exception->getMessage(), 0, 2000), 'updated_at' => now(),
                ]);
            }
        }
        $this->reconcileAlegraReferences();
        $messageSummary = $this->dispatchInvoicePortalMessages($limit);

        return $summary + $messageSummary;
    }

    /** @return array{messages_sent: int, messages_failed: int} */
    public function dispatchInvoicePortalMessages(int $limit = 50): array
    {
        $maxAttempts = max(1, (int) config('services.mercadolibre.message_max_attempts', 5));
        $requests = DB::table('marketplace_invoice_requests as r')
            ->join('marketplace_orders as o', 'o.id', '=', 'r.marketplace_order_id')
            ->where('r.status', InvoicePortalService::OPEN)
            ->whereIn('r.message_status', ['READY', 'FAILED'])
            ->where('r.message_attempts', '<', $maxAttempts)
            ->where('r.expires_at', '>', now())
            ->orderBy('r.created_at')
            ->limit($limit)
            ->get(['r.*', 'o.pack_id', 'o.raw_payload as order_raw_payload', 'o.marketplace_account_id']);
        $summary = ['messages_sent' => 0, 'messages_failed' => 0];

        foreach ($requests as $request) {
            $attempt = (int) $request->message_attempts + 1;
            DB::table('marketplace_invoice_requests')->where('id', $request->id)->update([
                'message_status' => 'SENDING',
                'message_attempts' => $attempt,
                'updated_at' => now(),
            ]);

            try {
                $account = DB::table('marketplace_accounts')->where('id', $request->marketplace_account_id)->first();
                if (! $account) {
                    throw new \RuntimeException('La cuenta de Mercado Libre de la solicitud no existe.');
                }
                $result = $this->sendInvoicePortalMessage($account, $request);
                DB::table('marketplace_invoice_requests')->where('id', $request->id)->update([
                    'message_status' => 'SENT',
                    'message_sent_at' => now(),
                    'message_external_id' => $result['id'],
                    'message_path' => $result['path'],
                    'message_last_error' => null,
                    'updated_at' => now(),
                ]);
                $summary['messages_sent']++;
            } catch (Throwable $exception) {
                DB::table('marketplace_invoice_requests')->where('id', $request->id)->update([
                    'message_status' => 'FAILED',
                    'message_last_error' => mb_substr($exception->getMessage(), 0, 2000),
                    'updated_at' => now(),
                ]);
                $summary['messages_failed']++;
            }
        }

        return $summary;
    }

    public function processWebhook(int $eventId): void
    {
        $event = DB::table('marketplace_webhook_events')->where('id', $eventId)->firstOrFail();
        $payload = json_decode((string) $event->payload, true, flags: JSON_THROW_ON_ERROR);
        if (! in_array((string) $event->topic, ['orders_v2', 'orders', 'payments', 'shipments'], true)) {
            DB::table('marketplace_webhook_events')->where('id', $eventId)->update(['status' => 'IGNORED', 'processed_at' => now(), 'updated_at' => now()]);

            return;
        }
        $account = $event->marketplace_account_id ? DB::table('marketplace_accounts')->where('id', $event->marketplace_account_id)->first() : $this->accountForEvent($payload);
        if (! $account) {
            throw new \RuntimeException('No existe una cuenta Mercado Libre vinculada al seller de la notificación.');
        }
        $resource = (string) $event->resource;
        $resourceId = trim((string) Str::of($resource)->afterLast('/'));
        if ((string) $event->topic === 'shipments') {
            $shipment = $this->get($account, '/shipments/'.$resourceId);
            $orderId = (string) ($shipment['order_id'] ?? ($shipment['orders'][0]['id'] ?? ''));
        } else {
            $orderId = $resourceId;
        }
        if ($orderId === '') {
            throw new \RuntimeException('La notificación no contiene un ID de orden.');
        }
        $order = $this->get($account, '/orders/'.$orderId);
        if ((string) $event->topic === 'shipments') {
            $order['shipping'] = $shipment;
        }
        $this->syncOrder($account, $order);
        DB::table('marketplace_webhook_events')->where('id', $eventId)->update(['status' => 'PROCESSED', 'attempts' => DB::raw('attempts + 1'), 'processed_at' => now(), 'updated_at' => now()]);
    }

    public function syncOrder(object $account, array $order): int
    {
        $orderId = (string) ($order['id'] ?? '');
        if ($orderId === '') {
            throw new \RuntimeException('La orden de Mercado Libre no contiene id.');
        }
        $buyer = $order['buyer'] ?? [];
        $buyerId = (string) ($buyer['id'] ?? '');
        $orderRow = DB::table('marketplace_orders')->where('marketplace_account_id', $account->id)->where('external_order_id', $orderId)->first();
        $customerId = $this->resolveCustomer($account, $buyer, $orderRow?->customer_id);
        $values = [
            'marketplace_account_id' => $account->id,
            'external_order_id' => $orderId,
            'pack_id' => array_key_exists('pack_id', $order) ? ($order['pack_id'] ?: null) : ($orderRow?->pack_id ?? null),
            'external_status' => $order['status'] ?? null,
            'sync_status' => 'RECEIVED',
            'customer_id' => $customerId,
            'external_buyer_id' => $buyerId ?: null,
            'buyer_nickname' => $buyer['nickname'] ?? null,
            'buyer_name' => trim(($buyer['first_name'] ?? '').' '.($buyer['last_name'] ?? '')) ?: null,
            'buyer_email' => $buyer['email'] ?? null,
            'buyer_phone' => $buyer['phone']['number'] ?? null,
            'total_amount' => (float) ($order['total_amount'] ?? 0),
            'currency' => $order['currency_id'] ?? 'MXN',
            'paid_at' => $order['payments'][0]['date_approved'] ?? null,
            'shipped_at' => $this->shippingTimestamp($order, 'shipped_at'),
            'delivered_at' => $this->shippingTimestamp($order, 'delivered_at'),
            'raw_payload' => json_encode($order, JSON_THROW_ON_ERROR),
            'last_synced_at' => now(),
            'updated_at' => now(),
        ];
        if ($orderRow) {
            DB::table('marketplace_orders')->where('id', $orderRow->id)->update($values);
            $localId = (int) $orderRow->id;
        } else {
            $localId = (int) DB::table('marketplace_orders')->insertGetId($values + ['created_at' => now()]);
        }
        DB::table('marketplace_order_items')->where('marketplace_order_id', $localId)->delete();
        $allMapped = true;
        foreach ($order['order_items'] ?? [] as $item) {
            $detail = $item['item'] ?? [];
            $externalItemId = (string) ($detail['id'] ?? '');
            $link = DB::table('marketplace_product_links')->where('marketplace_account_id', $account->id)->where('external_item_id', $externalItemId)->first();
            if (! $link && ! empty($detail['seller_sku'])) {
                $part = DB::table('parts')->where('code', (string) $detail['seller_sku'])->first();
                if ($part) {
                    $linkId = DB::table('marketplace_product_links')->insertGetId([
                        'marketplace_account_id' => $account->id,
                        'external_item_id' => $externalItemId,
                        'seller_sku' => $detail['seller_sku'],
                        'part_id' => $part->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $link = DB::table('marketplace_product_links')->where('id', $linkId)->first();
                }
            }
            $quantity = (float) ($item['quantity'] ?? 0);
            $unitPrice = (float) ($item['unit_price'] ?? 0);
            $allMapped = $allMapped && $link !== null && $link->alegra_item_id !== null;
            DB::table('marketplace_order_items')->insert([
                'marketplace_order_id' => $localId, 'external_item_id' => $externalItemId, 'seller_sku' => $detail['seller_sku'] ?? null,
                'title' => $detail['title'] ?? null, 'quantity' => $quantity, 'unit_price' => $unitPrice, 'total_amount' => $quantity * $unitPrice,
                'currency' => $order['currency_id'] ?? 'MXN', 'part_id' => $link->part_id ?? null, 'alegra_item_id' => $link->alegra_item_id ?? null,
                'raw_payload' => json_encode($item, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $salesOrderId = $orderRow?->sales_order_id;
        if (! $salesOrderId) {
            $salesOrderId = $this->ensureSalesOrder($localId, $customerId, $order);
        }
        $contactId = DB::table('marketplace_customer_links')->where('marketplace_account_id', $account->id)->where('customer_id', $customerId)->value('alegra_contact_id');
        $status = $contactId && $allMapped ? 'READY_FOR_INVOICE' : ($contactId ? 'WAITING_PRODUCT_MAPPING' : 'WAITING_ALEGRA_CONTACT');
        DB::table('marketplace_orders')->where('id', $localId)->update(['sales_order_id' => $salesOrderId, 'alegra_contact_id' => $contactId, 'sync_status' => $status, 'updated_at' => now()]);
        DB::table('marketplace_accounts')->where('id', $account->id)->update(['last_sync_at' => now(), 'updated_at' => now()]);
        $this->queueAlegraContact($account, $customerId, $localId);
        if ($contactId && $allMapped) {
            $this->queueAlegraInvoice($account, $localId, $contactId);
        }
        if ($values['delivered_at'] !== null) {
            $this->invoicePortal->createForDeliveredOrder($localId, \Illuminate\Support\Carbon::parse($values['delivered_at']));
        }

        return $localId;
    }

    private function shippingTimestamp(array $order, string $field): ?string
    {
        $shipping = $order['shipping'] ?? [];
        $status = strtolower((string) ($shipping['status'] ?? $shipping['tracking_status'] ?? ''));
        $dateField = $field === 'delivered_at' ? 'date_delivered' : 'date_shipped';
        $timestamp = $shipping[$field]
            ?? $shipping[$dateField]
            ?? $order[$field]
            ?? $order[$dateField]
            ?? null;
        if ($timestamp) {
            return (string) $timestamp;
        }

        if ($field === 'delivered_at' && in_array($status, ['delivered', 'delivered_ok', 'delivered_successfully'], true)) {
            return now()->toDateTimeString();
        }

        if ($field === 'shipped_at' && in_array($status, ['shipped', 'in_transit', 'out_for_delivery', 'delivered', 'delivered_ok', 'delivered_successfully'], true)) {
            return now()->toDateTimeString();
        }

        return null;
    }

    private function ensureSalesOrder(int $marketplaceOrderId, int $customerId, array $order): ?int
    {
        $items = DB::table('marketplace_order_items')->where('marketplace_order_id', $marketplaceOrderId)->get();
        if ($items->isEmpty() || $items->contains(fn (object $item): bool => $item->part_id === null)) {
            return null;
        }
        $externalId = (string) ($order['id'] ?? $marketplaceOrderId);
        $number = 'ML-'.Str::limit($externalId, 36, '');
        $salesOrder = DB::table('sales_orders')->where('number', $number)->first();
        if (! $salesOrder) {
            $salesOrderId = (int) DB::table('sales_orders')->insertGetId([
                'number' => $number,
                'customer_id' => $customerId,
                'status' => 'DRAFT',
                'priority' => 'NORMAL',
                'requested_at' => now()->toDateString(),
                'notes' => 'Orden importada de Mercado Libre '.$externalId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            $salesOrderId = (int) $salesOrder->id;
        }
        if (! DB::table('sales_order_lines')->where('sales_order_id', $salesOrderId)->exists()) {
            foreach ($items as $item) {
                $unit = DB::table('parts')->where('id', $item->part_id)->value('unit') ?: 'PZA';
                DB::table('sales_order_lines')->insert([
                    'sales_order_id' => $salesOrderId,
                    'part_id' => $item->part_id,
                    'ordered_quantity' => $item->quantity,
                    'unit' => $unit,
                    'status' => 'OPEN',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return $salesOrderId;
    }

    public function reconcileAlegraReferences(): void
    {
        $messages = DB::table('integration_messages')->where('status', 'ACKNOWLEDGED')->whereIn('message_type', ['ALEGRA_CONTACT_CREATE', 'ALEGRA_INVOICE_CREATE'])->whereNotNull('entity_type')->orderByDesc('id')->limit(500)->get();
        foreach ($messages as $message) {
            $response = json_decode((string) $message->response_excerpt, true);
            $externalId = $response['id'] ?? $response['data']['id'] ?? null;
            if (! $externalId) continue;
            if ($message->message_type === 'ALEGRA_CONTACT_CREATE') {
                $link = DB::table('marketplace_customer_links')->where('customer_id', (int) $message->entity_id)->first();
                if ($link) {
                    DB::table('marketplace_customer_links')->where('id', $link->id)->update(['alegra_contact_id' => (string) $externalId, 'updated_at' => now()]);
                    $this->queueReadyAlegraInvoices((int) $link->customer_id, (string) $externalId);
                }
            } else {
                DB::table('marketplace_orders')->where('id', (int) $message->entity_id)->update(['alegra_invoice_id' => (string) $externalId, 'alegra_invoice_status' => 'CREATED', 'sync_status' => 'INVOICED', 'updated_at' => now()]);
                DB::table('marketplace_invoice_requests')->where('marketplace_order_id', (int) $message->entity_id)->where('status', InvoicePortalService::SUBMITTED)->update(['status' => InvoicePortalService::INVOICED, 'updated_at' => now()]);
            }
        }
    }

    private function queueReadyAlegraInvoices(int $customerId, string $contactId): void
    {
        $orders = DB::table('marketplace_orders as o')
            ->join('marketplace_accounts as a', 'a.id', '=', 'o.marketplace_account_id')
            ->where('o.customer_id', $customerId)
            ->whereNull('o.alegra_invoice_id')
            ->get(['o.*', 'a.id as account_id']);
        foreach ($orders as $order) {
            $items = DB::table('marketplace_order_items')->where('marketplace_order_id', $order->id)->get();
            if ($items->isEmpty() || $items->contains(fn (object $item): bool => $item->alegra_item_id === null)) {
                continue;
            }
            $account = DB::table('marketplace_accounts')->where('id', $order->account_id)->first();
            if ($account) {
                $invoiceRequest = DB::table('marketplace_invoice_requests')
                    ->where('marketplace_order_id', $order->id)
                    ->where('status', InvoicePortalService::SUBMITTED)
                    ->latest('id')
                    ->first();
                $this->queueAlegraInvoice($account, (int) $order->id, $contactId, $invoiceRequest);
            }
        }
    }

    public function queueInvoiceForInvoiceRequest(object $invoiceRequest): void
    {
        $order = DB::table('marketplace_orders')->where('id', $invoiceRequest->marketplace_order_id)->first();
        if (! $order || $order->alegra_invoice_id) {
            return;
        }
        $contactId = $order->alegra_contact_id ?: DB::table('marketplace_customer_links')
            ->where('marketplace_account_id', $order->marketplace_account_id)
            ->where('customer_id', $order->customer_id)
            ->value('alegra_contact_id');
        if (! $contactId) {
            return;
        }
        $items = DB::table('marketplace_order_items')->where('marketplace_order_id', $order->id)->get();
        if ($items->isEmpty() || $items->contains(fn (object $item): bool => $item->alegra_item_id === null)) {
            return;
        }
        $account = DB::table('marketplace_accounts')->where('id', $order->marketplace_account_id)->first();
        if ($account) {
            $this->queueAlegraInvoice($account, (int) $order->id, (string) $contactId, $invoiceRequest);
        }
    }

    private function resolveCustomer(object $account, array $buyer, ?int $existing): int
    {
        if ($existing) return $existing;
        $externalId = (string) ($buyer['id'] ?? 'unknown');
        $linked = DB::table('marketplace_customer_links')->where('marketplace_account_id', $account->id)->where('external_customer_id', $externalId)->first();
        if ($linked) return (int) $linked->customer_id;
        $customerId = (int) DB::table('customers')->insertGetId([
            'code' => 'ML-'.$account->id.'-'.$externalId, 'name' => trim(($buyer['first_name'] ?? '').' '.($buyer['last_name'] ?? '')) ?: ($buyer['nickname'] ?? 'Comprador ML'),
            'customer_type' => 'ECOMMERCE', 'email' => $buyer['email'] ?? null, 'phone' => $buyer['phone']['number'] ?? null, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('marketplace_customer_links')->insert(['marketplace_account_id' => $account->id, 'external_customer_id' => $externalId, 'customer_id' => $customerId, 'created_at' => now(), 'updated_at' => now()]);

        return $customerId;
    }

    private function queueAlegraContact(object $account, int $customerId, int $orderId): void
    {
        $link = DB::table('marketplace_customer_links')->where('marketplace_account_id', $account->id)->where('customer_id', $customerId)->first();
        if (! $link || $link->alegra_contact_id) return;
        $endpoint = DB::table('integration_endpoints')->where('code', 'ALEGRA-CONTACTS')->where('active', true)->first();
        if (! $endpoint) return;
        $customer = DB::table('customers')->where('id', $customerId)->first();
        $payload = ['name' => $customer->name, 'email' => $customer->email, 'phone_primary' => $customer->phone, 'ignore_repeated' => true];
        app(IntegrationHubService::class)->registerMessage($endpoint->id, 'OUTBOUND', 'ALEGRA_CONTACT_CREATE', 'ML-CONTACT-'.$account->id.'-'.$customerId, array_filter($payload, fn ($v) => $v !== null && $v !== ''), (string) $orderId, 'customer', (string) $customerId, null);
    }

    private function queueAlegraInvoice(object $account, int $orderId, string $contactId, ?object $invoiceRequest = null): void
    {
        if (DB::table('marketplace_orders')->where('id', $orderId)->whereNotNull('alegra_invoice_id')->exists()) return;
        $endpoint = DB::table('integration_endpoints')->where('code', 'ALEGRA-INVOICES')->where('active', true)->first();
        if (! $endpoint) return;
        $order = DB::table('marketplace_orders')->where('id', $orderId)->first();
        $items = DB::table('marketplace_order_items')->where('marketplace_order_id', $orderId)->get();
        $observations = 'Orden Mercado Libre '.$order->external_order_id;
        if ($invoiceRequest) {
            $observations .= ' | RFC '.$invoiceRequest->rfc.' | CP '.$invoiceRequest->postal_code.' | CFDI '.$invoiceRequest->cfdi_use;
        }
        app(IntegrationHubService::class)->registerMessage($endpoint->id, 'OUTBOUND', 'ALEGRA_INVOICE_CREATE', 'ML-INVOICE-'.$account->id.'-'.$order->external_order_id, [
            'client_id' => $contactId, 'date' => now()->toDateString(), 'due_date' => now()->toDateString(), 'status' => 'open',
            'items' => $items->map(fn ($item) => ['id' => $item->alegra_item_id, 'price' => (float) $item->unit_price, 'quantity' => (float) $item->quantity, 'reference' => $item->seller_sku, 'description' => $item->title])->all(),
            'observations' => mb_substr($observations, 0, 500),
        ], $order->external_order_id, 'marketplace_order', (string) $orderId, null);
    }

    /** @return array{id: string|null, path: string} */
    private function sendInvoicePortalMessage(object $account, object $request): array
    {
        $payload = json_decode((string) $request->order_raw_payload, true) ?: [];
        $packId = (string) ($request->pack_id ?: ($payload['pack_id'] ?? ''));
        if ($packId === '') {
            throw new \RuntimeException('La orden no contiene pack_id para abrir la conversación posventa de Mercado Libre.');
        }
        if (empty($account->seller_id)) {
            throw new \RuntimeException('La cuenta de Mercado Libre no tiene seller_id.');
        }

        $basePath = '/messages/packs/'.rawurlencode($packId).'/sellers/'.rawurlencode((string) $account->seller_id);
        $conversation = $this->get($account, $basePath.'?tag=post_sale');
        $path = (string) data_get($conversation, 'conversation_status.path', $basePath);
        if (Str::startsWith($path, 'https://')) {
            $path = (string) (parse_url($path, PHP_URL_PATH) ?: $basePath);
        }
        if (! Str::startsWith($path, '/')) {
            $path = '/'.$path;
        }
        $agentId = (string) (config('services.mercadolibre.message_agent_ids.'.($account->site_id ?: 'MLM')) ?: ($request->external_buyer_id ?? ''));
        if ($agentId === '') {
            throw new \RuntimeException('No hay destinatario configurado para el mensaje de Mercado Libre.');
        }
        $text = mb_substr((string) $request->message_text, 0, 350);
        $query = Str::contains($path, '?') ? '&tag=post_sale' : '?tag=post_sale';
        $response = Http::acceptJson()->withToken($this->accessToken($account))->post(self::API.$path.$query, [
            'from' => ['user_id' => (string) $account->seller_id],
            'to' => ['user_id' => $agentId],
            'text' => $text,
        ]);
        if ($response->failed()) {
            throw new \RuntimeException('Mercado Libre rechazó el mensaje: '.mb_substr($response->body(), 0, 1000));
        }

        return ['id' => $response->json('id'), 'path' => $path];
    }

    private function accountForEvent(array $payload): ?object
    {
        $user = (string) ($payload['user_id'] ?? '');
        return DB::table('marketplace_accounts')->where('seller_id', $user)->where('active', true)->first() ?: DB::table('marketplace_accounts')->where('active', true)->first();
    }

    private function get(object $account, string $path): array
    {
        $token = $this->accessToken($account);
        $response = Http::acceptJson()->withToken($token)->get(self::API.$path);
        if ($response->failed()) throw new \RuntimeException('Mercado Libre API '.$response->status().': '.mb_substr($response->body(), 0, 500));
        return $response->json();
    }

    private function accessToken(object $account): string
    {
        if ($account->token_expires_at && now()->lt($account->token_expires_at) && $account->access_token) return decrypt($account->access_token);
        if (! $account->refresh_token) throw new \RuntimeException('La cuenta Mercado Libre requiere autorización.');
        $response = Http::asForm()->acceptJson()->post(self::API.'/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => config('services.mercadolibre.client_id'), 'client_secret' => config('services.mercadolibre.client_secret'), 'refresh_token' => decrypt($account->refresh_token)]);
        if ($response->failed()) throw new \RuntimeException('No se pudo renovar el token de Mercado Libre: '.mb_substr($response->body(), 0, 500));
        $token = $response->json();
        DB::table('marketplace_accounts')->where('id', $account->id)->update(['access_token' => encrypt($token['access_token']), 'refresh_token' => encrypt($token['refresh_token']), 'token_expires_at' => now()->addSeconds((int) ($token['expires_in'] ?? 10800)), 'status' => 'CONNECTED', 'last_error' => null, 'updated_at' => now()]);

        return $token['access_token'];
    }
}
