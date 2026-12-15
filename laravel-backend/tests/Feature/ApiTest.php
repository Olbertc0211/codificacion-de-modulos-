<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Mail\EmailChangeVerificationMail;
use Illuminate\Http\UploadedFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Http\Client\Request as HttpRequest;
use App\Mail\RecommendationMail;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_update_profile_and_verify_a_new_email_once(): void
    {
        Mail::fake();
        config(["mail.default" => "smtp"]);
        $client = User::query()->create([
            "nombre" => "Cliente inicial",
            "correo" => "inicial@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
        ]);
        $client->createToken("browser");

        $this->actingAs($client, "sanctum")
            ->putJson("/api/auth/profile", [
                "nombre" => "Cliente actualizado",
                "correo" => "nuevo@example.test",
                "telefono" => "3001234567",
                "current_password" => "correct-horse",
            ])
            ->assertOk()
            ->assertJsonPath("usuario.nombre", "Cliente actualizado")
            ->assertJsonPath("usuario.correo", "inicial@example.test")
            ->assertJsonPath("usuario.correo_pendiente", "nuevo@example.test")
            ->assertJsonPath("usuario.telefono", "3001234567");

        Mail::assertSent(EmailChangeVerificationMail::class, function ($mail) {
            $this->assertStringContainsString("/api/auth/email/verify/", $mail->verificationUrl);

            return true;
        });

        $mensaje = Mail::sent(EmailChangeVerificationMail::class)->first();
        $this->getJson($mensaje->verificationUrl)
            ->assertOk()
            ->assertJsonPath("mensaje", "Correo actualizado correctamente. Inicia sesión con la nueva dirección.");

        $this->assertDatabaseHas("usuarios", [
            "id" => $client->id,
            "correo" => "nuevo@example.test",
            "correo_pendiente" => null,
        ]);
        $this->assertDatabaseCount("personal_access_tokens", 0);

        $this->getJson($mensaje->verificationUrl)
            ->assertGone();
    }

    public function test_profile_changes_require_current_password_and_smtp_for_email_change(): void
    {
        $client = User::query()->create([
            "nombre" => "Cliente inicial",
            "correo" => "inicial@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
        ]);

        $this->actingAs($client, "sanctum")
            ->putJson("/api/auth/profile", [
                "nombre" => "Cambio sin clave",
                "correo" => "nuevo@example.test",
                "telefono" => "3001234567",
                "current_password" => "incorrecta",
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors("current_password");

        config(["mail.default" => "log"]);
        $this->putJson("/api/auth/profile", [
            "nombre" => "Cambio sin SMTP",
            "correo" => "nuevo@example.test",
            "telefono" => "3001234567",
            "current_password" => "correct-horse",
        ])->assertServiceUnavailable();

        $this->assertDatabaseHas("usuarios", [
            "id" => $client->id,
            "nombre" => "Cliente inicial",
            "correo" => "inicial@example.test",
            "telefono" => null,
            "correo_pendiente" => null,
        ]);
    }

    public function test_login_returns_a_bearer_token(): void
    {
        User::query()->create([
            "nombre" => "Admin",
            "correo" => "admin@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Administrador",
        ]);

        $this->postJson("/api/auth/login", [
            "correo" => "admin@example.test",
            "password" => "correct-horse",
        ])
            ->assertOk()
            ->assertJsonPath("usuario.rol", "Administrador")
            ->assertJsonPath("token_type", "Bearer")
            ->assertJsonStructure(["token", "usuario" => ["id", "nombre", "correo"]]);
    }

    public function test_administrator_can_block_and_reactivate_a_customer_account(): void
    {
        $administrator = User::query()->create([
            "nombre" => "Admin",
            "correo" => "admin-bloqueo@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Administrador",
        ]);
        $client = User::query()->create([
            "nombre" => "Cliente",
            "correo" => "cliente-bloqueo@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
        ]);
        $client->createToken("browser");

        $this->actingAs($administrator, "sanctum")
            ->putJson("/api/usuarios/{$client->id}/bloqueo", ["bloqueado" => true])
            ->assertOk()
            ->assertJsonPath("usuario.rol", "Cliente");

        $this->assertNotNull($client->fresh()->bloqueado_en);
        $this->assertDatabaseMissing("personal_access_tokens", ["tokenable_id" => $client->id]);
        $this->postJson("/api/auth/login", [
            "correo" => "cliente-bloqueo@example.test",
            "password" => "correct-horse",
        ])->assertForbidden()->assertJsonPath(
            "message",
            "Esta cuenta está bloqueada. Comunícate con el administrador."
        );

        $this->putJson("/api/usuarios/{$client->id}/bloqueo", ["bloqueado" => false])
            ->assertOk()
            ->assertJsonPath("usuario.bloqueado_en", null);
        $this->postJson("/api/auth/login", [
            "correo" => "cliente-bloqueo@example.test",
            "password" => "correct-horse",
        ])->assertOk();
    }

    public function test_administrator_can_delete_only_customers_without_sales(): void
    {
        $administrator = User::query()->create([
            "nombre" => "Admin",
            "correo" => "admin-borrar@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Administrador",
        ]);
        $clientWithoutSales = User::query()->create([
            "nombre" => "Cliente sin pedidos",
            "correo" => "sin-pedidos@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
        ]);
        $clientWithSales = User::query()->create([
            "nombre" => "Cliente con pedidos",
            "correo" => "con-pedidos@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
        ]);
        Sale::query()->create([
            "usuario_id" => $clientWithSales->id,
            "total" => 10000,
            "direccion_envio" => "Calle 1",
            "ciudad_envio" => "Bogota",
            "departamento_envio" => "Cundinamarca",
            "telefono_envio" => "3001234567",
        ]);

        $this->actingAs($administrator, "sanctum")
            ->deleteJson("/api/usuarios/{$clientWithoutSales->id}")
            ->assertOk();
        $this->assertDatabaseMissing("usuarios", ["id" => $clientWithoutSales->id]);

        $this->deleteJson("/api/usuarios/{$clientWithSales->id}")
            ->assertConflict()
            ->assertJsonPath(
                "message",
                "No se puede borrar este cliente porque tiene pedidos asociados. Puedes bloquear su cuenta para impedir el acceso y conservar el historial."
            );
        $this->assertDatabaseHas("usuarios", ["id" => $clientWithSales->id]);
        $this->assertDatabaseHas("ventas", ["usuario_id" => $clientWithSales->id]);

        $this->deleteJson("/api/usuarios/{$administrator->id}")
            ->assertForbidden();
        $this->assertDatabaseHas("usuarios", ["id" => $administrator->id]);
    }

    public function test_customer_and_administrator_can_view_order_history_with_product_details(): void
    {
        $administrator = User::query()->create([
            "nombre" => "Admin",
            "correo" => "admin-historial@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Administrador",
        ]);
        $client = User::query()->create([
            "nombre" => "Cliente historial",
            "correo" => "cliente-historial@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
        ]);
        $otherClient = User::query()->create([
            "nombre" => "Otro cliente",
            "correo" => "otro-historial@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
        ]);
        $product = Product::query()->create([
            "nombre" => "Proteína de historial",
            "descripcion" => "Producto para validar el detalle del pedido",
            "precio" => 25000,
            "stock" => 5,
        ]);

        $createSale = function (User $owner, int $quantity) use ($product): Sale {
            $sale = Sale::query()->create([
                "usuario_id" => $owner->id,
                "total" => 25000 * $quantity,
                "direccion_envio" => "Calle 10",
                "ciudad_envio" => "Bogota",
                "departamento_envio" => "Cundinamarca",
                "telefono_envio" => "3001234567",
            ]);
            $sale->details()->create([
                "producto_id" => $product->id,
                "cantidad" => $quantity,
                "precio_unitario" => $product->precio,
            ]);

            return $sale;
        };
        $clientSale = $createSale($client, 2);
        $otherSale = $createSale($otherClient, 1);

        $this->actingAs($client, "sanctum")
            ->getJson("/api/mis-ventas")
            ->assertOk()
            ->assertJsonCount(1, "datos")
            ->assertJsonPath("datos.0.id", $clientSale->id)
            ->assertJsonPath("datos.0.details.0.cantidad", 2)
            ->assertJsonPath("datos.0.details.0.product.nombre", "Proteína de historial")
            ->assertJsonPath("datos.0.costo_envio", "0.00");

        $this->actingAs($administrator, "sanctum")
            ->getJson("/api/ventas")
            ->assertOk()
            ->assertJsonCount(2, "datos")
            ->assertJsonPath("datos.0.user.correo", "otro-historial@example.test")
            ->assertJsonPath("datos.0.details.0.product.nombre", "Proteína de historial")
            ->assertJsonPath("datos.1.user.correo", "cliente-historial@example.test")
            ->assertJsonPath("datos.1.details.0.cantidad", 2);

        $this->actingAs($client, "sanctum")
            ->getJson("/api/ventas")
            ->assertForbidden();
    }

    public function test_non_administrator_cannot_block_or_delete_customers(): void
    {
        $client = User::query()->create([
            "nombre" => "Cliente",
            "correo" => "cliente-no-admin@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
        ]);

        $this->actingAs($client, "sanctum")
            ->putJson("/api/usuarios/{$client->id}/bloqueo", ["bloqueado" => true])
            ->assertForbidden();
        $this->deleteJson("/api/usuarios/{$client->id}")
            ->assertForbidden();
        $this->assertNull($client->fresh()->bloqueado_en);
        $this->assertDatabaseHas("usuarios", ["id" => $client->id]);
    }

    public function test_public_registration_creates_a_client_and_returns_a_token(): void
    {
        $respuesta = $this->postJson("/api/auth/register", [
            "nombre" => "  Cliente nuevo  ",
            "correo" => " NUEVO@example.test ",
            "password" => "strong-password",
            "password_confirmation" => "strong-password",
            "acepta_recomendaciones" => true,
            "rol" => "Administrador",
        ]);

        $respuesta
            ->assertCreated()
            ->assertJsonPath("usuario.nombre", "Cliente nuevo")
            ->assertJsonPath("usuario.correo", "nuevo@example.test")
            ->assertJsonPath("usuario.rol", "Cliente")
            ->assertJsonPath("usuario.acepta_recomendaciones", true)
            ->assertJsonPath("token_type", "Bearer")
            ->assertJsonMissingPath("usuario.password")
            ->assertJsonStructure(["token", "usuario" => ["id", "nombre", "correo", "rol"]]);

        $this->assertDatabaseHas("usuarios", [
            "correo" => "nuevo@example.test",
            "rol" => "Cliente",
            "acepta_recomendaciones" => true,
        ]);
        $this->withToken($respuesta->json("token"))
            ->getJson("/api/auth/me")
            ->assertOk()
            ->assertJsonPath("usuario.correo", "nuevo@example.test")
            ->assertJsonPath("usuario.rol", "Cliente");
        $this->assertTrue(Hash::check(
            "strong-password",
            User::query()->where("correo", "nuevo@example.test")->value("password")
        ));
    }

    public function test_customer_can_update_email_recommendation_consent(): void
    {
        $client = User::query()->create([
            "nombre" => "Cliente",
            "correo" => "consentimiento@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
        ]);

        $this->actingAs($client, "sanctum")
            ->putJson("/api/auth/recomendaciones", ["acepta_recomendaciones" => true])
            ->assertOk()
            ->assertJsonPath("usuario.acepta_recomendaciones", true);

        $this->assertDatabaseHas("usuarios", [
            "id" => $client->id,
            "acepta_recomendaciones" => true,
        ]);
    }

    public function test_administrator_can_send_email_only_to_a_consenting_customer(): void
    {
        Mail::fake();
        config(["mail.default" => "smtp"]);
        $administrator = User::query()->create([
            "nombre" => "Admin",
            "correo" => "admin@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Administrador",
        ]);
        $client = User::query()->create([
            "nombre" => "Cliente autorizado",
            "correo" => "autorizado@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
            "acepta_recomendaciones" => true,
        ]);
        $clientWithoutConsent = User::query()->create([
            "nombre" => "Cliente sin permiso",
            "correo" => "sin-permiso@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
        ]);

        $this->actingAs($administrator, "sanctum")
            ->postJson("/api/usuarios/{$client->id}/recomendaciones", [
                "asunto" => "Opciones para tus objetivos",
                "mensaje" => "Revisa las opciones disponibles en nuestro catálogo.",
            ])
            ->assertOk();

        Mail::assertSent(RecommendationMail::class, fn ($mail) =>
            $mail->messageText === "Revisa las opciones disponibles en nuestro catálogo."
            && $mail->hasTo("autorizado@example.test")
        );

        $this->postJson("/api/usuarios/{$clientWithoutConsent->id}/recomendaciones", [
            "asunto" => "Opciones para tus objetivos",
            "mensaje" => "Revisa las opciones disponibles en nuestro catálogo.",
        ])->assertUnprocessable()->assertJsonValidationErrors("usuario");

        Mail::assertSentTimes(RecommendationMail::class, 1);
    }

    public function test_mail_sending_requires_smtp_configuration(): void
    {
        config(["mail.default" => "log"]);
        $administrator = User::query()->create([
            "nombre" => "Admin",
            "correo" => "admin@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Administrador",
        ]);
        $client = User::query()->create([
            "nombre" => "Cliente autorizado",
            "correo" => "autorizado@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
            "acepta_recomendaciones" => true,
        ]);

        $this->actingAs($administrator, "sanctum")
            ->postJson("/api/usuarios/{$client->id}/recomendaciones", [
                "asunto" => "Opciones para tus objetivos",
                "mensaje" => "Revisa las opciones disponibles en nuestro catálogo.",
            ])
            ->assertServiceUnavailable()
            ->assertJsonPath("message", "Configura un servicio SMTP en laravel-backend/.env antes de enviar correos.");
    }

    public function test_public_registration_rejects_duplicate_email_and_invalid_password_confirmation(): void
    {
        User::query()->create([
            "nombre" => "Cliente existente",
            "correo" => "existente@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
        ]);

        $this->postJson("/api/auth/register", [
            "nombre" => "Duplicado",
            "correo" => "existente@example.test",
            "password" => "strong-password",
            "password_confirmation" => "strong-password",
        ])->assertUnprocessable()->assertJsonValidationErrors("correo");

        $this->postJson("/api/auth/register", [
            "nombre" => "No confirmado",
            "correo" => "sin-confirmar@example.test",
            "password" => "strong-password",
            "password_confirmation" => "different-password",
        ])->assertUnprocessable()->assertJsonValidationErrors("password");

        $this->assertDatabaseMissing("usuarios", [
            "correo" => "sin-confirmar@example.test",
        ]);
    }

    public function test_unauthenticated_client_cannot_register_a_sale(): void
    {
        $this->postJson("/api/ventas", [
            "productos" => [
                ["producto_id" => 1, "cantidad" => 1],
            ],
        ])->assertUnauthorized();
    }

    public function test_only_administrators_can_create_products(): void
    {
        $client = User::query()->create([
            "nombre" => "Cliente",
            "correo" => "cliente@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
        ]);

        $this->actingAs($client, "sanctum")
            ->postJson("/api/productos", [
                "nombre" => "Proteína Whey",
                "descripcion" => "Proteína de rápida absorción",
                "precio" => 120000,
                "stock" => 5,
            ])
            ->assertForbidden();
    }

    public function test_administrator_can_upload_feature_and_replace_a_product_image(): void
    {
        Storage::fake("public");
        $administrator = User::query()->create([
            "nombre" => "Admin",
            "correo" => "admin@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Administrador",
        ]);

        $respuesta = $this->actingAs($administrator, "sanctum")
            ->post("/api/productos", [
                "nombre" => "Proteína de prueba",
                "descripcion" => "Producto para probar fotografías",
                "precio" => "120000",
                "stock" => "5",
                "destacado" => "1",
                "imagen" => UploadedFile::fake()->createWithContent(
                    "proteina.png",
                    base64_decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC")
                ),
            ], ["Accept" => "application/json"])
            ->assertCreated()
            ->assertJsonPath("producto.destacado", true);

        $productoId = $respuesta->json("producto.id");
        $producto = Product::query()->findOrFail($productoId);
        $imagenAnterior = $producto->imagen_path;
        Storage::disk("public")->assertExists($imagenAnterior);
        $this->assertStringContainsString("/storage/productos/", $respuesta->json("producto.image_url"));
        $this->getJson("/api/productos/destacados")
            ->assertOk()
            ->assertJsonPath("datos.0.id", $productoId)
            ->assertJsonPath("datos.0.destacado", true);
        $novedad = Product::query()->create([
            "nombre" => "Novedad reciente",
            "descripcion" => "Producto nuevo en el catálogo",
            "precio" => 10000,
            "stock" => 2,
        ]);

        $this->actingAs($administrator, "sanctum")
            ->post("/api/productos/{$productoId}", [
                "_method" => "PUT",
                "nombre" => "Proteína actualizada",
                "descripcion" => "Nueva foto y texto",
                "precio" => "125000",
                "stock" => "4",
                "destacado" => "0",
                "imagen" => UploadedFile::fake()->createWithContent(
                    "actualizada.png",
                    base64_decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC")
                ),
            ], ["Accept" => "application/json"])
            ->assertOk()
            ->assertJsonPath("producto.destacado", false)
            ->assertJsonPath("producto.nombre", "Proteína actualizada");

        Storage::disk("public")->assertMissing($imagenAnterior);
        Storage::disk("public")->assertExists(Product::query()->findOrFail($productoId)->imagen_path);

        $this->getJson("/api/productos/destacados")
            ->assertOk()
            ->assertJsonPath("datos.0.id", $novedad->id)
            ->assertJsonPath("datos.1.id", $productoId)
            ->assertJsonPath("datos.1.destacado", false);
    }

    public function test_non_administrator_cannot_upload_product_images(): void
    {
        Storage::fake("public");
        $client = User::query()->create([
            "nombre" => "Cliente",
            "correo" => "cliente-foto@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
        ]);

        $this->actingAs($client, "sanctum")
            ->post("/api/productos", [
                "nombre" => "No autorizado",
                "descripcion" => "No debe poder crear el producto",
                "precio" => "1000",
                "stock" => "1",
                "imagen" => UploadedFile::fake()->createWithContent(
                    "no-autorizada.png",
                    base64_decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC")
                ),
            ], ["Accept" => "application/json"])
            ->assertForbidden();

        $this->assertDatabaseCount("productos", 0);
        $this->assertSame([], Storage::disk("public")->allFiles());
    }

    public function test_administrator_can_create_another_administrator(): void
    {
        $administrator = User::query()->create([
            "nombre" => "Admin principal",
            "correo" => "principal@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Administrador",
        ]);

        $this->actingAs($administrator, "sanctum")
            ->postJson("/api/usuarios", [
                "nombre" => "Nuevo administrador",
                "correo" => "nuevo-admin@example.test",
                "password" => "strong-password",
                "rol" => "Administrador",
            ])
            ->assertCreated()
            ->assertJsonPath("usuario.rol", "Administrador")
            ->assertJsonMissingPath("usuario.password");

        $this->assertDatabaseHas("usuarios", [
            "correo" => "nuevo-admin@example.test",
            "rol" => "Administrador",
        ]);
        $this->assertTrue(Hash::check(
            "strong-password",
            User::query()->where("correo", "nuevo-admin@example.test")->value("password")
        ));
    }

    public function test_non_administrator_cannot_create_an_administrator_account(): void
    {
        $client = User::query()->create([
            "nombre" => "Cliente",
            "correo" => "cliente@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
        ]);

        $this->actingAs($client, "sanctum")
            ->postJson("/api/usuarios", [
                "nombre" => "Admin no autorizado",
                "correo" => "no-autorizado@example.test",
                "password" => "strong-password",
                "rol" => "Administrador",
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing("usuarios", [
            "correo" => "no-autorizado@example.test",
        ]);
    }

    public function test_guest_cannot_create_user_accounts(): void
    {
        $this->postJson("/api/usuarios", [
            "nombre" => "Usuario no autorizado",
            "correo" => "guest@example.test",
            "password" => "strong-password",
            "rol" => "Administrador",
        ])->assertUnauthorized();

        $this->assertDatabaseMissing("usuarios", [
            "correo" => "guest@example.test",
        ]);
    }

    public function test_authenticated_user_can_change_password_and_old_tokens_are_revoked(): void
    {
        $user = User::query()->create([
            "nombre" => "Cliente",
            "correo" => "cambio@example.test",
            "password" => Hash::make("old-password"),
            "rol" => "Cliente",
        ]);
        $token = $user->createToken("browser")->plainTextToken;

        $this->withToken($token)
            ->putJson("/api/auth/password", [
                "current_password" => "old-password",
                "new_password" => "new-strong-password",
                "new_password_confirmation" => "new-strong-password",
            ])
            ->assertOk()
            ->assertJsonPath("mensaje", "Contraseña actualizada. Inicia sesión con tu nueva contraseña.");

        $this->assertTrue(Hash::check("new-strong-password", $user->refresh()->password));
        $this->assertDatabaseCount("personal_access_tokens", 0);
        Auth::forgetGuards();
        $this->withToken($token)
            ->getJson("/api/auth/me")
            ->assertUnauthorized();
    }

    public function test_password_change_rejects_an_incorrect_current_password(): void
    {
        $user = User::query()->create([
            "nombre" => "Cliente",
            "correo" => "clave-incorrecta@example.test",
            "password" => Hash::make("old-password"),
            "rol" => "Cliente",
        ]);
        $token = $user->createToken("browser")->plainTextToken;

        $this->withToken($token)
            ->putJson("/api/auth/password", [
                "current_password" => "wrong-password",
                "new_password" => "new-strong-password",
                "new_password_confirmation" => "new-strong-password",
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors("current_password");

        $this->assertTrue(Hash::check("old-password", $user->refresh()->password));
    }

    public function test_checkout_creates_sandbox_preference_and_reserves_stock(): void
    {
        config([
            "services.mercadopago.access_token" => "TEST-token",
            "services.mercadopago.sandbox" => true,
            "services.mercadopago.demo_payments" => false,
            "suplementor.delivery_fee" => 8000,
        ]);
        Http::fake([
            "api.mercadopago.com/checkout/preferences" => Http::response([
                "id" => "preference-test-1",
                "sandbox_init_point" => "https://sandbox.mercadopago.com.co/checkout/v1/redirect?pref_id=test",
                "init_point" => "https://www.mercadopago.com.co/checkout/v1/redirect?pref_id=live",
            ], 201),
        ]);
        $user = User::query()->create([
            "nombre" => "Cliente",
            "correo" => "cliente@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
        ]);

        $product = Product::query()->create([
            "nombre" => "Proteína Whey",
            "descripcion" => "Proteína de rápida absorción",
            "precio" => 120000,
            "stock" => 5,
        ]);

        $this->actingAs($user, "sanctum")
            ->postJson("/api/ventas", [
                "direccion_envio" => "Calle 10 # 20-30",
                "ciudad_envio" => "Bogota",
                "departamento_envio" => "Cundinamarca",
                "telefono_envio" => "3001234567",
                "productos" => [
                    ["producto_id" => $product->id, "cantidad" => 2],
                    ["producto_id" => $product->id, "cantidad" => 1],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath("venta.total", "368000.00")
            ->assertJsonPath("venta.costo_envio", "8000.00")
            ->assertJsonPath("venta.estado_pago", "pendiente")
            ->assertJsonPath("venta.details.0.cantidad", 3)
            ->assertJsonPath("url_pago", "https://sandbox.mercadopago.com.co/checkout/v1/redirect?pref_id=test");

        $this->assertDatabaseHas("productos", [
            "id" => $product->id,
            "stock" => 2,
        ]);
        Http::assertSent(fn (HttpRequest $request) =>
            $request->url() === "https://api.mercadopago.com/checkout/preferences"
            && $request->hasHeader("X-Idempotency-Key", "suplementor-sale-1")
            && $request["items"][0]["quantity"] === 3
            && $request["items"][1]["unit_price"] === 8000.0
        );
    }

    public function test_payment_confirmation_verifies_mercado_pago_and_releases_stock_once_on_rejection(): void
    {
        config([
            "services.mercadopago.access_token" => "TEST-token",
            "services.mercadopago.sandbox" => true,
            "services.mercadopago.demo_payments" => false,
            "suplementor.delivery_fee" => 0,
        ]);
        $saleId = null;
        Http::fake([
            "api.mercadopago.com/checkout/preferences" => Http::response([
                "id" => "preference-test-2",
                "sandbox_init_point" => "https://sandbox.mercadopago.com.co/checkout/test",
            ], 201),
            "api.mercadopago.com/v1/payments/987654" => function () use (&$saleId) {
                return Http::response([
                    "id" => 987654,
                    "status" => "rejected",
                    "external_reference" => (string) $saleId,
                    "currency_id" => "COP",
                    "transaction_amount" => 120000,
                ]);
            },
        ]);
        $client = User::query()->create([
            "nombre" => "Cliente",
            "correo" => "checkout@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
        ]);
        $product = Product::query()->create([
            "nombre" => "Proteína",
            "descripcion" => "Suplemento de prueba",
            "precio" => 120000,
            "stock" => 2,
        ]);

        $pedido = $this->actingAs($client, "sanctum")
            ->postJson("/api/ventas", [
                "direccion_envio" => "Calle 10 # 20-30",
                "ciudad_envio" => "Bogota",
                "departamento_envio" => "Cundinamarca",
                "telefono_envio" => "3001234567",
                "productos" => [["producto_id" => $product->id, "cantidad" => 1]],
            ])
            ->assertCreated()
            ->json("venta");
        $saleId = $pedido["id"];

        $this->postJson("/api/ventas/{$saleId}/pago/confirmar", ["payment_id" => "987654"])
            ->assertOk()
            ->assertJsonPath("venta.estado_pago", "rechazado");
        $this->assertSame(2, $product->fresh()->stock);

        $this->postJson("/api/ventas/{$saleId}/pago/confirmar", ["payment_id" => "987654"])
            ->assertOk()
            ->assertJsonPath("venta.estado_pago", "rechazado");
        $this->assertSame(2, $product->fresh()->stock);
    }

    public function test_customer_can_refresh_a_pending_payment_after_returning_to_account(): void
    {
        config([
            "services.mercadopago.access_token" => "TEST-token",
            "services.mercadopago.sandbox" => true,
            "services.mercadopago.demo_payments" => false,
            "suplementor.delivery_fee" => 0,
        ]);
        $saleId = null;
        $paymentStatus = "pending";
        Http::fake([
            "api.mercadopago.com/checkout/preferences" => Http::response([
                "id" => "preference-test-3",
                "sandbox_init_point" => "https://sandbox.mercadopago.com.co/checkout/test",
            ], 201),
            "api.mercadopago.com/v1/payments/987655" => function () use (&$saleId, &$paymentStatus) {
                return Http::response([
                    "id" => 987655,
                    "status" => $paymentStatus,
                    "external_reference" => (string) $saleId,
                    "currency_id" => "COP",
                    "transaction_amount" => 120000,
                ]);
            },
        ]);
        $client = User::query()->create([
            "nombre" => "Cliente",
            "correo" => "pago-pendiente@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
        ]);
        $product = Product::query()->create([
            "nombre" => "Proteína",
            "descripcion" => "Suplemento de prueba",
            "precio" => 120000,
            "stock" => 2,
        ]);

        $pedido = $this->actingAs($client, "sanctum")
            ->postJson("/api/ventas", [
                "direccion_envio" => "Calle 10 # 20-30",
                "ciudad_envio" => "Bogota",
                "departamento_envio" => "Cundinamarca",
                "telefono_envio" => "3001234567",
                "productos" => [["producto_id" => $product->id, "cantidad" => 1]],
            ])
            ->assertCreated()
            ->json("venta");
        $saleId = $pedido["id"];

        $this->postJson("/api/ventas/{$saleId}/pago/confirmar", ["payment_id" => "987655"])
            ->assertOk()
            ->assertJsonPath("venta.estado_pago", "pendiente")
            ->assertJsonPath("venta.pago_id", "987655");
        $this->assertSame(1, $product->fresh()->stock);

        $paymentStatus = "approved";
        $this->postJson("/api/ventas/{$saleId}/pago/actualizar")
            ->assertOk()
            ->assertJsonPath("venta.estado_pago", "aprobado");
        $this->assertSame(1, $product->fresh()->stock);
    }

    public function test_local_demo_checkout_simulates_both_results_without_payment_or_inventory_changes(): void
    {
        config([
            "app.env" => "testing",
            "services.mercadopago.access_token" => null,
            "services.mercadopago.demo_payments" => true,
            "suplementor.delivery_fee" => 0,
        ]);
        Http::preventStrayRequests();
        $client = User::query()->create([
            "nombre" => "Cliente demo",
            "correo" => "demo@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
        ]);
        $product = Product::query()->create([
            "nombre" => "Proteína de demostración",
            "descripcion" => "Producto para probar el modo local",
            "precio" => 120000,
            "stock" => 2,
        ]);
        $datosPedido = [
            "direccion_envio" => "Calle 10 # 20-30",
            "ciudad_envio" => "Bogota",
            "departamento_envio" => "Cundinamarca",
            "telefono_envio" => "3001234567",
            "productos" => [["producto_id" => $product->id, "cantidad" => 1]],
        ];

        $this->getJson("/api/configuracion/checkout")
            ->assertOk()
            ->assertJsonPath("modo_demo", true);
        $pedidoAprobado = $this->actingAs($client, "sanctum")
            ->postJson("/api/ventas", $datosPedido)
            ->assertCreated()
            ->assertJsonPath("modo_demo", true)
            ->assertJsonPath("venta.estado_pago", "pendiente")
            ->json("venta");

        $this->postJson("/api/ventas/{$pedidoAprobado["id"]}/pago/demo", [
            "resultado" => "aprobado",
        ])
            ->assertOk()
            ->assertJsonPath("venta.estado_pago", "demo_aprobado")
            ->assertJsonPath("venta.pago_id", "DEMO-{$pedidoAprobado["id"]}");

        $administrator = User::query()->create([
            "nombre" => "Admin",
            "correo" => "demo-admin@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Administrador",
        ]);
        $this->actingAs($administrator, "sanctum")
            ->postJson("/api/ventas/{$pedidoAprobado["id"]}/cancelar")
            ->assertOk()
            ->assertJsonPath("venta.estado_pago", "cancelado");

        $this->actingAs($client, "sanctum");
        $pedidoRechazado = $this->postJson("/api/ventas", $datosPedido)
            ->assertCreated()
            ->json("venta");
        $this->postJson("/api/ventas/{$pedidoRechazado["id"]}/pago/demo", [
            "resultado" => "rechazado",
        ])
            ->assertOk()
            ->assertJsonPath("venta.estado_pago", "demo_rechazado");

        $this->assertSame(2, $product->fresh()->stock);
        Http::assertNothingSent();
    }

    public function test_demo_payments_are_disabled_outside_local_environment_and_only_owner_can_simulate(): void
    {
        config([
            "app.env" => "production",
            "services.mercadopago.access_token" => null,
            "services.mercadopago.demo_payments" => true,
            "suplementor.delivery_fee" => 0,
        ]);
        $this->app["env"] = "production";
        $client = User::query()->create([
            "nombre" => "Cliente",
            "correo" => "demo-owner@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
        ]);
        $product = Product::query()->create([
            "nombre" => "Proteína",
            "descripcion" => "Suplemento de prueba",
            "precio" => 120000,
            "stock" => 2,
        ]);
        $datosPedido = [
            "direccion_envio" => "Calle 10 # 20-30",
            "ciudad_envio" => "Bogota",
            "departamento_envio" => "Cundinamarca",
            "telefono_envio" => "3001234567",
            "productos" => [["producto_id" => $product->id, "cantidad" => 1]],
        ];

        $this->getJson("/api/configuracion/checkout")
            ->assertOk()
            ->assertJsonPath("modo_demo", false);
        $this->actingAs($client, "sanctum")
            ->postJson("/api/ventas", $datosPedido)
            ->assertServiceUnavailable();
        $this->assertDatabaseCount("ventas", 0);

        $this->app["env"] = "testing";
        $pedido = $this->postJson("/api/ventas", $datosPedido)
            ->assertCreated()
            ->json("venta");
        $otroCliente = User::query()->create([
            "nombre" => "Otro cliente",
            "correo" => "demo-other@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
        ]);

        $this->actingAs($otroCliente, "sanctum")
            ->postJson("/api/ventas/{$pedido["id"]}/pago/demo", ["resultado" => "aprobado"])
            ->assertForbidden();

        $this->app["env"] = "production";
        $this->actingAs($client, "sanctum")
            ->postJson("/api/ventas/{$pedido["id"]}/pago/demo", ["resultado" => "aprobado"])
            ->assertNotFound();
        $this->assertDatabaseHas("ventas", [
            "id" => $pedido["id"],
            "estado_pago" => "pendiente",
        ]);
    }

    public function test_checkout_requires_mercado_pago_credentials_before_reserving_stock(): void
    {
        config([
            "services.mercadopago.access_token" => null,
            "services.mercadopago.demo_payments" => false,
        ]);
        $client = User::query()->create([
            "nombre" => "Cliente",
            "correo" => "sin-pago@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
        ]);
        $product = Product::query()->create([
            "nombre" => "Proteína",
            "descripcion" => "Suplemento de prueba",
            "precio" => 120000,
            "stock" => 2,
        ]);

        $this->actingAs($client, "sanctum")
            ->postJson("/api/ventas", [
                "direccion_envio" => "Calle 10 # 20-30",
                "ciudad_envio" => "Bogota",
                "departamento_envio" => "Cundinamarca",
                "telefono_envio" => "3001234567",
                "productos" => [["producto_id" => $product->id, "cantidad" => 1]],
            ])
            ->assertServiceUnavailable();

        config(["services.mercadopago.access_token" => "APP_USR-production-token"]);
        $this->postJson("/api/ventas", [
            "direccion_envio" => "Calle 10 # 20-30",
            "ciudad_envio" => "Bogota",
            "departamento_envio" => "Cundinamarca",
            "telefono_envio" => "3001234567",
            "productos" => [["producto_id" => $product->id, "cantidad" => 1]],
        ])->assertServiceUnavailable();

        config([
            "services.mercadopago.access_token" => "TEST-token",
            "services.mercadopago.sandbox" => false,
        ]);
        $this->postJson("/api/ventas", [
            "direccion_envio" => "Calle 10 # 20-30",
            "ciudad_envio" => "Bogota",
            "departamento_envio" => "Cundinamarca",
            "telefono_envio" => "3001234567",
            "productos" => [["producto_id" => $product->id, "cantidad" => 1]],
        ])->assertServiceUnavailable();

        $this->assertSame(2, $product->fresh()->stock);
        $this->assertDatabaseCount("ventas", 0);
    }

    public function test_administrator_can_only_advance_shipping_after_approved_payment(): void
    {
        $administrator = User::query()->create([
            "nombre" => "Admin",
            "correo" => "admin@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Administrador",
        ]);
        $client = User::query()->create([
            "nombre" => "Cliente",
            "correo" => "envio@example.test",
            "password" => Hash::make("correct-horse"),
            "rol" => "Cliente",
        ]);
        $sale = Sale::query()->create([
            "usuario_id" => $client->id,
            "total" => 120000,
            "estado_pago" => "aprobado",
            "direccion_envio" => "Calle 10 # 20-30",
            "ciudad_envio" => "Bogota",
            "departamento_envio" => "Cundinamarca",
            "telefono_envio" => "3001234567",
        ]);

        $this->actingAs($administrator, "sanctum")
            ->putJson("/api/ventas/{$sale->id}/envio", ["estado_envio" => "preparando"])
            ->assertOk()
            ->assertJsonPath("venta.estado_envio", "preparando");

        $this->putJson("/api/ventas/{$sale->id}/envio", ["estado_envio" => "enviado"])
            ->assertOk()
            ->assertJsonPath("venta.estado_envio", "enviado");

        $this->putJson("/api/ventas/{$sale->id}/envio", ["estado_envio" => "entregado"])
            ->assertOk()
            ->assertJsonPath("venta.estado_envio", "entregado");

        $this->putJson("/api/ventas/{$sale->id}/envio", ["estado_envio" => "preparando"])
            ->assertUnprocessable()
            ->assertJsonValidationErrors("estado_envio");
    }
}
