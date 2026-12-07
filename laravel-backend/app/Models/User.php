<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;
    use HasFactory;

    protected $table = "usuarios";

    public const CREATED_AT = "creado_en";
    public const UPDATED_AT = null;

    protected $fillable = [
        "nombre",
        "correo",
        "password",
        "rol",
        "telefono",
        "correo_pendiente",
        "correo_verificacion_token",
        "correo_verificacion_expira",
        "bloqueado_en",
        "acepta_recomendaciones",
        "acepta_recomendaciones_en",
    ];

    protected $hidden = [
        "password",
        "remember_token",
        "correo_verificacion_token",
    ];

    protected function casts(): array
    {
        return [
            "password" => "hashed",
            "acepta_recomendaciones" => "boolean",
            "acepta_recomendaciones_en" => "datetime",
            "correo_verificacion_expira" => "datetime",
            "bloqueado_en" => "datetime",
        ];
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, "usuario_id");
    }
}
