@php
    $money = fn ($v) => ((float) $v < 0 ? '-' : '').'$'.number_format(abs((float) $v), 2);
    $day = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d/m/Y');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Balance</title>
    <style>
        @page { margin: 14mm 12mm 16mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1f2937; }
        h1 { font-size: 17px; margin: 0; }
        h2 { font-size: 12px; margin: 14px 0 5px; padding-bottom: 3px; border-bottom: 2px solid #1f2937; }
        table { width: 100%; border-collapse: collapse; }
        .muted { color: #6b7280; }
        .r, .tbl th.r { text-align: right; }
        .c, .tbl th.c { text-align: center; }
        .tbl th { background: #f3f4f6; text-align: left; font-size: 9px; text-transform: uppercase; padding: 4px 5px; border-bottom: 1px solid #d1d5db; }
        .tbl td { padding: 3px 5px; border-bottom: 1px solid #e5e7eb; }
        .tbl tr.sum td { font-weight: bold; border-top: 1px solid #1f2937; border-bottom: 0; }
        .kpi td { border: 1px solid #d1d5db; padding: 6px 8px; width: 25%; }
        .kpi .v { font-size: 13px; font-weight: bold; }
        .footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 8px; color: #6b7280; }
    </style>
</head>
<body>
    <div class="footer">{{ $appName }} · Balance · Generado {{ now()->format('d/m/Y H:i') }} por {{ $printedBy }}</div>

    <table>
        <tr>
            @include('pos.partials.pdf-logo')
            <td style="vertical-align: top">
                <h1>Balance</h1>
                <div>{{ $appName }} · {{ $branch }}</div>
                <div>{{ $day($filters['from']) }}{{ $filters['from'] !== $filters['to'] ? ' al '.$day($filters['to']) : '' }}</div>
            </td>
        </tr>
    </table>

    <table class="kpi" style="margin-top: 10px">
        <tr>
            <td><div class="muted">Ventas</div><div class="v">{{ $money($totals['sales']) }}</div></td>
            <td><div class="muted">Gastos</div><div class="v">{{ $money($totals['expenses']) }}</div></td>
            <td><div class="muted">Total</div><div class="v">{{ $money($totals['total']) }}</div></td>
            <td><div class="muted">Efectivo menos gastos</div><div class="v">{{ $money($totals['cash_left']) }}</div></td>
        </tr>
    </table>

    <h2>Por día</h2>
    <table class="tbl">
        <thead><tr><th>Fecha</th><th class="r">Efectivo</th><th class="r">Tarjeta</th><th class="r">Transferencia</th><th class="r">Ventas</th><th class="r">Gastos</th><th class="r">Total</th></tr></thead>
        <tbody>
            @forelse (array_reverse($days) as $d)
                <tr><td>{{ $day($d['date']) }}</td><td class="r">{{ $money($d['cash']) }}</td><td class="r">{{ $money($d['card']) }}</td><td class="r">{{ $money($d['transfer']) }}</td><td class="r">{{ $money($d['sales']) }}</td><td class="r">{{ $money($d['expenses']) }}</td><td class="r">{{ $money($d['total']) }}</td></tr>
            @empty
                <tr><td colspan="7" class="c muted">Sin ventas ni gastos en estas fechas.</td></tr>
            @endforelse
            <tr class="sum"><td>Total</td><td class="r">{{ $money($totals['cash']) }}</td><td class="r">{{ $money($totals['card']) }}</td><td class="r">{{ $money($totals['transfer']) }}</td><td class="r">{{ $money($totals['sales']) }}</td><td class="r">{{ $money($totals['expenses']) }}</td><td class="r">{{ $money($totals['total']) }}</td></tr>
        </tbody>
    </table>

    @if ($expenses->isNotEmpty())
        <h2>Gastos por tipo</h2>
        <table class="tbl">
            <thead><tr><th>Tipo</th><th class="c">Gastos</th><th class="r">Total</th></tr></thead>
            <tbody>
                @foreach ($byType as $t)
                    <tr><td>{{ $t['name'] }}</td><td class="c">{{ $t['count'] }}</td><td class="r">{{ $money($t['total']) }}</td></tr>
                @endforeach
            </tbody>
        </table>

        <h2>Detalle de gastos</h2>
        <table class="tbl">
            <thead><tr><th>Fecha</th><th>Sucursal</th><th>Tipo</th><th>Pagado a</th><th class="r">Monto</th></tr></thead>
            <tbody>
                @foreach ($expenses as $e)
                    <tr><td>{{ $e->date->format('d/m/Y') }}</td><td>{{ $e->branch?->name }}</td><td>{{ $e->type?->name }}</td><td>{{ $e->person_name }}</td><td class="r">{{ $money($e->amount) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
