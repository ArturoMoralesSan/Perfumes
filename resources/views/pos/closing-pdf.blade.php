@php
    $money = fn ($v) => '$'.number_format((float) $v, 2);
    $signed = fn ($v) => ($v < 0 ? '-' : '').$money(abs((float) $v));
    $c = $closing;
    $diff = (float) $c->difference;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Cierre {{ $c->closing_date->format('d/m/Y') }}</title>
    <style>
        @page { margin: 14mm 12mm 16mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1f2937; }
        h1 { font-size: 17px; margin: 0; }
        h2 { font-size: 12px; margin: 14px 0 5px; padding-bottom: 3px; border-bottom: 2px solid #1f2937; }
        table { width: 100%; border-collapse: collapse; }
        .head td, .cols > tbody > tr > td { vertical-align: top; }
        .muted { color: #6b7280; }
        .r, .tbl th.r { text-align: right; }
        .c, .tbl th.c { text-align: center; }
        .tbl th { background: #f3f4f6; text-align: left; font-size: 9px; text-transform: uppercase; padding: 4px 5px; border-bottom: 1px solid #d1d5db; }
        .tbl td { padding: 3px 5px; border-bottom: 1px solid #e5e7eb; }
        .tbl tr.sum td { font-weight: bold; border-top: 1px solid #1f2937; border-bottom: 0; }
        .kpi td { border: 1px solid #d1d5db; padding: 6px 8px; width: 16.6%; }
        .kpi .v { font-size: 13px; font-weight: bold; }
        .arqueo td { padding: 3px 5px; border-bottom: 1px solid #e5e7eb; }
        .arqueo tr.big td { font-size: 12px; font-weight: bold; border-bottom: 0; border-top: 2px solid #1f2937; }
        .notes td { border-bottom: 0; vertical-align: top; }
        .notes tr { page-break-inside: avoid; }
        .notes tr.note td { border-top: 1px solid #9ca3af; }
        h3 { font-size: 11px; margin: 12px 0 4px; }
        .arqueo tr.sub td { font-weight: bold; border-top: 1px solid #1f2937; }
        .ok { color: #15803d; } .bad { color: #b91c1c; } .warn { color: #b45309; }
        .alert { border: 1px solid #b45309; color: #b45309; padding: 5px 8px; margin-top: 8px; }
        .sign td { padding-top: 40px; text-align: center; width: 50%; }
        .sign span { display: inline-block; border-top: 1px solid #1f2937; width: 70%; padding-top: 3px; }
        .footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 8px; color: #6b7280; }
    </style>
</head>
<body>
    <div class="footer">{{ $appName }} · Cierre {{ $c->branch?->name }} {{ $c->closing_date->format('d/m/Y') }} · Generado {{ now()->format('d/m/Y H:i') }}</div>

    <table class="head">
        <tr>
            @include('pos.partials.pdf-logo')
            <td>
                <h1>Cierre del día</h1>
                <div>{{ $appName }} · {{ $c->branch?->name }}</div>
            </td>
            <td class="r">
                <div style="font-size: 13px"><strong>{{ $c->closing_date->format('d/m/Y') }}</strong></div>
                <div>Cerrado por {{ $c->closedBy?->name }}</div>
                <div class="muted">{{ $c->created_at?->format('d/m/Y H:i') }}</div>
            </td>
        </tr>
    </table>

    @if (abs($currentTotal - (float) $c->total_sales) > 0.009)
        <div class="alert">Después del cierre se aprobaron cancelaciones: el total actual del día es {{ $money($currentTotal) }} (al cierre: {{ $money($c->total_sales) }}).</div>
    @endif

    @if (abs($currentExpenses - (float) $c->expenses_total) > 0.009)
        <div class="alert">Después del cierre se cancelaron gastos: el total actual de gastos del día es {{ $money($currentExpenses) }} (al cierre: {{ $money($c->expenses_total) }}).</div>
    @endif

    <table class="kpi" style="margin-top: 10px">
        <tr>
            <td><div class="muted">Total vendido</div><div class="v">{{ $money($c->total_sales) }}</div><div class="muted">{{ $c->sales_count }} ventas · {{ $c->items_count }} piezas</div></td>
            <td><div class="muted">Efectivo</div><div class="v">{{ $money($c->cash_total) }}</div></td>
            <td><div class="muted">Tarjeta</div><div class="v">{{ $money($c->card_total) }}</div></td>
            <td><div class="muted">Transferencia</div><div class="v">{{ $money($c->transfer_total) }}</div></td>
            <td><div class="muted">Gastos</div><div class="v">{{ $money($c->expenses_total) }}</div><div class="muted">Total: {{ $signed($c->total_sales - $c->expenses_total) }}</div></td>
            <td><div class="muted">Canceladas</div><div class="v">{{ $c->cancelled_count }}</div></td>
        </tr>
    </table>

    <table class="cols">
        <tr>
            <td style="width: 48%; padding-right: 2%">
                <h2>Cuadre de ventas</h2>
                <table class="arqueo">
                    @if ((float) $c->total_discount > 0)
                        <tr><td>Ventas antes de descuento</td><td class="r">{{ $money($c->total_sales + $c->total_discount) }}</td></tr>
                        <tr><td>Descuentos</td><td class="r">-{{ $money($c->total_discount) }}</td></tr>
                    @endif
                    @foreach ($c->payment_totals ?? [] as $p)
                        <tr><td>{{ $p['name'] }} <span class="muted">({{ $p['count'] }} {{ $p['count'] === 1 ? 'pago' : 'pagos' }})</span></td><td class="r">{{ $money($p['total']) }}</td></tr>
                    @endforeach
                    <tr class="sub"><td>Total vendido</td><td class="r">{{ $money($c->total_sales) }}</td></tr>
                    <tr><td>Gastos</td><td class="r">-{{ $money($c->expenses_total) }}</td></tr>
                    <tr class="big"><td>Ventas menos gastos</td><td class="r">{{ $signed($c->total_sales - $c->expenses_total) }}</td></tr>
                </table>
            </td>
            <td style="width: 50%">
                <h2>Cuadre de caja (efectivo)</h2>
                <table class="arqueo">
                    <tr><td>Fondo inicial</td><td class="r">{{ $money($c->opening_cash) }}</td></tr>
                    <tr><td>+ Ventas en efectivo</td><td class="r">{{ $money($c->cash_total) }}</td></tr>
                    <tr><td>− Gastos</td><td class="r">-{{ $money($c->expenses_total) }}</td></tr>
                    <tr class="sub"><td>Efectivo esperado</td><td class="r">{{ $signed($c->cash_expected) }}</td></tr>
                    <tr><td>Efectivo contado</td><td class="r">{{ $money($c->cash_counted) }}</td></tr>
                    <tr class="big">
                        <td>Diferencia</td>
                        <td class="r {{ $diff == 0 ? 'ok' : ($diff < 0 ? 'bad' : 'warn') }}">
                            {{ $diff == 0 ? 'Cuadra' : ($diff < 0 ? 'Faltante' : 'Sobrante') }} {{ $money(abs($diff)) }}
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
    @if ($c->notes)
        <p><strong>Notas:</strong> {{ $c->notes }}</p>
    @endif

    <h2>Por vendedor</h2>
    <table class="tbl">
        <thead><tr><th>Vendedor</th><th class="c">Ventas</th><th class="c">Piezas</th><th class="r">Total</th></tr></thead>
        <tbody>
            @forelse ($c->seller_totals ?? [] as $s)
                <tr><td>{{ $s['name'] }}</td><td class="c">{{ $s['sales_count'] }}</td><td class="c">{{ $s['items_count'] }}</td><td class="r">{{ $money($s['total']) }}</td></tr>
            @empty
                <tr><td colspan="4" class="c muted">Sin ventas.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Notas por vendedor</h2>
    @if ($sellers->isEmpty())
        <p class="muted">Sin ventas.</p>
    @endif
    @include('pos.partials.seller-notes')

    <h2>Gastos del día</h2>
    <table class="tbl">
        <thead><tr><th>Tipo</th><th>Pagado a</th><th>Registró</th><th class="r">Monto</th></tr></thead>
        <tbody>
            @forelse ($expenses as $e)
                <tr><td>{{ $e['type'] }}</td><td>{{ $e['person_name'] }}</td><td>{{ $e['user'] ?? '—' }}</td><td class="r">{{ $money($e['amount']) }}</td></tr>
            @empty
                <tr><td colspan="4" class="c muted">Sin gastos.</td></tr>
            @endforelse
            @if ($expenses)
                <tr class="sum"><td colspan="3">Total de gastos</td><td class="r">{{ $money($currentExpenses) }}</td></tr>
            @endif
        </tbody>
    </table>

    @if ($cancelled->isNotEmpty())
        <h2>Notas canceladas (no suman)</h2>
        <table class="tbl">
            <thead><tr><th>Nota</th><th>Hora</th><th>Vendedor</th><th class="r">Total</th></tr></thead>
            <tbody>
                @foreach ($cancelled as $s)
                    <tr><td>{{ $s->folio }}</td><td>{{ $s->sold_at?->format('H:i') }}</td><td>{{ $s->seller?->name ?? 'Sin vendedor' }}</td><td class="r">{{ $money($s->total) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Productos vendidos</h2>
    <table class="tbl">
        <thead><tr><th>Producto</th><th class="c">Cantidad</th><th class="r">Importe</th></tr></thead>
        <tbody>
            @forelse ($products as $p)
                <tr><td>{{ $p['name'] }}</td><td class="c">{{ $p['quantity'] }}{{ ($p['unit'] ?? null) === 'g' ? ' g' : '' }}</td><td class="r">{{ $money($p['total']) }}</td></tr>
            @empty
                <tr><td colspan="3" class="c muted">Sin productos vendidos.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if ($gifts)
        <h2>Obsequios (sin cobro)</h2>
        <table class="tbl">
            <thead><tr><th>Producto</th><th>Fragancia</th><th>Vendedor</th><th class="c">Cantidad</th><th class="r">Fragancia usada</th></tr></thead>
            <tbody>
                @foreach ($gifts as $g)
                    <tr><td>{{ $g['product'] }}</td><td>{{ $g['aroma_pdf'] ?? '—' }}</td><td>{{ $g['seller'] }}</td><td class="c">{{ $g['quantity'] }}{{ $g['unit'] === 'g' ? ' g' : '' }}</td><td class="r">{{ $g['grams'] > 0 ? $g['grams'].' g' : '—' }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <table class="sign">
        <tr><td><span>Entregó: {{ $c->closedBy?->name }}</span></td><td><span>Recibió</span></td></tr>
    </table>
</body>
</html>
