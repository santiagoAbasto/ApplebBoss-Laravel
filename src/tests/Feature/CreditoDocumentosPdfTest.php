<?php

namespace Tests\Feature;

use App\Models\Celular;
use App\Models\Credito;
use App\Models\User;
use App\Support\Creditos\Cartera;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * El contrato, los pagarés y el juego para firmar en papel se generan con y sin garante, con y sin permuta y con y sin
 * MDM, firmados y sin firmar: así ninguna variable de las plantillas falta. El contrato nunca muestra el precio al
 * contado ni el semáforo interno.
 */
class CreditoDocumentosPdfTest extends TestCase
{
    use RefreshDatabase;

    public static function combinaciones(): array
    {
        $casos = [];
        foreach ([false, true] as $garante) {
            foreach ([false, true] as $permuta) {
                foreach ([false, true] as $mdm) {
                    $casos[sprintf('garante %s, permuta %s, mdm %s', $garante ? 'sí' : 'no', $permuta ? 'sí' : 'no', $mdm ? 'sí' : 'no')] = [$garante, $permuta, $mdm];
                }
            }
        }

        return $casos;
    }

    #[DataProvider('combinaciones')]
    public function test_los_pdf_se_generan_sin_variables_faltantes(bool $garante, bool $permuta, bool $mdm): void
    {
        Carbon::setTestNow('2026-12-29 10:00:00');
        config(['creditos.recargo_mensual' => 8, 'creditos.inicial_minima' => 0, 'creditos.plazo_maximo_meses' => 24]);
        Storage::fake('local');
        Mail::fake();
        $admin = User::factory()->create(['rol' => 'admin']);
        $equipo = CreditosTest::celular(15000);

        $this->actingAs($admin)->post(route('admin.creditos.store'), CreditosTest::datos($equipo, [
            'modo' => 'precio', 'precio_credito' => 15500, 'mdm' => $mdm, 'envio_sin_costo' => true, 'ciudad_entrega' => 'Santa Cruz',
            'garante' => $garante ? ['nombre' => 'Garante De Prueba', 'ci' => '7654321', 'telefono' => '70000004', 'domicilio' => 'Calle Ficticia 9'] : [],
            'permutas' => $permuta ? [['tipo' => 'celular', 'datos' => [
                'modelo' => 'iPhone 12', 'marca' => 'iphone', 'condicion' => 'Seminuevo', 'capacidad' => '128 GB', 'color' => 'Negro',
                'sim' => 'esim', 'bateria' => '85', 'numero_serie' => 'SNPDF029', 'imei_1' => '356000000000029', 'estado_imei' => 'libre', 'procedencia' => 'Cliente',
                'precio_costo' => 3000, 'precio_venta' => 3800, 'estado' => 'permuta',
            ]]] : [],
        ]))->assertSessionHasNoErrors();
        $c = Credito::latest('id')->firstOrFail();
        $this->assertSame($permuta ? 12500.0 : 15500.0, $c->monto_financiado);

        foreach (['contratoPdf', 'pagarePdf', 'papelPdf'] as $pdf) {
            $this->assertStringStartsWith('%PDF', Cartera::$pdf($c)->output(), $pdf);
        }

        $html = view('pdf.credito.papel', Cartera::datos($c))->render();
        $this->assertStringContainsString('Precio de venta a plazos (lista)', $html);
        $this->assertStringNotContainsString('interés compensatorio', $html);
        $this->assertStringNotContainsString('contado', mb_strtolower(strip_tags(view('pdf.credito._cuerpo', Cartera::datos($c))->render())));
        $this->assertStringNotContainsString('15.000,00', $html); // el precio al contado no sale en el contrato
        $this->assertSame($garante, str_contains($html, 'Garante De Prueba'));
        $this->assertSame($permuta, str_contains($html, 'iPhone 12'));
        $this->assertSame(3, substr_count($html, 'class="pg-hoja"'), 'un pagaré por cada cuota después de la que se paga al firmar');

        // Firmado: el contrato lleva las firmas y los consentimientos
        foreach (Credito::REQUISITOS[$c->tipo_cliente] as $tipo) {
            $c->documentos()->create(['tipo' => $tipo, 'ruta' => "x/{$tipo}.jpg", 'nombre_original' => "{$tipo}.jpg", 'mime' => 'image/jpeg', 'tamano' => 1, 'subido_desde' => 'panel']);
        }
        $png = fn () => base64_decode(substr(CreditosTest::png(), strlen('data:image/png;base64,')));
        Cartera::enlaceDeFirma($c, 'Persona de Prueba', false, null, true);
        Cartera::firmar($c->fresh(), ['cliente' => $png(), 'garante' => $garante ? $png() : null, 'tienda' => $png()], 'Persona de Prueba', true, $mdm, '127.0.0.1', 'Prueba');

        $c->refresh();
        $firmado = view('pdf.credito.contrato', Cartera::datos($c))->render();
        $this->assertStringContainsString('data:image/png;base64,', $firmado);
        $this->assertStringContainsString('Huella SHA-256', $firmado);
        $this->assertStringNotContainsString('riesgo legal', mb_strtolower($firmado));
        $this->assertStringNotContainsString('equivalente', mb_strtolower($firmado));
        foreach (['pagarePdf', 'papelPdf'] as $pdf) {
            $this->assertStringStartsWith('%PDF', Cartera::$pdf($c)->output(), $pdf);
        }
        Carbon::setTestNow();
    }
}
