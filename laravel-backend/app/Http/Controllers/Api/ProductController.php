<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class ProductController extends Controller
{
    public function featured(): JsonResponse
    {
        $products = Product::query()
            ->where("stock", ">", 0)
            ->orderByDesc("destacado")
            ->latest("id")
            ->limit(8)
            ->get();

        return response()->json(["datos" => $products]);
    }

    public function index(): JsonResponse
    {
        return response()->json([
            "datos" => Product::query()->latest("id")->get(),
        ]);
    }

    public function show(Product $product): JsonResponse
    {
        return response()->json(["producto" => $product]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $this->validarProducto($request);
        if ($request->hasFile("imagen")) {
            $datos["imagen_path"] = $request->file("imagen")->store("productos", "public");
        }
        $datos["destacado"] = $datos["destacado"] ?? false;
        $product = Product::query()->create($datos);

        return response()->json([
            "mensaje" => "Producto creado.",
            "producto" => $product,
        ], 201);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        $datos = $this->validarProducto($request);
        $imagenAnterior = $product->imagen_path;
        if ($request->boolean("eliminar_imagen") && !$request->hasFile("imagen")) {
            $datos["imagen_path"] = null;
        }
        if ($request->hasFile("imagen")) {
            $datos["imagen_path"] = $request->file("imagen")->store("productos", "public");
        }
        $datos["destacado"] = $datos["destacado"] ?? false;
        $product->update($datos);
        if ($imagenAnterior && $imagenAnterior !== $product->imagen_path) {
            Storage::disk("public")->delete($imagenAnterior);
        }

        return response()->json([
            "mensaje" => "Producto actualizado.",
            "producto" => $product->refresh(),
        ]);
    }

    public function destroy(Product $product): JsonResponse
    {
        if ($product->saleDetails()->exists()) {
            return response()->json([
                "message" => "No se puede eliminar un producto incluido en ventas.",
            ], Response::HTTP_CONFLICT);
        }

        $imagen = $product->imagen_path;
        $product->delete();
        if ($imagen) {
            Storage::disk("public")->delete($imagen);
        }

        return response()->json(["mensaje" => "Producto eliminado."]);
    }

    private function validarProducto(Request $request): array
    {
        return $request->validate([
            "nombre" => ["required", "string", "max:120"],
            "descripcion" => ["required", "string", "max:255"],
            "precio" => ["required", "numeric", "min:0", "decimal:0,2"],
            "stock" => ["required", "integer", "min:0"],
            "destacado" => ["sometimes", "boolean"],
            "imagen" => ["nullable", "image", "mimes:jpg,jpeg,png,webp", "max:5120"],
            "eliminar_imagen" => ["sometimes", "boolean"],
        ]);
    }
}
