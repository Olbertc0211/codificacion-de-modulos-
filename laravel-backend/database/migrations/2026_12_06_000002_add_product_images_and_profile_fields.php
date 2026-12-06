<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table("productos", function (Blueprint $table): void {
            $table->string("imagen_path", 255)->nullable();
            $table->boolean("destacado")->default(false);
        });

        Schema::table("usuarios", function (Blueprint $table): void {
            $table->string("telefono", 30)->nullable();
            $table->string("correo_pendiente", 150)->nullable()->unique();
            $table->string("correo_verificacion_token", 64)->nullable();
            $table->timestamp("correo_verificacion_expira")->nullable();
        });
    }

    public function down(): void
    {
        Schema::table("usuarios", function (Blueprint $table): void {
            $table->dropUnique(["correo_pendiente"]);
            $table->dropColumn([
                "telefono",
                "correo_pendiente",
                "correo_verificacion_token",
                "correo_verificacion_expira",
            ]);
        });

        Schema::table("productos", function (Blueprint $table): void {
            $table->dropColumn(["imagen_path", "destacado"]);
        });
    }
};
