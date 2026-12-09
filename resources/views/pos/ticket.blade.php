<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Ticket {{ $sale->folio }}</title>
    <style>
        /* Impresora térmica de 80 mm: el área imprimible real es de ~72 mm */
        @page { size: 80mm auto; margin: 0; }
        * { box-sizing: border-box; }
        html, body { background: #fff; }
        body { width: 72mm; margin: 0 auto; padding: 3mm 0 10mm; font: 12px/1.35 'Courier New', monospace; font-weight: 600; color: #000; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        h1 { margin: 0; font-size: 15px; text-align: center; }
        .c { text-align: center; }
        .r { text-align: right; }
        hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 1px 0; }
        .tot td { font-weight: bold; font-size: 14px; }
        .cancel { border: 2px solid #000; padding: 4px; margin: 6px 0; font-weight: bold; text-align: center; }
        .actions { margin-top: 12px; text-align: center; }
        @media print { .actions { display: none; } }
    </style>
</head>
<body>
    <h1>{{ $appName }}</h1>
    <div class="c">{{ $sale->branch?->name }}</div>
    @if ($sale->branch?->phone)
        <div class="c">Tel. {{ $sale->branch->phone }}</div>
    @endif
    <hr>
    <div>Folio: <strong>{{ $sale->folio }}</strong></div>
    <div>Fecha: {{ $sale->sold_at?->format('d/m/Y H:i') }}</div>
    <div>Vendedor: {{ $sale->seller?->name }}</div>
    @if ($sale->customer_name)
        <div>Cliente: {{ $sale->customer_name }}</div>
    @endif
    @if ($sale->status === 'cancelled')
        <div class="cancel">VENTA CANCELADA</div>
    @endif
    <hr>
    <table>
        @foreach ($sale->items as $item)
            <tr><td colspan="2">{{ $item->product?->name }}@if ($item->aroma) <br>&nbsp;&nbsp;{{ $item->aroma->code }} {{ $item->aroma->name }}@if ($item->is_concentrated) (CONCENTRADO)@endif @endif</td></tr>
            <tr>
                <td>{{ $item->quantity }} x ${{ number_format($item->unit_price, 2) }}</td>
                <td class="r">${{ number_format($item->subtotal, 2) }}</td>
            </tr>
        @endforeach
    </table>
    <hr>
    <table>
        <tr><td>Piezas</td><td class="r">{{ $sale->items->sum('quantity') }}</td></tr>
        <tr><td>Subtotal</td><td class="r">${{ number_format($sale->subtotal, 2) }}</td></tr>
        @if ($sale->discount > 0)
            <tr><td>Descuento</td><td class="r">-${{ number_format($sale->discount, 2) }}</td></tr>
        @endif
        <tr class="tot"><td>TOTAL</td><td class="r">${{ number_format($sale->total, 2) }}</td></tr>
    </table>
    <hr>
    <table>
        @foreach ($sale->payments as $payment)
            <tr><td>{{ $payment->paymentMethod?->name }}</td><td class="r">${{ number_format($payment->amount, 2) }}</td></tr>
            @if ($payment->reference)
                <tr><td colspan="2" style="font-size: 10px">&nbsp;&nbsp;Ref. {{ $payment->reference }}</td></tr>
            @endif
        @endforeach
        @if ($sale->cash_received !== null)
            <tr><td>Efectivo recibido</td><td class="r">${{ number_format($sale->cash_received, 2) }}</td></tr>
            <tr><td>Cambio</td><td class="r">${{ number_format($sale->change_given, 2) }}</td></tr>
        @endif
    </table>
    <hr>
    <div class="c">¡Gracias por su compra!</div>
    <div class="actions"><button onclick="window.print()">Imprimir</button></div>
    <script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
</body>
</html>
