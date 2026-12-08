<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Sale;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaleController extends Controller
{
    public function index(): JsonResponse
    {
        $sales = Sale::query()
            ->with(["user:id,nombre,correo", "details.product:id,nombre"])
            ->latest("id")
            ->get();

        return response()->json(["datos" => $sales]);
    }

    public function mine(Request $request): JsonResponse
    {
        $sales = Sale::query()
            ->where("usuario_id", $request->user()->id)
            ->with("details.product:id,nombre")
            ->latest("id")
            ->get();

        return response()->json(["datos" => $sales]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            "productos" => ["required", "array", "min:1"],
            "productos.*.producto_id" => ["required", "integer", "min:1"],
            "productos.*.cantidad" => ["required", "integer", "min:1"],
            "direccion_envio" => ["required", "string", "max:255"],
            "ciudad_envio" => ["required", "string", "max:100"],
            "departamento_envio" => ["required", "string", "max:100"],
            "telefono_envio" => ["required", "string", "max:30"],
        ]);

        $modoDemo = $this->demoPaymentsEnabled();
        $accessToken = config("services.mercadopago.access_token");
        if (!$modoDemo && (
            !is_string($accessToken)
            || !str_starts_with($accessToken, "TEST-")
            || !config("services.mercadopago.sandbox")
        )) {
            return response()->json([
                "message" => "Configura un Access Token de prueba TEST- y conserva el modo sandbox. No se aceptan credenciales de producción.",
            ], 503);
        }
        if ((float) config("suplementor.delivery_fee", 0) < 0) {
            Log::error("El costo de envio de Suplementor no puede ser negativo.");

            return response()->json([
                "message" => "El costo de envío está mal configurado. Revisa SUPLEMENTOR_DELIVERY_FEE.",
            ], 503);
        }

        $sale = DB::transaction(function () use ($datos, $request): Sale {
            $cantidades = [];
            foreach ($datos["productos"] as $item) {
                $productId = (int) $item["producto_id"];
                $cantidades[$productId] = ($cantidades[$productId] ?? 0)
                    + (int) $item["cantidad"];
            }

            $productos = Product::query()
                ->whereIn("id", array_keys($cantidades))
                ->orderBy("id")
                ->lockForUpdate()
                ->get()
                ->keyBy("id");

            $totalEnCentavos = 0;
            foreach ($cantidades as $productId => $cantidad) {
                $product = $productos->get($productId);

                if (!$product || $product->stock < $cantidad) {
                    throw ValidationException::withMessages([
                        "productos" => [
                            "Producto {$productId} inexistente o con stock insuficiente.",
                        ],
                    ]);
                }

                $precioEnCentavos = (int) round((float) $product->precio * 100);
                $totalEnCentavos += $precioEnCentavos * $cantidad;
            }

            $costoEnvioEnCentavos = (int) round((float) config("suplementor.delivery_fee", 0) * 100);
            $sale = Sale::query()->create([
                "usuario_id" => $request->user()->id,
                "total" => number_format(($totalEnCentavos + $costoEnvioEnCentavos) / 100, 2, ".", ""),
                "costo_envio" => number_format($costoEnvioEnCentavos / 100, 2, ".", ""),
                "direccion_envio" => $datos["direccion_envio"],
                "ciudad_envio" => $datos["ciudad_envio"],
                "departamento_envio" => $datos["departamento_envio"],
                "telefono_envio" => $datos["telefono_envio"],
            ]);

            foreach ($cantidades as $productId => $cantidad) {
                $product = $productos->get($productId);
                $sale->details()->create([
                    "producto_id" => $productId,
                    "cantidad" => $cantidad,
                    "precio_unitario" => $product->precio,
                ]);
                $product->decrement("stock", $cantidad);
            }

            return $sale->load("details.product");
        }, attempts: 3);

        if ($modoDemo) {
            return response()->json([
                "mensaje" => "Pedido de demostración creado. No se realizó ningún cobro.",
                "modo_demo" => true,
                "venta" => $sale->fresh()->load("details.product"),
            ], 201);
        }

        try {
            $items = $sale->details->map(fn ($detail): array => [
                "id" => (string) $detail->producto_id,
                "title" => $detail->product->nombre,
                "quantity" => $detail->cantidad,
                "currency_id" => "COP",
                "unit_price" => (float) $detail->precio_unitario,
            ])->values()->all();

            if ((float) $sale->costo_envio > 0) {
                $items[] = [
                    "id" => "envio",
                    "title" => "Envío Suplementor",
                    "quantity" => 1,
                    "currency_id" => "COP",
                    "unit_price" => (float) $sale->costo_envio,
                ];
            }

            $frontendUrl = config("services.mercadopago.frontend_url");
            $returnUrl = $frontendUrl . (str_contains($frontendUrl, "?") ? "&" : "?")
                . "venta=" . $sale->id;
            $response = Http::withToken($accessToken)
                ->withHeaders(["X-Idempotency-Key" => "suplementor-sale-" . $sale->id])
                ->timeout(15)
                ->post("https://api.mercadopago.com/checkout/preferences", [
                    "items" => $items,
                    "payer" => ["email" => $request->user()->correo],
                    "external_reference" => (string) $sale->id,
                    "back_urls" => [
                        "success" => $returnUrl . "&pago=exitoso",
                        "failure" => $returnUrl . "&pago=fallido",
                        "pending" => $returnUrl . "&pago=pendiente",
                    ],
                    "auto_return" => "approved",
                ]);
        } catch (ConnectionException $error) {
            Log::warning("No se pudo conectar con Mercado Pago al crear una preferencia.", [
                "venta_id" => $sale->id,
                "error" => $error->getMessage(),
            ]);
            $this->releaseInventory($sale, "cancelado");

            return response()->json([
                "message" => "No fue posible conectar con Mercado Pago. Intenta nuevamente.",
            ], 503);
        }

        if ($response->failed()) {
            Log::warning("Mercado Pago rechazo la preferencia de pago.", [
                "venta_id" => $sale->id,
                "status" => $response->status(),
            ]);
            $this->releaseInventory($sale, "cancelado");

            return response()->json([
                "message" => "Mercado Pago no pudo iniciar el pago. Revisa las credenciales de prueba.",
            ], 502);
        }

        $preference = $response->json();
        $paymentUrl = $preference["sandbox_init_point"] ?? null;

        if (!$paymentUrl || empty($preference["id"])) {
            Log::warning("Mercado Pago devolvio una preferencia incompleta.", [
                "venta_id" => $sale->id,
            ]);
            $this->releaseInventory($sale, "cancelado");

            return response()->json([
                "message" => "Mercado Pago no devolvio una URL de pago utilizable para este entorno.",
            ], 502);
        }

        $sale->update(["preferencia_pago" => $preference["id"]]);

        return response()->json([
            "mensaje" => "Pedido creado. El inventario queda reservado mientras completas el pago.",
            "venta" => $sale->fresh()->load("details.product"),
            "url_pago" => $paymentUrl,
        ], 201);
    }

    public function simulateDemoPayment(Request $request, Sale $sale): JsonResponse
    {
        abort_unless($this->demoPaymentsEnabled(), 404);
        abort_unless(
            $sale->usuario_id === $request->user()->id || $request->user()->rol === "Administrador",
            403
        );

        $datos = $request->validate([
            "resultado" => ["required", Rule::in(["aprobado", "rechazado"])],
        ]);

        $venta = DB::transaction(function () use ($datos, $sale): Sale {
            $venta = Sale::query()->lockForUpdate()->findOrFail($sale->id);
            abort_unless($venta->estado_pago === "pendiente", 409, "Este pedido ya tiene un resultado de pago.");

            foreach ($venta->details()->get() as $detail) {
                Product::query()
                    ->whereKey($detail->producto_id)
                    ->lockForUpdate()
                    ->firstOrFail()
                    ->increment("stock", $detail->cantidad);
            }

            $venta->update([
                "estado_pago" => $datos["resultado"] === "aprobado"
                    ? "demo_aprobado"
                    : "demo_rechazado",
                "pago_id" => "DEMO-" . $venta->id,
            ]);

            return $venta->fresh()->load("details.product");
        }, attempts: 3);

        return response()->json([
            "mensaje" => "Resultado simulado guardado. No hubo cobro ni cambio neto de inventario.",
            "venta" => $venta,
        ]);
    }

    public function confirmPayment(Request $request, Sale $sale): JsonResponse
    {
        abort_unless(
            $sale->usuario_id === $request->user()->id || $request->user()->rol === "Administrador",
            403
        );

        $datos = $request->validate([
            "payment_id" => ["required", "string", "max:100"],
        ]);
        $accessToken = config("services.mercadopago.access_token");
        if (
            !is_string($accessToken)
            || !str_starts_with($accessToken, "TEST-")
            || !config("services.mercadopago.sandbox")
        ) {
            return response()->json([
                "message" => "El pago solo se puede verificar con las credenciales Mercado Pago de prueba TEST-.",
            ], 503);
        }

        try {
            $response = Http::withToken($accessToken)
                ->timeout(15)
                ->get("https://api.mercadopago.com/v1/payments/" . rawurlencode($datos["payment_id"]));
        } catch (ConnectionException $error) {
            Log::warning("No se pudo consultar el pago en Mercado Pago.", [
                "venta_id" => $sale->id,
                "error" => $error->getMessage(),
            ]);

            return response()->json([
                "message" => "No fue posible verificar el pago. Intenta actualizar el estado más tarde.",
            ], 503);
        }

        if ($response->failed()) {
            return response()->json([
                "message" => "Mercado Pago no reconoce el identificador de pago recibido.",
            ], 422);
        }

        $payment = $response->json();
        if (
            (string) ($payment["id"] ?? "") !== $datos["payment_id"]
            || (string) ($payment["external_reference"] ?? "") !== (string) $sale->id
            || ($payment["currency_id"] ?? "") !== "COP"
            || number_format((float) ($payment["transaction_amount"] ?? 0), 2, ".", "")
                !== number_format((float) $sale->total, 2, ".", "")
        ) {
            return response()->json([
                "message" => "Los datos del pago no coinciden con este pedido.",
            ], 422);
        }

        if (
            ($payment["status"] ?? null) === "approved"
            && !in_array($sale->estado_pago, ["pendiente", "aprobado"], true)
        ) {
            return response()->json([
                "message" => "Mercado Pago reporta un pago aprobado para un pedido ya cancelado. Contacta al administrador para revisar el pago.",
            ], 409);
        }

        $this->applyPaymentStatus($sale, $payment);

        return response()->json([
            "mensaje" => "Estado del pago verificado.",
            "venta" => $sale->fresh()->load("details.product"),
        ]);
    }

    public function refreshPayment(Request $request, Sale $sale): JsonResponse
    {
        abort_unless(
            $sale->usuario_id === $request->user()->id || $request->user()->rol === "Administrador",
            403
        );

        if (!$sale->pago_id) {
            return response()->json([
                "message" => "Este pedido todavía no tiene un pago para consultar.",
            ], 409);
        }

        $request->merge(["payment_id" => $sale->pago_id]);

        return $this->confirmPayment($request, $sale);
    }

    public function updateShipping(Request $request, Sale $sale): JsonResponse
    {
        $datos = $request->validate([
            "estado_envio" => [
                "required",
                Rule::in(["preparando", "enviado", "entregado"]),
            ],
        ]);

        if ($sale->estado_pago !== "aprobado") {
            throw ValidationException::withMessages([
                "estado_envio" => "Solo se pueden despachar pedidos con el pago aprobado.",
            ]);
        }

        $transiciones = [
            "pendiente" => ["preparando"],
            "preparando" => ["enviado"],
            "enviado" => ["entregado"],
            "entregado" => [],
        ];
        if (!in_array($datos["estado_envio"], $transiciones[$sale->estado_envio] ?? [], true)) {
            throw ValidationException::withMessages([
                "estado_envio" => "El estado del envío solo puede avanzar al siguiente paso.",
            ]);
        }

        $sale->update(["estado_envio" => $datos["estado_envio"]]);

        return response()->json([
            "mensaje" => "Estado de envío actualizado.",
            "venta" => $sale->fresh(),
        ]);
    }

    public function cancel(Request $request, Sale $sale): JsonResponse
    {
        if ($sale->estado_pago === "aprobado") {
            throw ValidationException::withMessages([
                "venta" => "Un pago aprobado no se puede cancelar desde el panel. Gestiona el reembolso con Mercado Pago.",
            ]);
        }

        if (in_array($sale->estado_pago, ["demo_aprobado", "demo_rechazado"], true)) {
            $sale->update(["estado_pago" => "cancelado"]);

            return response()->json([
                "mensaje" => "Pedido de demostración cancelado. No hubo cobro ni cambio de inventario.",
                "venta" => $sale->fresh(),
            ]);
        }

        $this->releaseInventory($sale, "cancelado");

        return response()->json([
            "mensaje" => "Pedido cancelado y reserva de inventario liberada.",
            "venta" => $sale->fresh(),
        ]);
    }

    private function applyPaymentStatus(Sale $sale, array $payment): void
    {
        $status = $payment["status"] ?? "pending";
        $paymentId = (string) ($payment["id"] ?? "");

        if ($status === "approved") {
            $sale->update([
                "estado_pago" => "aprobado",
                "pago_id" => $paymentId,
            ]);

            return;
        }

        if (in_array($status, ["rejected", "cancelled"], true)) {
            $this->releaseInventory(
                $sale,
                $status === "cancelled" ? "cancelado" : "rechazado",
                $paymentId
            );
            return;
        }

        $sale->update(["pago_id" => $paymentId]);
    }

    private function demoPaymentsEnabled(): bool
    {
        return app()->environment(["local", "testing"])
            && (bool) config("services.mercadopago.demo_payments");
    }

    private function releaseInventory(Sale $sale, string $paymentStatus, ?string $paymentId = null): void
    {
        DB::transaction(function () use ($sale, $paymentStatus, $paymentId): void {
            $lockedSale = Sale::query()->lockForUpdate()->findOrFail($sale->id);
            if ($lockedSale->estado_pago !== "pendiente") {
                return;
            }

            foreach ($lockedSale->details()->get() as $detail) {
                Product::query()
                    ->whereKey($detail->producto_id)
                    ->lockForUpdate()
                    ->firstOrFail()
                    ->increment("stock", $detail->cantidad);
            }

            $lockedSale->update([
                "estado_pago" => $paymentStatus,
                "pago_id" => $paymentId,
            ]);
        }, attempts: 3);
    }
}
