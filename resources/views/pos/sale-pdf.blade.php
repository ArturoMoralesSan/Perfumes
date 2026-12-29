@php
    $money = fn ($v) => '$'.number_format((float) $v, 2);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Venta {{ $sale->folio }}</title>
    <style>
        @page { margin: 16mm 14mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #1f2937; }
        h1 { font-size: 18px; margin: 0; }
        h2 { font-size: 12px; margin: 16px 0 6px; padding-bottom: 3px; border-bottom: 2px solid #1f2937; }
        table { width: 100%; border-collapse: collapse; }
        .head td { vertical-align: top; }
        .muted { color: #6b7280; }
        .r, .tbl th.r { text-align: right; }
        .c, .tbl th.c { text-align: center; }
        .tbl th { background: #f3f4f6; text-align: left; font-size: 9px; text-transform: uppercase; padding: 5px; border-bottom: 1px solid #d1d5db; }
        .tbl td { padding: 4px 5px; border-bottom: 1px solid #e5e7eb; }
        .totals { width: 45%; margin-left: 55%; margin-top: 8px; }
        .totals td { padding: 3px 5px; }
        .totals .big td { font-size: 14px; font-weight: bold; border-top: 2px solid #1f2937; }
        .cancel { border: 2px solid #b91c1c; color: #b91c1c; padding: 6px; margin-top: 10px; font-weight: bold; text-align: center; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            @include('pos.partials.pdf-logo')
            <td>
                <h1>{{ $appName }}</h1>
                <div>{{ $sale->branch?->name }}</div>
                @if ($sale->branch?->phone)<div>Tel. {{ $sale->branch->phone }}</div>@endif
            </td>
            <td class="r">
                <div style="font-size: 14px"><strong>Venta {{ $sale->folio }}</strong></div>
                <div>Fecha: {{ $sale->sold_at?->format('d/m/Y H:i') }}</div>
                <div>Vendedor: {{ $sale->seller?->name ?? 'Sin vendedor' }}</div>
                @if ($sale->customer_name)<div>Cliente: {{ $sale->customer_name }}</div>@endif
            </td>
        </tr>
    </table>

    @if ($sale->status === 'cancelled')
        <div class="cancel">VENTA CANCELADA{{ $sale->cancelled_at ? ' el '.$sale->cancelled_at->format('d/m/Y H:i') : '' }}</div>
    @endif

    <h2>Productos</h2>
    <table class="tbl">
        <thead><tr><th>Código</th><th>Producto</th><th>Fragancia</th><th class="c">Cantidad</th><th class="r">Precio</th><th class="r">Importe</th></tr></thead>
        <tbody>
            @foreach ($sale->items as $item)
                <tr>
                    <td class="muted">{{ $item->product?->code }}</td>
                    <td>{{ $item->product?->name }}@if ($item->is_gift) <strong>(Obsequio)</strong>@endif</td>
                    <td>{{ $item->aroma ? $item->aroma->code.' '.$item->aroma->name : '—' }}</td>
                    <td class="c">{{ number_format($item->quantity) }}{{ $item->product?->unit === 'g' ? ' g' : '' }}</td>
                    <td class="r">{{ $money($item->unit_price) }}</td>
                    <td class="r">{{ $money($item->subtotal) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Piezas</td><td class="r">{{ $sale->items->sum('quantity') }}</td></tr>
        <tr><td>Subtotal</td><td class="r">{{ $money($sale->subtotal) }}</td></tr>
        @if ($sale->discount > 0)
            <tr><td>Descuento</td><td class="r">-{{ $money($sale->discount) }}</td></tr>
        @endif
        <tr class="big"><td>TOTAL</td><td class="r">{{ $money($sale->total) }}</td></tr>
    </table>

    @if ($sale->payments->isNotEmpty())
    <h2>Pagos</h2>
    <table class="tbl">
        <thead><tr><th>Forma de pago</th><th>Referencia</th><th class="r">Monto</th></tr></thead>
        <tbody>
            @foreach ($sale->payments as $payment)
                <tr><td>{{ $payment->paymentMethod?->name }}</td><td>{{ $payment->reference ?? '—' }}</td><td class="r">{{ $money($payment->amount) }}</td></tr>
            @endforeach
            @if ($sale->cash_received !== null)
                <tr><td>Efectivo recibido</td><td></td><td class="r">{{ $money($sale->cash_received) }}</td></tr>
                <tr><td>Cambio</td><td></td><td class="r">{{ $money($sale->change_given) }}</td></tr>
            @endif
        </tbody>
    </table>

    @endif

    @if ($sale->notes)
        <h2>Notas</h2>
        <div>{{ $sale->notes }}</div>
    @endif

    <p class="muted" style="margin-top: 24px">Generado {{ now()->format('d/m/Y H:i') }}</p>
</body>
</html>
