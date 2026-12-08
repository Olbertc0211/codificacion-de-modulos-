<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::get("/configuracion/checkout", function () {
    $costoEnvio = (float) config("suplementor.delivery_fee");
    if ($costoEnvio < 0) {
        return response()->json([
            "message" => "El costo de envío está mal configurado. Revisa SUPLEMENTOR_DELIVERY_FEE.",
        ], 503);
    }

    return response()->json([
        "costo_envio" => $costoEnvio,
        "moneda" => "COP",
        "modo_demo" => app()->environment(["local", "testing"])
            && (bool) config("services.mercadopago.demo_payments"),
    ]);
});
Route::post("/auth/login", [AuthController::class, "login"])
    ->middleware("throttle:5,1");
Route::post("/auth/register", [AuthController::class, "register"])
    ->middleware("throttle:3,1");
Route::get("/auth/email/verify/{user}", [AuthController::class, "verifyEmailChange"])
    ->middleware(["signed", "throttle:10,1"])
    ->name("profile.verify-email");

Route::get("/productos/destacados", [ProductController::class, "featured"]);
Route::get("/productos", [ProductController::class, "index"]);
Route::get("/productos/{product}", [ProductController::class, "show"]);

Route::middleware("auth:sanctum")->group(function (): void {
    Route::post("/auth/logout", [AuthController::class, "logout"]);
    Route::get("/auth/me", [AuthController::class, "me"]);
    Route::put("/auth/profile", [AuthController::class, "updateProfile"])
        ->middleware("throttle:5,1");
    Route::put("/auth/password", [AuthController::class, "changePassword"]);
    Route::put("/auth/recomendaciones", [AuthController::class, "updateRecommendationConsent"]);

    Route::post("/ventas", [SaleController::class, "store"]);
    Route::get("/mis-ventas", [SaleController::class, "mine"]);
    Route::post("/ventas/{sale}/pago/demo", [SaleController::class, "simulateDemoPayment"])
        ->middleware("throttle:10,1");
    Route::post("/ventas/{sale}/pago/confirmar", [SaleController::class, "confirmPayment"])
        ->middleware("throttle:10,1");
    Route::post("/ventas/{sale}/pago/actualizar", [SaleController::class, "refreshPayment"])
        ->middleware("throttle:10,1");

    Route::middleware("admin")->group(function (): void {
        Route::get("/usuarios", [UserController::class, "index"]);
        Route::post("/usuarios", [UserController::class, "store"]);
        Route::put("/usuarios/{user}/bloqueo", [UserController::class, "updateBlockStatus"]);
        Route::delete("/usuarios/{user}", [UserController::class, "destroy"]);
        Route::get("/usuarios/recomendaciones", [UserController::class, "recommendationRecipients"]);
        Route::post("/usuarios/{user}/recomendaciones", [UserController::class, "sendRecommendation"])
            ->middleware("throttle:10,1");
        Route::get("/ventas", [SaleController::class, "index"]);
        Route::put("/ventas/{sale}/envio", [SaleController::class, "updateShipping"]);
        Route::post("/ventas/{sale}/cancelar", [SaleController::class, "cancel"]);

        Route::post("/productos", [ProductController::class, "store"]);
        Route::put("/productos/{product}", [ProductController::class, "update"]);
        Route::delete("/productos/{product}", [ProductController::class, "destroy"]);
        Route::put("/inventario/{product}", [InventoryController::class, "update"]);
    });
});
