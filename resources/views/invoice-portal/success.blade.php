<!doctype html>
<html lang="es-MX">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Solicitud recibida · Insetti</title>
    <style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#111513;color:#f5f2e9;font:16px/1.5 system-ui,sans-serif}.box{width:min(560px,calc(100% - 2rem));padding:clamp(2rem,6vw,4rem);border:1px solid #b7d33455;background:#18201b}.logo{width:170px;margin-bottom:2rem;background:#111513;padding:.7rem}.eyebrow{color:#b7d334;font-size:.75rem;font-weight:800;letter-spacing:.15em;text-transform:uppercase}.box h1{font-size:clamp(2.2rem,6vw,4rem);line-height:.95;letter-spacing:-.07em;margin:.5rem 0 1rem}.box p{color:#a8b4aa}.order{display:inline-block;margin-top:1rem;padding:.65rem .8rem;border-left:3px solid #ff8a00;background:#ffffff0d}</style>
</head>
<body><main class="box"><img class="logo" src="{{ asset('images/insetti-logo.png') }}" alt="Insetti"><p class="eyebrow">Solicitud recibida</p><h1>Listo, ya tenemos tus datos.</h1><p>La factura de tu compra se preparará con la información enviada. Recibirás novedades en <strong>{{ $request->fiscal_email }}</strong>.</p><div class="order">Orden <strong>{{ $orderId }}</strong></div></main></body>
</html>
