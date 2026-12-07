<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\RecommendationMail;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            "datos" => User::query()->latest("id")->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            "nombre" => ["required", "string", "max:100"],
            "correo" => ["required", "email", "max:150", "unique:usuarios,correo"],
            "password" => ["required", "string", "min:8"],
            "rol" => [
                "sometimes",
                Rule::in(["Administrador", "Empleado", "Cliente", "Supervisor"]),
            ],
        ]);

        $user = User::query()->create([
            "nombre" => $datos["nombre"],
            "correo" => $datos["correo"],
            "password" => Hash::make($datos["password"]),
            "rol" => $datos["rol"] ?? "Cliente",
        ]);

        return response()->json([
            "mensaje" => "Usuario creado.",
            "usuario" => $user,
        ], 201);
    }

    public function recommendationRecipients(): JsonResponse
    {
        return response()->json([
            "datos" => User::query()
                ->where("rol", "Cliente")
                ->where("acepta_recomendaciones", true)
                ->whereNull("bloqueado_en")
                ->orderBy("nombre")
                ->get(["id", "nombre", "correo", "acepta_recomendaciones"]),
        ]);
    }

    public function sendRecommendation(Request $request, User $user): JsonResponse
    {
        if ($user->rol !== "Cliente" || !$user->acepta_recomendaciones) {
            throw ValidationException::withMessages([
                "usuario" => "Este cliente no autorizo recibir recomendaciones por correo.",
            ]);
        }

        if (config("mail.default") !== "smtp") {
            return response()->json([
                "message" => "Configura un servicio SMTP en laravel-backend/.env antes de enviar correos.",
            ], 503);
        }

        $datos = $request->validate([
            "asunto" => ["required", "string", "min:4", "max:120"],
            "mensaje" => ["required", "string", "min:20", "max:4000"],
        ]);

        Mail::to($user->correo, $user->nombre)
            ->send(new RecommendationMail($datos["asunto"], $datos["mensaje"]));

        return response()->json([
            "mensaje" => "Recomendacion enviada a " . $user->correo . ".",
        ]);
    }

    public function updateBlockStatus(Request $request, User $user): JsonResponse
    {
        abort_unless($user->rol === "Cliente", 403, "Solo se pueden bloquear cuentas de clientes.");
        $datos = $request->validate([
            "bloqueado" => ["required", "boolean"],
        ]);

        $usuario = DB::transaction(function () use ($user, $datos): User {
            $usuario = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($usuario->rol === "Cliente", 403, "Solo se pueden bloquear cuentas de clientes.");

            $usuario->bloqueado_en = $datos["bloqueado"] ? now() : null;
            $usuario->save();
            if ($datos["bloqueado"]) {
                $usuario->tokens()->delete();
            }

            return $usuario->refresh();
        });

        return response()->json([
            "mensaje" => $datos["bloqueado"]
                ? "Cliente bloqueado y sesiones revocadas."
                : "Cliente reactivado. Debe iniciar sesión nuevamente.",
            "usuario" => $usuario,
        ]);
    }

    public function destroy(User $user): JsonResponse
    {
        abort_unless($user->rol === "Cliente", 403, "Solo se pueden borrar cuentas de clientes.");

        $eliminado = DB::transaction(function () use ($user): bool {
            $usuario = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($usuario->rol === "Cliente", 403, "Solo se pueden borrar cuentas de clientes.");

            if (Sale::query()->where("usuario_id", $usuario->id)->exists()) {
                return false;
            }

            $usuario->tokens()->delete();
            $usuario->delete();

            return true;
        });

        if (!$eliminado) {
            return response()->json([
                "message" => "No se puede borrar este cliente porque tiene pedidos asociados. Puedes bloquear su cuenta para impedir el acceso y conservar el historial.",
            ], 409);
        }

        return response()->json(["mensaje" => "Cuenta de cliente eliminada."]);
    }
}
