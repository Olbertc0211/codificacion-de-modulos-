<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table("usuarios", function (Blueprint $table): void {
            $table->boolean("acepta_recomendaciones")->default(false);
            $table->timestamp("acepta_recomendaciones_en")->nullable();
        });

        Schema::table("ventas", function (Blueprint $table): void {
            $table->string("estado_pago", 30)->default("pendiente");
            $table->string("estado_envio", 30)->default("pendiente");
            $table->string("direccion_envio", 255);
            $table->string("ciudad_envio", 100);
            $table->string("departamento_envio", 100);
            $table->string("telefono_envio", 30);
            $table->decimal("costo_envio", 12, 2)->default(0);
            $table->string("preferencia_pago", 100)->nullable()->unique();
            $table->string("pago_id", 100)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table("ventas", function (Blueprint $table): void {
            $table->dropUnique(["preferencia_pago"]);
            $table->dropUnique(["pago_id"]);
            $table->dropColumn([
                "estado_pago",
                "estado_envio",
                "direccion_envio",
                "ciudad_envio",
                "departamento_envio",
                "telefono_envio",
                "costo_envio",
                "preferencia_pago",
                "pago_id",
            ]);
        });

        Schema::table("usuarios", function (Blueprint $table): void {
            $table->dropColumn(["acepta_recomendaciones", "acepta_recomendaciones_en"]);
        });
    }
};
