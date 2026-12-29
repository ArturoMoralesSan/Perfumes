@php
    $money = fn ($v) => ((float) $v < 0 ? '-' : '').'$'.number_format(abs((float) $v), 2);
    $day = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d/m/Y');
    $single = $filters['from'] === $filters['to'];
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Balance {{ $day($filters['from']) }}</title>
    <style>
        /* Mismo ancho que el ticket de venta: 62 mm en papel de 80 mm */
        @page { size: 80mm auto; margin: 0; }
        * { box-sizing: border-box; }
        html, body { background: #fff; }
        body { width: 62mm; margin: 0 auto; padding: 4mm 1mm 12mm; font: 12.5px/1.4 Arial, Helvetica, sans-serif; color: #000; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .logo { text-align: center; margin-bottom: 4mm; }
        .logo img { width: 42mm; height: auto; filter: grayscale(1) brightness(.6) contrast(6); }
        h1 { margin: 0 0 1mm; font-size: 15px; }
        h2 { margin: 4mm 0 1mm; padding-bottom: 1px; border-bottom: 1px solid #000; font-size: 12.5px; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 1px 0; overflow-wrap: anywhere; }
        td.val { width: 24mm; text-align: right; white-space: nowrap; }
        .small { font-size: 11px; }
        .sum td { font-weight: bold; border-top: 1px solid #000; }
        .big { margin-top: 4mm; border-top: 2px solid #000; border-bottom: 2px solid #000; }
        .big td { padding: 2px 0; font-size: 14px; }
        .big .tot td { font-size: 16px; font-weight: bold; }
        .day { margin-top: 2mm; }
        .actions { margin-top: 12px; text-align: center; }
        @media print { .actions { display: none; } }
    </style>
</head>
<body>
    <div class="logo"><img src="{{ asset('images/brand/perfumes-europeos.png') }}" alt="{{ $appName }}"></div>

    <h1>{{ $single ? 'Balance del día' : 'Balance por día' }}</h1>
    <div>{{ $branch }}</div>
    <div>{{ $single ? $day($filters['from']) : $day($filters['from']).' al '.$day($filters['to']) }}</div>
    <div class="small">Imprimió: {{ $printedBy }} · {{ now()->format('d/m/Y H:i') }}</div>

    @if ($single)
        <h2>Ventas ({{ $totals['sales_count'] }})</h2>
        <table>
            <tr><td>Efectivo</td><td class="val">{{ $money($totals['cash']) }}</td></tr>
            <tr><td>Tarjeta</td><td class="val">{{ $money($totals['card']) }}</td></tr>
            <tr><td>Transferencia</td><td class="val">{{ $money($totals['transfer']) }}</td></tr>
        </table>

        @if ($sellers->isNotEmpty())
            <h2>Por vendedor</h2>
            <table>
                @foreach ($sellers as $s)
                    <tr><td>{{ $s->name }}</td><td class="val">{{ $money($s->total) }}</td></tr>
                @endforeach
            </table>
        @endif

        <h2>Gastos ({{ $expenses->count() }})</h2>
        <table>
            @forelse ($expenses as $e)
                <tr><td>{{ $e->type?->name }}<div class="small">{{ $e->person_name }}</div></td><td class="val">{{ $money($e->amount) }}</td></tr>
            @empty
                <tr><td>Sin gastos</td><td class="val">{{ $money(0) }}</td></tr>
            @endforelse
        </table>
    @else
        @forelse (array_reverse($days) as $d)
            <table class="day">
                <tr><td colspan="2"><strong>{{ $day($d['date']) }}</strong></td></tr>
                <tr><td>Ventas</td><td class="val">{{ $money($d['sales']) }}</td></tr>
                <tr><td>Gastos</td><td class="val">{{ $money(-$d['expenses']) }}</td></tr>
                <tr class="sum"><td>Total</td><td class="val">{{ $money($d['total']) }}</td></tr>
            </table>
        @empty
            <p>Sin ventas ni gastos en estas fechas.</p>
        @endforelse
    @endif

    <table class="big">
        <tr><td>Ventas</td><td class="val">{{ $money($totals['sales']) }}</td></tr>
        <tr><td>Gastos</td><td class="val">{{ $money(-$totals['expenses']) }}</td></tr>
        <tr class="tot"><td>Total</td><td class="val">{{ $money($totals['total']) }}</td></tr>
    </table>
    <table>
        <tr><td>Efectivo menos gastos</td><td class="val">{{ $money($totals['cash_left']) }}</td></tr>
    </table>

    <div class="actions"><button onclick="window.print()">Imprimir</button></div>
    <script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
</body>
</html>
