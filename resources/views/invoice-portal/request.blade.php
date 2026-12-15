<!doctype html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Solicita la factura de tu compra de Mercado Libre.">
    <title>Solicita tu factura · Insetti</title>
    <style>
        :root { color-scheme: dark; --ink: #111513; --panel: #18201b; --line: #344139; --muted: #a8b4aa; --orange: #ff8a00; --lime: #b7d334; --paper: #f5f2e9; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; background: var(--ink); color: var(--paper); font: 16px/1.5 Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; }
        .portal { display: grid; grid-template-columns: minmax(280px, .74fr) minmax(0, 1.26fr); min-height: 100vh; }
        .brand-panel { position: relative; overflow: hidden; padding: clamp(2rem, 6vw, 6rem); background: radial-gradient(circle at 15% 18%, #314d31 0 1px, transparent 1.5px) 0 0/24px 24px, linear-gradient(150deg, #202d24, #101511 62%); display: flex; flex-direction: column; justify-content: space-between; }
        .brand-panel::after { content: ""; position: absolute; width: 38vw; height: 38vw; min-width: 300px; min-height: 300px; border: 1px solid #b7d33455; border-radius: 50%; right: -22vw; bottom: -14vw; box-shadow: 0 0 0 38px #b7d33410, 0 0 0 76px #b7d33408; }
        .logo { width: min(220px, 70%); height: auto; object-fit: contain; object-position: left center; filter: drop-shadow(0 10px 18px #0008); }
        .eyebrow { margin: 0 0 1rem; color: var(--lime); font-size: .74rem; font-weight: 800; letter-spacing: .16em; text-transform: uppercase; }
        h1 { max-width: 12ch; margin: 0; font-size: clamp(2.8rem, 6vw, 5.8rem); line-height: .94; letter-spacing: -.07em; }
        .brand-copy { position: relative; z-index: 1; }
        .brand-note { max-width: 32ch; margin: 1.5rem 0 0; color: var(--muted); }
        .order-stamp { position: relative; z-index: 1; width: fit-content; padding: .8rem 1rem; border: 1px solid #ffffff2b; background: #ffffff08; color: var(--muted); font-size: .82rem; }
        .order-stamp strong { display: block; color: var(--paper); font-size: 1rem; letter-spacing: .03em; }
        .form-panel { padding: clamp(1.5rem, 5vw, 5rem); background: var(--paper); color: var(--ink); }
        .form-shell { max-width: 700px; margin: 0 auto; }
        .form-header { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; margin-bottom: 2.25rem; }
        .form-header h2 { margin: 0; font-size: clamp(1.7rem, 3vw, 2.6rem); line-height: 1; letter-spacing: -.05em; }
        .deadline { min-width: 150px; padding: .75rem .9rem; border-left: 3px solid var(--orange); background: #fffaf0; color: #5c4a2d; font-size: .78rem; }
        .deadline strong { display: block; color: var(--ink); font-size: .95rem; }
        .section-label { margin: 2rem 0 .8rem; color: #627065; font-size: .75rem; font-weight: 800; letter-spacing: .13em; text-transform: uppercase; }
        .grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; }
        label { display: grid; gap: .35rem; color: #334037; font-size: .84rem; font-weight: 700; }
        .full { grid-column: 1 / -1; }
        input, select, textarea { width: 100%; border: 1px solid #cdd4c9; border-radius: 0; background: #fff; color: var(--ink); padding: .85rem .9rem; font: inherit; outline: none; }
        input:focus, select:focus, textarea:focus { border-color: var(--orange); box-shadow: 0 0 0 3px #ff8a0026; }
        textarea { min-height: 90px; resize: vertical; }
        .hint { margin: .35rem 0 0; color: #708073; font-size: .78rem; font-weight: 400; }
        .error-list { margin: 0 0 1.25rem; padding: .85rem 1rem; border-left: 3px solid #c7432b; background: #fff0ed; color: #812817; }
        .button { display: inline-flex; align-items: center; justify-content: center; gap: .55rem; width: 100%; margin-top: 1.6rem; border: 0; background: var(--ink); color: #fff; padding: 1rem 1.2rem; cursor: pointer; font: inherit; font-weight: 800; letter-spacing: .02em; transition: transform .2s ease, background .2s ease; }
        .button:hover { background: #2e4936; transform: translateY(-2px); }
        .privacy { margin: 1rem 0 0; color: #738076; font-size: .76rem; text-align: center; }
        .expired { max-width: 520px; margin: 7vh auto; padding: clamp(1.5rem, 5vw, 3rem); border: 1px solid #d8dfd5; background: #fff; }
        .expired h2 { margin: 0 0 .7rem; font-size: 2rem; letter-spacing: -.05em; }
        .expired p { color: #637067; }
        @media (max-width: 780px) { .portal { grid-template-columns: 1fr; } .brand-panel { min-height: 410px; padding: 2rem; } .form-panel { padding: 2rem 1.2rem 3rem; } .form-header { display: block; } .deadline { margin-top: 1rem; } }
        @media (max-width: 500px) { .grid { grid-template-columns: 1fr; } .full { grid-column: auto; } }
    </style>
</head>
<body>
@if (in_array($request->status, ['EXPIRED', 'SUBMITTED', 'INVOICED'], true))
    <main class="expired">
        <img class="logo" src="{{ asset('images/insetti-logo.png') }}" alt="Insetti" style="width: 160px; background: #111513; padding: 10px; margin-bottom: 2rem;">
        @if ($request->status === 'SUBMITTED' || $request->status === 'INVOICED')
            <p class="eyebrow">Solicitud recibida</p>
            <h2>Tenemos tus datos fiscales.</h2>
            <p>La solicitud de factura para la orden <strong>{{ $orderId }}</strong> quedó registrada. Te enviaremos el comprobante al correo indicado cuando esté listo.</p>
        @else
            <p class="eyebrow">Enlace vencido</p>
            <h2>La ventana de 72 horas terminó.</h2>
            <p>El enlace de factura para la orden <strong>{{ $orderId }}</strong> ya no está disponible. Escríbenos por el canal de atención de tu compra para solicitar una nueva activación.</p>
        @endif
    </main>
@else
    <main class="portal">
        <section class="brand-panel">
            <img class="logo" src="{{ asset('images/insetti-logo.png') }}" alt="Insetti, nutrición sostenible">
            <div class="brand-copy">
                <p class="eyebrow">Portal de facturación</p>
                <h1>Tu compra, en regla.</h1>
                <p class="brand-note">Completa tus datos fiscales y prepararemos la factura de tu pedido de Mercado Libre.</p>
            </div>
            <div class="order-stamp">ORDEN DE MERCADO LIBRE<strong>{{ $orderId }}</strong></div>
        </section>
        <section class="form-panel">
            <div class="form-shell">
                <div class="form-header">
                    <div><p class="eyebrow" style="color:#e66c00">Paso único</p><h2>Solicita tu factura</h2></div>
                    <div class="deadline">Disponible hasta<strong>{{ $expiresAt->isoFormat('D MMM YYYY, HH:mm') }}</strong></div>
                </div>
                @if ($errors->any())
                    <div class="error-list"><strong>Revisa estos datos:</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                <form method="POST" action="{{ route('invoice.portal.submit', ['orderId' => $orderId, 'token' => $token]) }}">
                    @csrf
                    <p class="section-label">Datos fiscales</p>
                    <div class="grid">
                        <label>RFC<input name="rfc" value="{{ old('rfc') }}" maxlength="13" autocomplete="off" required placeholder="XAXX010101000"></label>
                        <label>Razón social<input name="legal_name" value="{{ old('legal_name') }}" required placeholder="Nombre fiscal exacto"></label>
                        <label>Régimen fiscal<select name="tax_regime" required><option value="">Selecciona</option><option value="601">601 · General de Ley PM</option><option value="603">603 · Personas Morales</option><option value="605">605 · Sueldos y salarios</option><option value="612">612 · Personas Físicas</option><option value="616">616 · Sin obligaciones fiscales</option><option value="621">621 · Incorporación fiscal</option><option value="626">626 · RESICO</option></select></label>
                        <label>Código postal fiscal<input name="postal_code" value="{{ old('postal_code') }}" inputmode="numeric" maxlength="5" required placeholder="00000"></label>
                        <label>Uso de CFDI<select name="cfdi_use" required><option value="">Selecciona</option><option value="G01">G01 · Adquisición de mercancías</option><option value="G03">G03 · Gastos en general</option><option value="S01">S01 · Sin efectos fiscales</option><option value="CP01">CP01 · Pagos</option></select></label>
                        <label>Correo para recibirla<input type="email" name="fiscal_email" value="{{ old('fiscal_email', $request->buyer_email) }}" required placeholder="tu@correo.com"></label>
                        <label>Teléfono <span class="hint">Opcional</span><input name="fiscal_phone" value="{{ old('fiscal_phone') }}" inputmode="tel" placeholder="10 dígitos"></label>
                        <label class="full">Notas <span class="hint">Opcional</span><textarea name="notes" placeholder="Alguna indicación para tu factura">{{ old('notes') }}</textarea></label>
                    </div>
                    <button class="button" type="submit">Enviar datos para facturar ↗</button>
                    <p class="privacy">Tu solicitud queda vinculada únicamente a la orden {{ $orderId }} y a este enlace temporal.</p>
                </form>
            </div>
        </section>
    </main>
@endif
</body>
</html>
