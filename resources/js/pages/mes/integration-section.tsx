import { type FormEvent, type ReactNode, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import {
    Activity,
    Cable,
    CircleCheck,
    Landmark,
    ListRestart,
    MessageSquareMore,
    Plus,
    RefreshCw,
    Send,
    ShieldAlert,
    Power,
    Link2,
    PackageCheck,
    ShoppingBag,
    RotateCcw,
} from 'lucide-react';
import { MesRecordDialog } from '@/components/mes-record-dialog';

type Item = Record<string, unknown>;
type Dialog = 'endpoint' | 'outbound' | 'inbound' | 'reconcile' | null;

const value = (input: unknown, fallback = '—'): string => {
    if (input === null || input === undefined || input === '') return fallback;
    if (
        typeof input === 'string' ||
        typeof input === 'number' ||
        typeof input === 'boolean'
    ) {
        return String(input);
    }
    return JSON.stringify(input);
};
const date = (input: unknown) =>
    input ? new Date(value(input)).toLocaleString('es-MX') : '—';
const statusLabel = (input: unknown) =>
    ({
        UNCHECKED: 'SIN VERIFICAR',
        HEALTHY: 'SALUDABLE',
        DEGRADED: 'DEGRADADO',
        PENDING_CONFIGURATION: 'POR CONFIGURAR',
        INACTIVE: 'INACTIVO',
        ACTIVE: 'ACTIVO',
        PENDING: 'PENDIENTE',
        PROCESSING: 'PROCESANDO',
        ACKNOWLEDGED: 'RECONOCIDO',
        FAILED: 'FALLIDO',
        QUARANTINED: 'CUARENTENA',
        BALANCED: 'CONCILIADO',
        DISCREPANCY: 'CON DIFERENCIA',
        INBOUND: 'ENTRADA',
        OUTBOUND: 'SALIDA',
        BIDIRECTIONAL: 'BIDIRECCIONAL',
        CONNECTED: 'CONECTADO',
        RECEIVED: 'RECIBIDO',
        PROCESSED: 'PROCESADO',
        READY_FOR_INVOICE: 'LISTO PARA FACTURAR',
        WAITING_PRODUCT_MAPPING: 'ESPERANDO MAPEO',
        WAITING_ALEGRA_CONTACT: 'ESPERANDO CONTACTO ALEGRA',
        INVOICED: 'FACTURADO',
        OPEN: 'ABIERTO',
        SUBMITTED: 'DATOS RECIBIDOS',
        EXPIRED: 'VENCIDO',
    })[value(input)] ?? value(input);

function Status({ children }: { children: unknown }) {
    const raw = value(children);
    return (
        <span
            className={`status-pill status-${raw.toLowerCase().replaceAll('_', '-')}`}
        >
            {statusLabel(raw)}
        </span>
    );
}

function Metric({
    icon: Icon,
    label,
    metric,
    detail,
}: {
    icon: typeof Cable;
    label: string;
    metric: string;
    detail: string;
}) {
    return (
        <article className="phase-metric">
            <Icon />
            <span>{label}</span>
            <strong>{metric}</strong>
            <small>{detail}</small>
        </article>
    );
}

function Card({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="mes-card">
            <header>
                <h2>{title}</h2>
            </header>
            {children}
        </section>
    );
}

function Table({ headers, rows }: { headers: string[]; rows: ReactNode[][] }) {
    return (
        <div className="table-shell">
            <table>
                <thead>
                    <tr>
                        {headers.map((header) => (
                            <th key={header}>{header}</th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row, rowIndex) => (
                        <tr key={rowIndex}>
                            {row.map((cell, cellIndex) => (
                                <td
                                    className={
                                        cellIndex === 0 ? 'code-cell' : ''
                                    }
                                    key={cellIndex}
                                >
                                    {cell}
                                </td>
                            ))}
                        </tr>
                    ))}
                    {rows.length === 0 && (
                        <tr>
                            <td colSpan={headers.length}>
                                <div className="empty-state">
                                    Sin registros.
                                </div>
                            </td>
                        </tr>
                    )}
                </tbody>
            </table>
        </div>
    );
}

function ErrorMessage({ errors }: { errors: Record<string, string> }) {
    const first = Object.values(errors)[0];
    return first ? <p className="form-error">{first}</p> : null;
}

function ProductMappingRow({
    link,
    parts,
    canAdmin,
}: {
    link: Item;
    parts: Array<{ id: number; code: string; description: string }>;
    canAdmin: boolean;
}) {
    const form = useForm({
        part_id: value(link.part_id, ''),
        alegra_item_id: value(link.alegra_item_id, ''),
    });
    return (
        <tr>
            <td className="code-cell">{value(link.external_item_id)}</td>
            <td>{value(link.seller_sku)}</td>
            <td>
                {canAdmin ? (
                    <select
                        value={form.data.part_id}
                        onChange={(event) =>
                            form.setData('part_id', event.target.value)
                        }
                    >
                        <option value="">Sin asignar</option>
                        {parts.map((part) => (
                            <option key={part.id} value={part.id}>
                                {part.code} — {part.description}
                            </option>
                        ))}
                    </select>
                ) : (
                    value(link.part_code, 'Sin asignar')
                )}
            </td>
            <td>
                {canAdmin ? (
                    <input
                        value={form.data.alegra_item_id}
                        onChange={(event) =>
                            form.setData('alegra_item_id', event.target.value)
                        }
                        placeholder="ID de ítem en Alegra"
                    />
                ) : (
                    value(link.alegra_item_id, 'Sin asignar')
                )}
            </td>
            <td>
                {canAdmin && (
                    <button
                        className="table-action"
                        disabled={form.processing}
                        onClick={() =>
                            form.patch(
                                `/mes/mercadolibre/products/${value(link.id)}`,
                                { preserveScroll: true },
                            )
                        }
                        type="button"
                    >
                        <PackageCheck /> Guardar
                    </button>
                )}
            </td>
        </tr>
    );
}

function MarketplacePanel({
    accounts,
    orders,
    invoiceRequests,
    webhooks,
    productLinks,
    parts,
    summary,
    canAdmin,
}: {
    accounts: Item[];
    orders: Item[];
    invoiceRequests: Item[];
    webhooks: Item[];
    productLinks: Item[];
    parts: Array<{ id: number; code: string; description: string }>;
    summary: Item;
    canAdmin: boolean;
}) {
    const configured = accounts.length > 0;
    return (
        <div className="stack-xl">
            <div className="info-callout">
                <ShoppingBag />
                <div>
                    <b>Mercado Libre → Alegra → InsectMES</b>
                    <p>
                        Las notificaciones se reciben rápidamente, se ponen en
                        cola y el proceso consulta la orden completa antes de
                        crear cliente, orden interna y factura en Alegra.
                    </p>
                </div>
            </div>
            <div className="phase-metrics">
                <Metric icon={ShoppingBag} label="Órdenes ML" metric={value(summary.orders, '0')} detail="Últimas 100 sincronizadas" />
                <Metric icon={CircleCheck} label="Conectadas" metric={value(summary.connectedAccounts, '0')} detail="Cuentas autorizadas" />
                <Metric icon={PackageCheck} label="Listas para facturar" metric={value(summary.readyForInvoice, '0')} detail="Cliente y producto resueltos" />
                <Metric icon={ShieldAlert} label="Esperando mapeo" metric={value(summary.waitingMapping, '0')} detail="Requieren revisión" />
            </div>
            <div className="record-actions">
                {canAdmin && (
                    <>
                        <a className="primary-button" href="/integrations/mercadolibre/oauth/redirect">
                            <Link2 /> {configured ? 'Reautorizar Mercado Libre' : 'Conectar Mercado Libre'}
                        </a>
                        <button
                            className="secondary-button"
                            onClick={() => router.post('/mes/mercadolibre/process', { limit: 100 }, { preserveScroll: true })}
                            type="button"
                        >
                            <RefreshCw /> Procesar notificaciones
                        </button>
                    </>
                )}
            </div>
            {!configured && (
                <p className="form-hint">
                    Primero configura ML_CLIENT_ID, ML_CLIENT_SECRET y la URL de retorno en el servidor.
                </p>
            )}
            <Card title="Cuentas de Mercado Libre">
                <Table
                    headers={['Cuenta', 'Vendedor', 'Sitio', 'Estado', 'Última sincronización', 'Último error']}
                    rows={accounts.map((account) => [
                        <div><b>{value(account.code)}</b><small>{value(account.name)}</small></div>,
                        value(account.seller_id),
                        value(account.site_id),
                        <Status>{account.status}</Status>,
                        date(account.last_sync_at),
                        value(account.last_error),
                    ])}
                />
            </Card>
            <Card title="Ventas recibidas y factura">
                <Table
                    headers={['Orden ML', 'Cliente', 'Total', 'Estado ML', 'Flujo InsectMES', 'Alegra', 'Sincronizada']}
                    rows={orders.map((order) => [
                        <div><b>{value(order.external_order_id)}</b><small>{value(order.account_code)}</small></div>,
                        <div>{value(order.customer_name, value(order.buyer_name, value(order.buyer_nickname)))}<small>{value(order.sales_order_number, 'Sin orden interna')}</small></div>,
                        `${value(order.total_amount, '0')} ${value(order.currency, 'MXN')}`,
                        <Status>{order.external_status}</Status>,
                        <Status>{order.sync_status}</Status>,
                        order.alegra_invoice_id ? <Status>INVOICED</Status> : value(order.last_error, 'Pendiente'),
                        date(order.last_synced_at),
                    ])}
                />
            </Card>
            <Card title="Portal de factura · ventanas de 72 horas">
                <Table
                    headers={['Orden ML', 'Comprador', 'Vence', 'Estado', 'Mensaje', 'Acción']}
                    rows={invoiceRequests.map((invoiceRequest) => [
                        <div><b>{value(invoiceRequest.external_order_id)}</b><small>{date(invoiceRequest.delivered_at)}</small></div>,
                        <div>{value(invoiceRequest.buyer_name, 'Sin nombre')}<small>{value(invoiceRequest.buyer_email)}</small></div>,
                        date(invoiceRequest.expires_at),
                        <Status>{invoiceRequest.status}</Status>,
                        <Status>{invoiceRequest.message_status}</Status>,
                        canAdmin && value(invoiceRequest.status) !== 'SUBMITTED' && value(invoiceRequest.status) !== 'INVOICED' ? (
                            <button className="table-action" onClick={() => router.post(`/mes/mercadolibre/invoice-requests/${value(invoiceRequest.id)}/reactivate`, {}, { preserveScroll: true })} type="button">
                                <RotateCcw /> Reactivar 72 h
                            </button>
                        ) : null,
                    ])}
                />
            </Card>
            <Card title="Mapeo de productos ML → InsectMES / Alegra">
                <div className="table-shell">
                    <table>
                        <thead>
                            <tr>
                                {['Ítem ML', 'SKU', 'Parte InsectMES', 'Ítem Alegra', 'Acción'].map((header) => <th key={header}>{header}</th>)}
                            </tr>
                        </thead>
                        <tbody>
                            {productLinks.map((link) => <ProductMappingRow key={value(link.id)} link={link} parts={parts} canAdmin={canAdmin} />)}
                            {productLinks.length === 0 && <tr><td colSpan={5}><div className="empty-state">Aún no hay productos recibidos desde Mercado Libre.</div></td></tr>}
                        </tbody>
                    </table>
                </div>
            </Card>
            <Card title="Notificaciones y errores">
                <Table
                    headers={['Evento', 'Tema', 'Recurso', 'Estado', 'Intentos', 'Error', 'Acción']}
                    rows={webhooks.map((event) => [
                        <div><b>{value(event.external_event_id).slice(0, 16)}…</b><small>{date(event.created_at)}</small></div>,
                        value(event.topic),
                        value(event.resource),
                        <Status>{event.status}</Status>,
                        value(event.attempts, '0'),
                        value(event.last_error),
                        canAdmin && value(event.status) === 'FAILED' ? (
                            <button className="table-action" onClick={() => router.patch(`/mes/mercadolibre/webhooks/${value(event.id)}/retry`, {}, { preserveScroll: true })} type="button">
                                <RefreshCw /> Reintentar
                            </button>
                        ) : null,
                    ])}
                />
            </Card>
        </div>
    );
}

export function IntegrationSection({
    data,
}: {
    data: {
        integrationEndpoints?: Item[];
        integrationMessages?: Item[];
        integrationAttempts?: Item[];
        integrationReconciliations?: Item[];
        activeIntegrationEndpoints?: Item[];
        integrationSummary?: Item;
        marketplaceAccounts?: Item[];
        marketplaceOrders?: Item[];
        invoiceRequests?: Item[];
        marketplaceWebhooks?: Item[];
        marketplaceProductLinks?: Item[];
        marketplaceParts?: Array<{ id: number; code: string; description: string }>;
        marketplaceSummary?: Item;
    };
}) {
    const permissions = usePage().props.auth.user?.permissions ?? [];
    const canWrite = permissions.includes('integrations.write');
    const canAdmin = permissions.includes('integrations.admin');
    const endpoints = data.integrationEndpoints ?? [];
    const messages = data.integrationMessages ?? [];
    const attempts = data.integrationAttempts ?? [];
    const reconciliations = data.integrationReconciliations ?? [];
    const activeEndpoints = data.activeIntegrationEndpoints ?? [];
    const summary = data.integrationSummary ?? {};
    const [dialog, setDialog] = useState<Dialog>(null);

    const endpointForm = useForm({
        code: '',
        name: '',
        system: 'ERP',
        direction: 'BIDIRECTIONAL',
        transport: 'LOCAL',
        connector_driver: 'GENERIC',
        base_url: '',
        auth_scheme: 'NONE',
        username_env_key: '',
        secret_env_key: '',
        active: true,
        timeout_seconds: '10',
        max_attempts: '5',
        retry_backoff_seconds: '60',
    });
    const messageForm = useForm({
        integration_endpoint_id: '',
        message_type: '',
        idempotency_key: '',
        correlation_id: '',
        entity_type: '',
        entity_id: '',
        payload_json: '{\n  "event": "production.completed"\n}',
    });
    const now = new Date();
    const start = new Date(now);
    start.setHours(0, 0, 0, 0);
    const reconcileForm = useForm({
        integration_endpoint_id: '',
        period_from: start.toISOString().slice(0, 16),
        period_to: now.toISOString().slice(0, 16),
        expected_count: '0',
        notes: '',
    });

    const close = (reset?: () => void) => {
        reset?.();
        setDialog(null);
    };
    const submitEndpoint = (event: FormEvent) => {
        event.preventDefault();
        endpointForm.post('/mes/integrations/endpoints', {
            preserveScroll: true,
            onSuccess: () => close(() => endpointForm.reset()),
        });
    };
    const submitMessage = (event: FormEvent) => {
        event.preventDefault();
        const path =
            dialog === 'inbound'
                ? '/mes/integrations/messages/inbound'
                : '/mes/integrations/messages/outbound';
        messageForm.post(path, {
            preserveScroll: true,
            onSuccess: () => close(() => messageForm.reset()),
        });
    };
    const submitReconciliation = (event: FormEvent) => {
        event.preventDefault();
        reconcileForm.post('/mes/integrations/reconciliations', {
            preserveScroll: true,
            onSuccess: () => close(() => reconcileForm.reset()),
        });
    };

    return (
        <div className="stack-xl">
            <div className="info-callout">
                <Cable />
                <div>
                    <b>Conectividad controlada, no simulada</b>
                    <p>
                        LOCAL y FILE permiten verificar el motor sin terceros.
                        HTTP solo se considera conectado cuando exista una URL,
                        una credencial por variable de entorno y evidencia de
                        reconocimientos reales.
                    </p>
                </div>
            </div>

            <div className="info-callout">
                <Landmark />
                <div>
                    <b>Alegra listo para configuración segura</b>
                    <p>
                        Hay contratos controlados para crear contactos y
                        facturas. Los endpoints permanecen inactivos hasta que
                        TI cargue correo y token en el servidor, valide el mapeo
                        contable y los active explícitamente.
                    </p>
                </div>
            </div>

            <MarketplacePanel
                accounts={data.marketplaceAccounts ?? []}
                orders={data.marketplaceOrders ?? []}
                invoiceRequests={data.invoiceRequests ?? []}
                webhooks={data.marketplaceWebhooks ?? []}
                productLinks={data.marketplaceProductLinks ?? []}
                parts={data.marketplaceParts ?? []}
                summary={data.marketplaceSummary ?? {}}
                canAdmin={canAdmin}
            />

            <div className="phase-metrics">
                <Metric
                    icon={Cable}
                    label="Endpoints activos"
                    metric={value(summary.activeEndpoints, '0')}
                    detail="Sistemas habilitados"
                />
                <Metric
                    icon={MessageSquareMore}
                    label="Pendientes"
                    metric={value(summary.pendingMessages, '0')}
                    detail="Incluye reintentos programados"
                />
                <Metric
                    icon={ShieldAlert}
                    label="En cuarentena"
                    metric={value(summary.quarantinedMessages, '0')}
                    detail="Requieren intervención de TI"
                />
                <Metric
                    icon={CircleCheck}
                    label="Reconocimiento"
                    metric={`${value(summary.successRate, '0')}%`}
                    detail="Sobre mensajes resueltos"
                />
            </div>

            {(canWrite || canAdmin) && (
                <div className="record-actions">
                    {canAdmin && (
                        <button
                            className="secondary-button"
                            onClick={() => setDialog('endpoint')}
                            type="button"
                        >
                            <Plus /> Endpoint
                        </button>
                    )}
                    {canWrite && (
                        <>
                            <button
                                className="secondary-button"
                                onClick={() => setDialog('inbound')}
                                type="button"
                            >
                                <MessageSquareMore /> Registrar entrada
                            </button>
                            <button
                                className="primary-button"
                                onClick={() => setDialog('outbound')}
                                type="button"
                            >
                                <Send /> Encolar salida
                            </button>
                        </>
                    )}
                    {canAdmin && (
                        <>
                            <button
                                className="secondary-button"
                                onClick={() =>
                                    router.post(
                                        '/mes/integrations/process',
                                        { limit: 50 },
                                        { preserveScroll: true },
                                    )
                                }
                                type="button"
                            >
                                <ListRestart /> Procesar cola
                            </button>
                            <button
                                className="secondary-button"
                                onClick={() => setDialog('reconcile')}
                                type="button"
                            >
                                <Activity /> Conciliar
                            </button>
                        </>
                    )}
                </div>
            )}

            <Card title="Endpoints y estado operativo">
                <Table
                    headers={[
                        'Código',
                        'Sistema',
                        'Conector',
                        'Dirección',
                        'Transporte',
                        'Destino / secreto',
                        'Salud',
                        'Disponibilidad',
                    ]}
                    rows={endpoints.map((endpoint) => [
                        <div>
                            <b>{value(endpoint.code)}</b>
                            <small>{value(endpoint.name)}</small>
                        </div>,
                        value(endpoint.system),
                        <div>
                            <b>{value(endpoint.connector_driver, 'GENERIC')}</b>
                            <small>{value(endpoint.auth_scheme, 'NONE')}</small>
                        </div>,
                        <Status>{endpoint.direction}</Status>,
                        value(endpoint.transport),
                        <div>
                            {value(endpoint.base_url)}
                            <small>
                                {endpoint.secret_env_key
                                    ? `ENV: ${value(endpoint.secret_env_key)}`
                                    : 'Sin secreto requerido'}
                            </small>
                        </div>,
                        <div>
                            <Status>{endpoint.health_status}</Status>
                            <small>{date(endpoint.last_health_at)}</small>
                        </div>,
                        <div>
                            <Status>
                                {endpoint.active ? 'ACTIVE' : 'INACTIVE'}
                            </Status>
                            <small>{value(endpoint.readiness_message)}</small>
                            {canAdmin && (
                                <button
                                    className="table-action"
                                    disabled={
                                        !endpoint.active &&
                                        endpoint.runtime_ready !== true
                                    }
                                    onClick={() =>
                                        router.patch(
                                            `/mes/integrations/endpoints/${value(endpoint.id)}/status`,
                                            { active: !endpoint.active },
                                            { preserveScroll: true },
                                        )
                                    }
                                    title={value(endpoint.readiness_message)}
                                    type="button"
                                >
                                    <Power />
                                    {endpoint.active ? 'Desactivar' : 'Activar'}
                                </button>
                            )}
                        </div>,
                    ])}
                />
            </Card>

            <Card title="Bandeja de mensajes">
                <Table
                    headers={[
                        'Mensaje',
                        'Endpoint / dirección',
                        'Tipo y entidad',
                        'Intentos',
                        'Estado',
                        'Acción',
                    ]}
                    rows={messages.map((message) => [
                        <div>
                            <b>{value(message.uuid).slice(0, 12)}…</b>
                            <small>{date(message.created_at)}</small>
                        </div>,
                        <div>
                            {value(message.endpoint_code)}
                            <small>{statusLabel(message.direction)}</small>
                        </div>,
                        <div>
                            {value(message.message_type)}
                            <small>
                                {value(message.entity_type)} #
                                {value(message.entity_id)}
                            </small>
                        </div>,
                        <div>
                            {value(message.attempt_count, '0')}
                            <small>{date(message.next_attempt_at)}</small>
                        </div>,
                        <div>
                            <Status>{message.status}</Status>
                            <small>{value(message.last_error)}</small>
                        </div>,
                        <div className="table-actions">
                            {canAdmin &&
                                message.direction === 'OUTBOUND' &&
                                ['PENDING', 'FAILED'].includes(
                                    value(message.status),
                                ) && (
                                    <button
                                        className="table-action"
                                        onClick={() =>
                                            router.post(
                                                `/mes/integrations/messages/${value(message.id)}/dispatch`,
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                        type="button"
                                    >
                                        Despachar
                                    </button>
                                )}
                            {canAdmin &&
                                ['FAILED', 'QUARANTINED'].includes(
                                    value(message.status),
                                ) && (
                                    <button
                                        className="table-action"
                                        onClick={() =>
                                            router.patch(
                                                `/mes/integrations/messages/${value(message.id)}/retry`,
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                        type="button"
                                    >
                                        <RefreshCw /> Reintentar
                                    </button>
                                )}
                        </div>,
                    ])}
                />
            </Card>

            <Card title="Intentos de entrega">
                <Table
                    headers={[
                        'Inicio',
                        'Endpoint',
                        'Intento',
                        'Duración',
                        'Respuesta',
                        'Estado',
                    ]}
                    rows={attempts.map((attempt) => [
                        date(attempt.started_at),
                        value(attempt.endpoint_code),
                        `#${value(attempt.attempt_number)}`,
                        `${value(attempt.duration_ms, '0')} ms`,
                        <div>
                            {value(attempt.response_code)}
                            <small>
                                {value(
                                    attempt.error ?? attempt.response_excerpt,
                                )}
                            </small>
                        </div>,
                        <Status>{attempt.status}</Status>,
                    ])}
                />
            </Card>

            <Card title="Conciliaciones">
                <Table
                    headers={[
                        'Periodo',
                        'Endpoint',
                        'Esperados / observados',
                        'Reconocidos',
                        'Fallidos',
                        'Estado',
                    ]}
                    rows={reconciliations.map((row) => [
                        <div>
                            {date(row.period_from)}
                            <small>hasta {date(row.period_to)}</small>
                        </div>,
                        value(row.endpoint_code),
                        `${value(row.expected_count)} / ${value(row.observed_count)}`,
                        value(row.acknowledged_count),
                        value(row.failed_count),
                        <Status>{row.status}</Status>,
                    ])}
                />
            </Card>

            <MesRecordDialog
                open={dialog === 'endpoint'}
                onOpenChange={(isOpen) => !isOpen && close()}
                title="Registrar endpoint"
                description="Configura el contrato técnico. Los secretos se referencian por variable de entorno."
            >
                <form className="mes-form" onSubmit={submitEndpoint}>
                    <div className="form-grid">
                        <label>
                            Código
                            <input
                                required
                                value={endpointForm.data.code}
                                onChange={(event) =>
                                    endpointForm.setData(
                                        'code',
                                        event.target.value.toUpperCase(),
                                    )
                                }
                                placeholder="ERP-PLEX"
                            />
                        </label>
                        <label>
                            Nombre
                            <input
                                required
                                value={endpointForm.data.name}
                                onChange={(event) =>
                                    endpointForm.setData(
                                        'name',
                                        event.target.value,
                                    )
                                }
                            />
                        </label>
                        <label>
                            Sistema
                            <input
                                required
                                value={endpointForm.data.system}
                                onChange={(event) =>
                                    endpointForm.setData(
                                        'system',
                                        event.target.value,
                                    )
                                }
                            />
                        </label>
                        <label>
                            Conector
                            <select
                                value={endpointForm.data.connector_driver}
                                onChange={(event) => {
                                    const driver = event.target.value;
                                    endpointForm.setData((current) => ({
                                        ...current,
                                        connector_driver: driver,
                                        system:
                                            driver === 'ALEGRA'
                                                ? 'Alegra'
                                                : current.system,
                                        direction:
                                            driver === 'ALEGRA'
                                                ? 'OUTBOUND'
                                                : current.direction,
                                        transport:
                                            driver === 'ALEGRA'
                                                ? 'HTTP'
                                                : current.transport,
                                        base_url:
                                            driver === 'ALEGRA'
                                                ? 'https://api.alegra.com/api/v1/contacts'
                                                : current.base_url,
                                        auth_scheme:
                                            driver === 'ALEGRA'
                                                ? 'BASIC_ENV'
                                                : 'NONE',
                                        username_env_key:
                                            driver === 'ALEGRA'
                                                ? 'ALEGRA_API_EMAIL'
                                                : '',
                                        secret_env_key:
                                            driver === 'ALEGRA'
                                                ? 'ALEGRA_API_TOKEN'
                                                : '',
                                        active:
                                            driver === 'ALEGRA'
                                                ? false
                                                : current.active,
                                    }));
                                }}
                            >
                                <option value="GENERIC">Genérico</option>
                                <option value="ALEGRA">Alegra</option>
                            </select>
                        </label>
                        <label>
                            Dirección
                            <select
                                value={endpointForm.data.direction}
                                onChange={(event) =>
                                    endpointForm.setData(
                                        'direction',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="INBOUND">Entrada</option>
                                <option value="OUTBOUND">Salida</option>
                                <option value="BIDIRECTIONAL">
                                    Bidireccional
                                </option>
                            </select>
                        </label>
                        <label>
                            Transporte
                            <select
                                value={endpointForm.data.transport}
                                onChange={(event) =>
                                    endpointForm.setData(
                                        'transport',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="LOCAL">Local de prueba</option>
                                <option value="FILE">Archivo controlado</option>
                                <option value="HTTP">HTTP/JSON</option>
                            </select>
                        </label>
                        <label>
                            URL HTTP
                            <input
                                type="url"
                                value={endpointForm.data.base_url}
                                onChange={(event) =>
                                    endpointForm.setData(
                                        'base_url',
                                        event.target.value,
                                    )
                                }
                                placeholder="https://erp.example/api/events"
                            />
                        </label>
                        <label>
                            Autenticación
                            <select
                                value={endpointForm.data.auth_scheme}
                                onChange={(event) =>
                                    endpointForm.setData(
                                        'auth_scheme',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="NONE">Sin autenticación</option>
                                <option value="BEARER">Token Bearer</option>
                                <option value="BASIC_ENV">
                                    Basic desde entorno
                                </option>
                            </select>
                        </label>
                        <label>
                            Variable del usuario/correo
                            <input
                                value={endpointForm.data.username_env_key}
                                onChange={(event) =>
                                    endpointForm.setData(
                                        'username_env_key',
                                        event.target.value.toUpperCase(),
                                    )
                                }
                                placeholder="ALEGRA_API_EMAIL"
                            />
                        </label>
                        <label>
                            Variable de entorno del secreto
                            <input
                                value={endpointForm.data.secret_env_key}
                                onChange={(event) =>
                                    endpointForm.setData(
                                        'secret_env_key',
                                        event.target.value.toUpperCase(),
                                    )
                                }
                                placeholder="PLEX_API_TOKEN"
                            />
                        </label>
                        <label className="checkbox-field">
                            <input
                                checked={endpointForm.data.active}
                                disabled={
                                    endpointForm.data.connector_driver ===
                                    'ALEGRA'
                                }
                                type="checkbox"
                                onChange={(event) =>
                                    endpointForm.setData(
                                        'active',
                                        event.target.checked,
                                    )
                                }
                            />
                            Activar al crear (Alegra inicia inactivo)
                        </label>
                        <label>
                            Timeout (segundos)
                            <input
                                required
                                type="number"
                                min="1"
                                max="120"
                                value={endpointForm.data.timeout_seconds}
                                onChange={(event) =>
                                    endpointForm.setData(
                                        'timeout_seconds',
                                        event.target.value,
                                    )
                                }
                            />
                        </label>
                        <label>
                            Intentos máximos
                            <input
                                required
                                type="number"
                                min="1"
                                max="20"
                                value={endpointForm.data.max_attempts}
                                onChange={(event) =>
                                    endpointForm.setData(
                                        'max_attempts',
                                        event.target.value,
                                    )
                                }
                            />
                        </label>
                        <label>
                            Espera inicial de reintento (s)
                            <input
                                required
                                type="number"
                                min="5"
                                value={endpointForm.data.retry_backoff_seconds}
                                onChange={(event) =>
                                    endpointForm.setData(
                                        'retry_backoff_seconds',
                                        event.target.value,
                                    )
                                }
                            />
                        </label>
                    </div>
                    <ErrorMessage errors={endpointForm.errors} />
                    <div className="form-actions">
                        <button
                            className="primary-button"
                            disabled={endpointForm.processing}
                        >
                            <Plus /> Crear endpoint
                        </button>
                    </div>
                </form>
            </MesRecordDialog>

            <MesRecordDialog
                open={dialog === 'outbound' || dialog === 'inbound'}
                onOpenChange={(isOpen) => !isOpen && close()}
                title={
                    dialog === 'inbound'
                        ? 'Registrar mensaje de entrada'
                        : 'Encolar mensaje de salida'
                }
                description="La combinación endpoint, dirección y clave de idempotencia evita duplicados."
            >
                <form className="mes-form" onSubmit={submitMessage}>
                    <label>
                        Endpoint
                        <select
                            required
                            value={messageForm.data.integration_endpoint_id}
                            onChange={(event) =>
                                messageForm.setData(
                                    'integration_endpoint_id',
                                    event.target.value,
                                )
                            }
                        >
                            <option value="">Selecciona…</option>
                            {activeEndpoints
                                .filter((endpoint) => {
                                    const direction = value(endpoint.direction);
                                    return (
                                        direction === 'BIDIRECTIONAL' ||
                                        direction ===
                                            (dialog === 'inbound'
                                                ? 'INBOUND'
                                                : 'OUTBOUND')
                                    );
                                })
                                .map((endpoint) => (
                                    <option
                                        key={value(endpoint.id)}
                                        value={value(endpoint.id)}
                                    >
                                        {value(endpoint.code)} ·{' '}
                                        {value(endpoint.transport)}
                                    </option>
                                ))}
                        </select>
                    </label>
                    <div className="form-grid">
                        <label>
                            Tipo de mensaje
                            <input
                                required
                                value={messageForm.data.message_type}
                                onChange={(event) =>
                                    messageForm.setData(
                                        'message_type',
                                        event.target.value,
                                    )
                                }
                                placeholder="production.completed"
                            />
                        </label>
                        <label>
                            Clave de idempotencia
                            <input
                                required
                                value={messageForm.data.idempotency_key}
                                onChange={(event) =>
                                    messageForm.setData(
                                        'idempotency_key',
                                        event.target.value,
                                    )
                                }
                            />
                        </label>
                        <label>
                            Correlación
                            <input
                                value={messageForm.data.correlation_id}
                                onChange={(event) =>
                                    messageForm.setData(
                                        'correlation_id',
                                        event.target.value,
                                    )
                                }
                            />
                        </label>
                        <label>
                            Entidad
                            <input
                                value={messageForm.data.entity_type}
                                onChange={(event) =>
                                    messageForm.setData(
                                        'entity_type',
                                        event.target.value,
                                    )
                                }
                                placeholder="production_order"
                            />
                        </label>
                        <label>
                            ID de entidad
                            <input
                                value={messageForm.data.entity_id}
                                onChange={(event) =>
                                    messageForm.setData(
                                        'entity_id',
                                        event.target.value,
                                    )
                                }
                            />
                        </label>
                    </div>
                    <label>
                        Payload JSON
                        <textarea
                            required
                            rows={9}
                            spellCheck={false}
                            value={messageForm.data.payload_json}
                            onChange={(event) =>
                                messageForm.setData(
                                    'payload_json',
                                    event.target.value,
                                )
                            }
                        />
                    </label>
                    <ErrorMessage errors={messageForm.errors} />
                    <div className="form-actions">
                        <button
                            className="primary-button"
                            disabled={messageForm.processing}
                        >
                            {dialog === 'inbound' ? (
                                <MessageSquareMore />
                            ) : (
                                <Send />
                            )}
                            Registrar mensaje
                        </button>
                    </div>
                </form>
            </MesRecordDialog>

            <MesRecordDialog
                open={dialog === 'reconcile'}
                onOpenChange={(isOpen) => !isOpen && close()}
                title="Conciliar mensajes"
                description="Compara el conteo esperado contra mensajes observados, reconocidos y fallidos."
            >
                <form className="mes-form" onSubmit={submitReconciliation}>
                    <label>
                        Endpoint
                        <select
                            required
                            value={reconcileForm.data.integration_endpoint_id}
                            onChange={(event) =>
                                reconcileForm.setData(
                                    'integration_endpoint_id',
                                    event.target.value,
                                )
                            }
                        >
                            <option value="">Selecciona…</option>
                            {activeEndpoints.map((endpoint) => (
                                <option
                                    key={value(endpoint.id)}
                                    value={value(endpoint.id)}
                                >
                                    {value(endpoint.code)} ·{' '}
                                    {value(endpoint.name)}
                                </option>
                            ))}
                        </select>
                    </label>
                    <div className="form-grid">
                        <label>
                            Desde
                            <input
                                required
                                type="datetime-local"
                                value={reconcileForm.data.period_from}
                                onChange={(event) =>
                                    reconcileForm.setData(
                                        'period_from',
                                        event.target.value,
                                    )
                                }
                            />
                        </label>
                        <label>
                            Hasta
                            <input
                                required
                                type="datetime-local"
                                value={reconcileForm.data.period_to}
                                onChange={(event) =>
                                    reconcileForm.setData(
                                        'period_to',
                                        event.target.value,
                                    )
                                }
                            />
                        </label>
                        <label>
                            Conteo esperado
                            <input
                                required
                                type="number"
                                min="0"
                                value={reconcileForm.data.expected_count}
                                onChange={(event) =>
                                    reconcileForm.setData(
                                        'expected_count',
                                        event.target.value,
                                    )
                                }
                            />
                        </label>
                    </div>
                    <label>
                        Notas
                        <textarea
                            value={reconcileForm.data.notes}
                            onChange={(event) =>
                                reconcileForm.setData(
                                    'notes',
                                    event.target.value,
                                )
                            }
                        />
                    </label>
                    <ErrorMessage errors={reconcileForm.errors} />
                    <div className="form-actions">
                        <button
                            className="primary-button"
                            disabled={reconcileForm.processing}
                        >
                            <Activity /> Generar conciliación
                        </button>
                    </div>
                </form>
            </MesRecordDialog>
        </div>
    );
}
