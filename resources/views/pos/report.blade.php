@php
    $money = fn ($v) => '$'.number_format((float) $v, 2);
    $qty = fn ($v, $unit = null) => number_format((float) $v).($unit === 'g' ? ' g' : '');
    $period = $filters['from'] === $filters['to']
        ? \Illuminate\Support\Carbon::parse($filters['from'])->format('d/m/Y')
        : \Illuminate\Support\Carbon::parse($filters['from'])->format('d/m/Y').' al '.\Illuminate\Support\Carbon::parse($filters['to'])->format('d/m/Y');
    $title = $type === 'products' ? 'Lo más vendido' : 'Ventas por vendedor';
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} {{ $period }}</title>
    <style>
        @page { margin: 14mm 12mm 16mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1f2937; }
        h1 { font-size: 17px; margin: 0; }
        h2 { font-size: 13px; margin: 16px 0 6px; padding-bottom: 3px; border-bottom: 2px solid #1f2937; }
        h3 { font-size: 11px; margin: 12px 0 4px; }
        .muted { color: #6b7280; }
        .head td { vertical-align: top; }
        table { width: 100%; border-collapse: collapse; }
        .tbl th { background: #f3f4f6; text-align: left; font-size: 9px; text-transform: uppercase; padding: 4px 5px; border-bottom: 1px solid #d1d5db; }
        .tbl td { padding: 3px 5px; border-bottom: 1px solid #e5e7eb; }
        .tbl tr.sum td { font-weight: bold; border-top: 1px solid #1f2937; border-bottom: 0; }
        .r, .tbl th.r { text-align: right; }
        .c, .tbl th.c { text-align: center; }
        .kpi td { border: 1px solid #d1d5db; padding: 6px 8px; width: 33%; }
        .kpi .v { font-size: 15px; font-weight: bold; }
        .block { page-break-inside: avoid; }
        .footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 8px; color: #6b7280; }
    </style>
</head>
<body>
    <div class="footer">{{ $appName }} · Generado {{ now()->format('d/m/Y H:i') }}</div>

    <table class="head">
        <tr>
            @include('pos.partials.pdf-logo')
            <td>
                <h1>{{ $title }}</h1>
                <div>{{ $appName }} · {{ $branch }}</div>
            </td>
            <td class="r">
                <div><strong>Periodo:</strong> {{ $period }}</div>
                @if ($seller)<div><strong>Vendedor:</strong> {{ $seller }}</div>@endif
                @if ($product)<div><strong>Producto:</strong> {{ $product }}</div>@endif
            </td>
        </tr>
    </table>

    <table class="kpi" style="margin-top: 10px">
        <tr>
            <td><div class="muted">Total vendido</div><div class="v">{{ $money($totals['total']) }}</div></td>
            <td><div class="muted">Ventas</div><div class="v">{{ number_format($totals['sales']) }}</div></td>
            <td><div class="muted">Piezas / gramos</div><div class="v">{{ number_format($totals['units']) }}</div></td>
        </tr>
    </table>

    @if ($type === 'sellers')
        <h2>Resumen por vendedor</h2>
        <table class="tbl">
            <thead><tr><th>#</th><th>Vendedor</th><th class="c">Ventas</th><th class="c">Piezas</th><th class="r">Total</th><th class="r">%</th></tr></thead>
            <tbody>
                @forelse ($sellers as $i => $s)
                    <tr>
                        <td>{{ $i + 1 }}</td><td><strong>{{ $s['name'] }}</strong></td>
                        <td class="c">{{ $s['sales'] }}</td><td class="c">{{ number_format($s['units']) }}</td>
                        <td class="r">{{ $money($s['total']) }}</td>
                        <td class="r">{{ $totals['total'] > 0 ? number_format($s['total'] / $totals['total'] * 100, 1).'%' : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="c muted">Sin ventas en el periodo.</td></tr>
                @endforelse
            </tbody>
        </table>

        @if ($sellers->isNotEmpty())
            <h2>Detalle por vendedor</h2>
            @foreach ($sellers as $s)
                <div class="block">
                    <h3>{{ $s['name'] }} — {{ $s['sales'] }} {{ $s['sales'] === 1 ? 'venta' : 'ventas' }} · {{ $money($s['total']) }}</h3>
                    <table class="tbl">
                        <thead><tr><th>Producto / fragancia</th><th class="c">Cantidad</th><th class="r">Importe</th></tr></thead>
                        <tbody>
                            @foreach ($s['products'] as $p)
                                <tr><td>{{ $p['label'] }}</td><td class="c">{{ $qty($p['units'], $p['unit']) }}</td><td class="r">{{ $money($p['total']) }}</td></tr>
                            @endforeach
                            <tr class="sum"><td>Total</td><td class="c">{{ number_format($s['units']) }}</td><td class="r">{{ $money($s['total']) }}</td></tr>
                        </tbody>
                    </table>
                </div>
            @endforeach
        @endif
    @else
        <h2>Ranking de productos</h2>
        <table class="tbl">
            <thead><tr><th>#</th><th>Producto</th><th>Categoría</th><th class="c">Cantidad</th><th class="r">Importe</th><th>Primera venta</th><th>Última venta</th></tr></thead>
            <tbody>
                @forelse ($products as $i => $p)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td><strong>{{ $p['name'] }}</strong> <span class="muted">{{ $p['code'] }}</span></td>
                        <td>{{ $p['category'] }}</td>
                        <td class="c">{{ $qty($p['units'], $p['unit']) }}</td>
                        <td class="r">{{ $money($p['total']) }}</td>
                        <td>{{ $p['first']->format('d/m/Y H:i') }}</td>
                        <td>{{ $p['last']->format('d/m/Y H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="c muted">Sin ventas en el periodo.</td></tr>
                @endforelse
            </tbody>
        </table>

        @if ($products->isNotEmpty())
            <h2>Detalle por producto: {{ $showLines ? 'cada venta con fecha y hora' : 'fechas en que se vendió' }}</h2>
            @foreach ($products as $p)
                <div class="block">
                    <h3>{{ $p['name'] }} — {{ $qty($p['units'], $p['unit']) }} · {{ $money($p['total']) }}</h3>
                    <table class="tbl">
                        @if ($showLines)
                            <thead><tr><th>Fecha y hora</th><th>Folio</th><th>Vendedor</th><th>Fragancia</th><th class="c">Cantidad</th><th class="r">Importe</th></tr></thead>
                            <tbody>
                                @foreach ($p['lines'] as $l)
                                    <tr>
                                        <td>{{ $l['at']->format('d/m/Y H:i') }}</td><td>{{ $l['folio'] }}</td><td>{{ $l['seller'] }}</td>
                                        <td>{{ $l['aroma'] ?? '—' }}</td><td class="c">{{ $qty($l['units'], $p['unit']) }}</td><td class="r">{{ $money($l['total']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        @else
                            <thead><tr><th>Fecha</th><th class="c">Cantidad</th><th class="r">Importe</th></tr></thead>
                            <tbody>
                                @foreach ($p['days'] as $d)
                                    <tr><td>{{ \Illuminate\Support\Carbon::parse($d['day'])->format('d/m/Y') }}</td><td class="c">{{ $qty($d['units'], $p['unit']) }}</td><td class="r">{{ $money($d['total']) }}</td></tr>
                                @endforeach
                            </tbody>
                        @endif
                    </table>
                </div>
            @endforeach
        @endif
    @endif
</body>
</html>
