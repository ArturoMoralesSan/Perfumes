{{-- Notas de cada vendedor con sus productos, pago y total. Recibe $sellers de App\Support\SellerNotes. --}}
@php
    $money = fn ($v) => '$'.number_format((float) $v, 2);
    $qty = fn ($v, $unit = null) => number_format((float) $v).($unit === 'g' ? ' g' : '');
@endphp
@foreach ($sellers as $s)
    <h3>{{ $s['name'] }} — {{ $s['sales'] }} {{ $s['sales'] === 1 ? 'nota' : 'notas' }}{{ $s['gifts'] ? ' + '.$s['gifts'].' de obsequio' : '' }} · {{ $money($s['total']) }}</h3>
    <table class="tbl notes">
        <thead><tr><th style="width: 11%">Fecha y hora</th><th style="width: 13%">Nota</th><th>Productos</th><th style="width: 19%">Esencia</th><th class="r" style="width: 11%">Costo</th><th style="width: 15%">Pago</th><th class="r" style="width: 12%">Total</th></tr></thead>
        <tbody>
            @foreach ($s['notes'] as $n)
                @foreach ($n['lines'] as $l)
                    <tr class="{{ $loop->first ? 'note' : '' }}">
                        <td>{{ $loop->first ? $n['at']->format('d/m/Y H:i') : '' }}</td>
                        <td><strong>{{ $loop->first ? $n['folio'] : '' }}</strong></td>
                        <td>{{ $qty($l['units'], $l['unit']) }}{{ $l['unit'] === 'g' ? '' : ' ×' }} {{ $l['product'] }}</td>
                        <td>{{ $l['aroma'] ?? '—' }}</td>
                        <td class="r">{{ $l['gift'] ? 'Obsequio' : $money($l['total']) }}</td>
                        <td>
                            @if ($loop->first)
                                @if ($n['total'] <= 0)<strong>Obsequio</strong>@endif
                                @foreach ($n['payments'] as $pay)
                                    <div>{{ $pay['name'] }}{{ count($n['payments']) > 1 ? ' '.$money($pay['amount']) : '' }}</div>
                                @endforeach
                            @endif
                        </td>
                        <td class="r"><strong>{{ $loop->first ? $money($n['total']) : '' }}</strong></td>
                    </tr>
                @endforeach
                @if ($n['discount'] > 0)
                    <tr><td></td><td></td><td colspan="2" class="muted">Descuento</td><td class="r muted">-{{ $money($n['discount']) }}</td><td></td><td></td></tr>
                @endif
            @endforeach
            <tr class="sum"><td colspan="6">Total de {{ $s['name'] }}</td><td class="r">{{ $money($s['total']) }}</td></tr>
        </tbody>
    </table>
    @if ($s['payments']->isNotEmpty())
        <div class="r muted">{{ $s['payments']->map(fn ($v, $k) => $k.' '.$money($v))->implode(' · ') }}</div>
    @endif
@endforeach
