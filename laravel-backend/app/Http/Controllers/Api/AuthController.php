<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\EmailChangeVerificationMail;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Throwable;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $request->merge([
            "nombre" => trim((string) $request->input("nombre")),
            "correo" => strtolower(trim((string) $request->input("correo"))),
        ]);

        $datos = $request->validate([
            "nombre" => ["required", "string", "max:100"],
            "correo" => ["required", "email", "max:150", Rule::unique("usuarios", "correo")],
            "password" => ["required", "string", "min:8", "confirmed"],
            "acepta_recomendaciones" => ["sometimes", "boolean"],
        ]);

        $aceptaRecomendaciones = $datos["acepta_recomendaciones"] ?? false;
        $user = User::query()->create([
            "nombre" => $datos["nombre"],
            "correo" => $datos["correo"],
            "password" => $datos["password"],
            "rol" => "Cliente",
            "acepta_recomendaciones" => $aceptaRecomendaciones,
            "acepta_recomendaciones_en" => $aceptaRecomendaciones ? now() : null,
        ]);
        $token = $user->createToken("suplementor-api")->plainTextToken;

        return response()->json([
            "mensaje" => "Cuenta creada correctamente.",
            "token" => $token,
            "token_type" => "Bearer",
            "usuario" => $user,
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            "correo" => ["required", "email", "max:150"],
            "password" => ["required", "string"],
        ]);

        $user = User::query()
            ->where("correo", $credentials["correo"])
            ->first();

        if (!$user || !Hash::check($credentials["password"], $user->password)) {
            return response()->json([
                "message" => "Las credenciales no son correctas.",
            ], 401);
        }

        if ($user->bloqueado_en) {
            return response()->json([
                "message" => "Esta cuenta está bloqueada. Comunícate con el administrador.",
            ], 403);
        }

        $token = $user->createToken("suplementor-api")->plainTextToken;

        return response()->json([
            "mensaje" => "Inicio de sesión exitoso.",
            "token" => $token,
            "token_type" => "Bearer",
            "usuario" => $user,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(["mensaje" => "Sesión cerrada."]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(["usuario" => $request->user()]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $request->merge([
            "nombre" => trim((string) $request->input("nombre")),
            "correo" => strtolower(trim((string) $request->input("correo"))),
            "telefono" => trim((string) $request->input("telefono")),
        ]);
        $user = $request->user();
        $datos = $request->validate([
            "nombre" => ["required", "string", "max:100"],
            "correo" => [
                "required",
                "email",
                "max:150",
                Rule::unique("usuarios", "correo")->ignore($user->id),
                Rule::unique("usuarios", "correo_pendiente")->ignore($user->id),
            ],
            "telefono" => ["nullable", "string", "max:30"],
            "current_password" => ["required", "string"],
        ]);

        if (!Hash::check($datos["current_password"], $user->password)) {
            throw ValidationException::withMessages([
                "current_password" => "La contraseña actual no es correcta.",
            ]);
        }

        $user->nombre = $datos["nombre"];
        $user->telefono = $datos["telefono"] ?: null;
        if ($datos["correo"] === $user->correo) {
            $user->forceFill([
                "nombre" => $datos["nombre"],
                "telefono" => $datos["telefono"] ?: null,
                "correo_pendiente" => null,
                "correo_verificacion_token" => null,
                "correo_verificacion_expira" => null,
            ])->save();

            return response()->json([
                "mensaje" => "Perfil actualizado.",
                "usuario" => $user,
            ]);
        }

        if (config("mail.default") !== "smtp") {
            return response()->json([
                "message" => "Configura SMTP antes de solicitar el cambio de correo.",
            ], 503);
        }

        $token = bin2hex(random_bytes(32));
        $user->correo_pendiente = $datos["correo"];
        $user->correo_verificacion_token = hash("sha256", $token);
        $user->correo_verificacion_expira = now()->addMinutes(60);
        $user->save();

        $url = URL::temporarySignedRoute(
            "profile.verify-email",
            now()->addMinutes(60),
            ["user" => $user->id, "token" => $token]
        );

        try {
            Mail::to($datos["correo"])->send(new EmailChangeVerificationMail($url));
        } catch (Throwable $error) {
            Log::error("No se pudo enviar el correo de verificacion de cambio de cuenta.", [
                "user_id" => $user->id,
                "error" => $error->getMessage(),
            ]);
            $user->forceFill([
                "correo_pendiente" => null,
                "correo_verificacion_token" => null,
                "correo_verificacion_expira" => null,
            ])->save();

            return response()->json([
                "message" => "No se pudo enviar el enlace de verificación. Revisa la configuración SMTP e intenta de nuevo.",
            ], 503);
        }

        return response()->json([
            "mensaje" => "Perfil actualizado. Revisa el nuevo correo para confirmar el cambio de dirección.",
            "usuario" => $user,
        ]);
    }

    public function verifyEmailChange(Request $request, int $user): JsonResponse
    {
        $account = User::query()->findOrFail($user);
        $token = (string) $request->query("token");
        if (
            !$account->correo_pendiente
            || !$account->correo_verificacion_token
            || !$account->correo_verificacion_expira
            || $account->correo_verificacion_expira->isPast()
            || !hash_equals($account->correo_verificacion_token, hash("sha256", $token))
        ) {
            return response()->json([
                "message" => "El enlace de verificación ya venció o no es válido.",
            ], 410);
        }

        if (User::query()
            ->where("correo", $account->correo_pendiente)
            ->where("id", "<>", $account->id)
            ->exists()) {
            $account->forceFill([
                "correo_pendiente" => null,
                "correo_verificacion_token" => null,
                "correo_verificacion_expira" => null,
            ])->save();

            return response()->json([
                "message" => "Ese correo ya está asociado a otra cuenta. Solicita el cambio con otra dirección.",
            ], 409);
        }

        $account->forceFill([
            "correo" => $account->correo_pendiente,
            "correo_pendiente" => null,
            "correo_verificacion_token" => null,
            "correo_verificacion_expira" => null,
        ])->save();
        $account->tokens()->delete();

        return response()->json([
            "mensaje" => "Correo actualizado correctamente. Inicia sesión con la nueva dirección.",
        ]);
    }

    public function updateRecommendationConsent(Request $request): JsonResponse
    {
        $datos = $request->validate([
            "acepta_recomendaciones" => ["required", "boolean"],
        ]);
        $user = $request->user();
        $consentimientoNuevo = (bool) $datos["acepta_recomendaciones"];
        if ($consentimientoNuevo && !$user->acepta_recomendaciones) {
            $user->acepta_recomendaciones_en = now();
        } elseif (!$consentimientoNuevo) {
            $user->acepta_recomendaciones_en = null;
        }
        $user->acepta_recomendaciones = $consentimientoNuevo;
        $user->save();

        return response()->json([
            "mensaje" => "Preferencia de correo actualizada.",
            "usuario" => $user,
        ]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $datos = $request->validate([
            "current_password" => ["required", "string"],
            "new_password" => ["required", "string", "min:8", "different:current_password", "confirmed"],
        ]);
        $user = $request->user();

        if (!Hash::check($datos["current_password"], $user->password)) {
            throw ValidationException::withMessages([
                "current_password" => "La contraseña actual no es correcta.",
            ]);
        }

        $user->password = $datos["new_password"];
        $user->save();
        $user->tokens()->delete();

        return response()->json([
            "mensaje" => "Contraseña actualizada. Inicia sesión con tu nueva contraseña.",
        ]);
    }
}
