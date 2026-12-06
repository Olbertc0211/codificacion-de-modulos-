<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use HasFactory;

    protected $table = "productos";

    public const CREATED_AT = "creado_en";
    public const UPDATED_AT = null;

    protected $appends = ["image_url"];

    protected $fillable = [
        "nombre",
        "descripcion",
        "precio",
        "stock",
        "imagen_path",
        "destacado",
    ];

    protected function casts(): array
    {
        return [
            "precio" => "decimal:2",
            "stock" => "integer",
            "destacado" => "boolean",
        ];
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->imagen_path
            ? Storage::disk("public")->url($this->imagen_path)
            : null;
    }

    public function saleDetails(): HasMany
    {
        return $this->hasMany(SaleDetail::class, "producto_id");
    }
}
