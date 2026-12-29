@php
    $dias = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $fecha = $sale->sold_at
        ? $dias[$sale->sold_at->dayOfWeek].', '.$meses[$sale->sold_at->month - 1].' '.$sale->sold_at->format('j, Y g:i:s').' '.($sale->sold_at->format('A') === 'AM' ? 'a.m.' : 'p.m.')
        : '';
    $branch = $sale->branch;
    $lugar = collect([$branch?->name, $branch?->city])->filter()->unique()->implode(' ');
    $money = fn ($v) => '$'.number_format((float) $v, 2);
    $pagado = $sale->payments->sum('amount');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Ticket {{ $sale->folio }}</title>
    <style>
        /* Impresora térmica de 80 mm: se usa un ancho de 62 mm porque la impresora corta la orilla derecha */
        @page { size: 80mm auto; margin: 0; }
        * { box-sizing: border-box; }
        html, body { background: #fff; }
        body { width: 62mm; margin: 0 auto; padding: 4mm 1mm 12mm; font: 12.5px/1.4 Arial, Helvetica, sans-serif; color: #000; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .logo { text-align: center; margin-bottom: 4mm; }
        .logo img { width: 42mm; height: auto; filter: grayscale(1) brightness(.6) contrast(6); /* negro sólido + letras blancas en térmica */ }
        .head div { margin: 0; }
        .cancel { border: 2px solid #000; padding: 4px; margin: 8px 0; font-weight: bold; text-align: center; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; padding: 1px 0; font-weight: normal; }
        .items { margin-top: 5mm; }
        .items th { text-align: left; font-weight: bold; padding-bottom: 2px; }
        .items .cant { width: 10mm; }
        .items .val { width: 18mm; text-align: right; white-space: nowrap; }
        .items .aroma { font-size: 11px; }
        .totals { margin-top: 2mm; }
        .totals td:first-child { text-align: right; padding-right: 4mm; }
        .totals td:last-child { width: 18mm; text-align: right; white-space: nowrap; }
        .totals .tot td { font-weight: bold; }
        .totals .ref td { font-size: 10.5px; }
        .thanks { margin-top: 5mm; text-align: center; }
        .actions { margin-top: 12px; text-align: center; }
        @media print { .actions { display: none; } }
    </style>
</head>
<body>
    <div class="logo"><img src="{{ asset('images/brand/perfumes-europeos.png') }}" alt="{{ $appName }}"></div>

    <div class="head">
        <div>{{ $appName }}</div>
        @if ($lugar)<div>{{ $lugar }}</div>@endif
        <div>Orden - {{ $sale->folio }}</div>
        <div>{{ $fecha }}</div>
        <div>Vendedor: {{ $sale->seller?->name }}</div>
        @if ($sale->customer_name)<div>Cliente: {{ $sale->customer_name }}</div>@endif
    </div>

    @if ($sale->status === 'cancelled')
        <div class="cancel">VENTA CANCELADA</div>
    @endif

    <table class="items">
        <thead>
            <tr><th class="cant">Cant</th><th>Descripción</th><th class="val">Valor</th></tr>
        </thead>
        <tbody>
            @foreach ($sale->items as $item)
                <tr>
                    <td class="cant">{{ rtrim(rtrim(number_format((float) $item->quantity, 2), '0'), '.') }}</td>
                    <td>
                        {{ $item->product?->name }}
                        @if ($item->aroma)<div class="aroma">{{ $item->aroma->code }} {{ $item->aroma->name }}</div>@endif
                        @if ($item->is_gift)<div class="aroma"><strong>OBSEQUIO</strong></div>@endif
                    </td>
                    <td class="val">{{ $money($item->subtotal) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Subtotal</td><td>{{ $money($sale->subtotal) }}</td></tr>
        @if ($sale->discount > 0)
            <tr><td>Descuento</td><td>-{{ $money($sale->discount) }}</td></tr>
        @endif
        <tr class="tot"><td>Total a pagar</td><td>{{ $money($sale->total) }}</td></tr>
        @foreach ($sale->payments as $payment)
            <tr><td>{{ $payment->paymentMethod?->name }}</td><td>{{ $money($payment->amount) }}</td></tr>
            @if ($payment->reference)
                <tr class="ref"><td>Ref. {{ $payment->reference }}</td><td></td></tr>
            @endif
        @endforeach
        @if ($sale->payments->isNotEmpty())
        <tr><td>Total pagado</td><td>{{ $money($pagado + (float) ($sale->change_given ?? 0)) }}</td></tr>
        <tr><td>Cambio</td><td>{{ $money($sale->change_given ?? 0) }}</td></tr>
        @endif
    </table>

    <div class="thanks">{{ (float) $sale->total > 0 ? '¡Gracias por su compra!' : '¡Gracias por su visita!' }}</div>

    <div class="actions"><button onclick="window.print()">Imprimir</button></div>
    <script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
</body>
</html>
