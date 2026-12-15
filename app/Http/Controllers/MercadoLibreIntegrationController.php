<?php

namespace App\Http\Controllers;

use App\Services\MercadoLibreIntegrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class MercadoLibreIntegrationController extends Controller
{
    public function __construct(private readonly MercadoLibreIntegrationService $service) {}

    public function redirect(Request $request): RedirectResponse
    {
        return redirect()->away($this->service->authorizationUrl((int) $request->user()->id));
    }

    public function callback(Request $request): RedirectResponse
    {
        $this->service->completeAuthorization(
            (string) $request->query('code'),
            (string) $request->query('state'),
            $request->user()?->id,
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mercado Libre quedó autorizado y conectado.']);

        return redirect('/mes/integrations');
    }

    public function webhook(Request $request): JsonResponse
    {
        $payload = $request->json()->all();
        $eventId = (string) ($payload['_id'] ?? hash('sha256', $request->getContent()));
        $accountId = DB::table('marketplace_accounts')->where('seller_id', (string) ($payload['user_id'] ?? ''))->value('id');
        DB::table('marketplace_webhook_events')->updateOrInsert(
            ['external_event_id' => $eventId],
            ['marketplace_account_id' => $accountId, 'external_event_id' => $eventId, 'topic' => (string) ($payload['topic'] ?? 'unknown'), 'resource' => (string) ($payload['resource'] ?? ''), 'external_user_id' => (string) ($payload['user_id'] ?? ''), 'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'updated_at' => now(), 'created_at' => now()],
        );

        return response()->json(['received' => true], 200);
    }

    public function retryWebhook(Request $request, int $event): RedirectResponse
    {
        DB::table('marketplace_webhook_events')->where('id', $event)->update(['status' => 'RECEIVED', 'last_error' => null, 'updated_at' => now()]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'La notificación quedó lista para reprocesarse.']);

        return back();
    }

    public function process(Request $request): RedirectResponse
    {
        $summary = $this->service->processPendingWebhooks((int) $request->integer('limit', 50));
        Inertia::flash('toast', ['type' => 'success', 'message' => "Mercado Libre procesó {$summary['processed']} eventos; {$summary['failed']} fallidos."]);

        return back();
    }

    public function updateProduct(Request $request, int $link): RedirectResponse
    {
        $data = $request->validate([
            'part_id' => ['nullable', 'integer', 'exists:parts,id'],
            'alegra_item_id' => ['nullable', 'string', 'max:80'],
        ]);
        DB::table('marketplace_product_links')->where('id', $link)->update([
            'part_id' => $data['part_id'] ?? null,
            'alegra_item_id' => $data['alegra_item_id'] ?? null,
            'updated_at' => now(),
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mapeo de producto actualizado.']);

        return back();
    }
}
