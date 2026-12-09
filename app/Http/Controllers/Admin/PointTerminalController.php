<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\PointPayment;
use App\Services\MercadoPagoPoint;
use App\Support\BranchAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Terminal Mercado Pago Point: cobros desde el punto de venta y configuración por sucursal.
 */
class PointTerminalController extends Controller
{
    public function __construct(private MercadoPagoPoint $point) {}

    /* ------------------------------------------------------------------
     | Punto de venta (JSON)
     * ------------------------------------------------------------------ */

    /** Manda el importe a la terminal de la sucursal. */
    public function charge(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
        ]);

        $branchId = BranchAccess::operatingId($request, $validated['branch_id'] ?? null);
        BranchAccess::ensure($request->user(), $branchId);

        $branch = Branch::findOrFail($branchId);

        if (! $branch->pointTerminalReady()) {
            return response()->json(['message' => 'La terminal Mercado Pago no está activada en esta sucursal.'], 422);
        }

        $payment = PointPayment::create([
            'branch_id' => $branch->id,
            'user_id' => $request->user()->id,
            'terminal_id' => $branch->mp_terminal_id,
            'external_reference' => 'pos-'.$branch->id.'-'.Str::lower(Str::ulid()),
            'amount' => round((float) $validated['amount'], 2),
            'status' => 'created',
        ]);

        try {
            $order = $this->point->createOrder(
                $branch->mp_terminal_id,
                $payment->external_reference,
                (float) $payment->amount,
                config('app.name').' · '.$branch->name,
            );
        } catch (RuntimeException $e) {
            $payment->update(['status' => 'failed', 'status_detail' => 'create_error']);

            return response()->json(['message' => $e->getMessage()], 422);
        }

        $payment->applyOrder($order);

        return response()->json($payment->fresh()->toPos());
    }

    /**
     * Estado del cobro. El webhook lo actualiza; si no ha llegado nada en unos segundos
     * se consulta a Mercado Pago como respaldo.
     */
    public function status(Request $request, PointPayment $payment): JsonResponse
    {
        $this->ensureOwn($request, $payment);

        if (! $payment->isFinal() && $payment->order_id && $payment->updated_at->lt(now()->subSeconds(4))) {
            try {
                $payment->applyOrder($this->point->getOrder($payment->order_id));
            } catch (RuntimeException) {
                $payment->touch(); // se reintenta en la siguiente consulta
            }
        }

        return response()->json($payment->fresh()->toPos());
    }

    public function cancel(Request $request, PointPayment $payment): JsonResponse
    {
        $this->ensureOwn($request, $payment);

        if ($payment->isFinal()) {
            return response()->json($payment->toPos());
        }

        try {
            if ($payment->order_id) {
                $payment->applyOrder($this->point->cancelOrder($payment->order_id));
            } else {
                $payment->update(['status' => 'canceled']);
            }
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($payment->fresh()->toPos());
    }

    private function ensureOwn(Request $request, PointPayment $payment): void
    {
        BranchAccess::ensure($request->user(), $payment->branch_id);
    }

    /* ------------------------------------------------------------------
     | Configuración
     * ------------------------------------------------------------------ */

    public function settings(Request $request): Response
    {
        return Inertia::render('admin/pos/terminal/Settings', [
            'configured' => $this->point->configured(),
            'webhookConfigured' => $this->point->webhookConfigured(),
            'webhookUrl' => route('mercadopago.point.webhook'),
            'branches' => Branch::query()
                ->orderBy('name')
                ->get(['id', 'name', 'is_active', 'mp_terminal_id', 'mp_terminal_enabled']),
            'terminals' => fn () => $request->boolean('load') && $this->point->configured()
                ? $this->safe(fn () => $this->point->terminals())
                : null,
            'unlinked' => PointPayment::query()
                ->where('status', 'processed')
                ->whereNull('sale_id')
                ->with(['branch:id,name', 'user:id,name'])
                ->latest()
                ->limit(20)
                ->get(),
        ]);
    }

    public function updateBranch(Request $request, Branch $branch): RedirectResponse
    {
        $validated = $request->validate([
            'mp_terminal_id' => ['nullable', 'string', 'max:120'],
            'mp_terminal_enabled' => ['required', 'boolean'],
        ]);

        $terminalId = trim((string) ($validated['mp_terminal_id'] ?? '')) ?: null;

        if ($validated['mp_terminal_enabled'] && (! $terminalId || ! $this->point->configured())) {
            return back()->withErrors(['terminal' => 'Para activar la terminal se necesita el Access Token y el ID de la terminal.']);
        }

        $branch->update([
            'mp_terminal_id' => $terminalId,
            'mp_terminal_enabled' => $validated['mp_terminal_enabled'],
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => $branch->mp_terminal_enabled
            ? "Terminal activada en {$branch->name}."
            : "Terminal desactivada en {$branch->name}."]);

        return back();
    }

    public function pdvMode(Request $request): RedirectResponse
    {
        $validated = $request->validate(['terminal_id' => ['required', 'string', 'max:120']]);

        try {
            $this->point->enablePdvMode($validated['terminal_id']);
        } catch (RuntimeException $e) {
            return back()->withErrors(['terminal' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Terminal en modo PDV. Reiníciala si no muestra el cambio.']);

        return back();
    }

    /** @return array<string, mixed> */
    private function safe(callable $fn): array
    {
        try {
            return ['items' => $fn(), 'error' => null];
        } catch (RuntimeException $e) {
            return ['items' => [], 'error' => $e->getMessage()];
        }
    }

    /* ------------------------------------------------------------------
     | Webhook (sin sesión ni CSRF)
     * ------------------------------------------------------------------ */

    public function webhook(Request $request): JsonResponse
    {
        $dataId = (string) ($request->query('data_id') ?? $request->query('data.id') ?? $request->input('data.id', ''));

        if (! $this->point->validSignature($request->header('x-signature'), $request->header('x-request-id'), $dataId)) {
            return response()->json(['message' => 'Firma inválida.'], 401);
        }

        if ($request->input('type') !== 'order' || $dataId === '') {
            return response()->json(['ok' => true]);
        }

        $payment = PointPayment::query()->where('order_id', $dataId)->first()
            ?? PointPayment::query()->where('external_reference', $request->input('data.external_reference'))->first();

        if ($payment) {
            $order = $request->input('data');
            $order['id'] ??= $dataId;
            $payment->applyOrder($order);
        }

        return response()->json(['ok' => true]);
    }
}
