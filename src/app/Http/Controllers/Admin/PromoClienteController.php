<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PromoCliente;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Marketing → Ofertas para clientes: lo que cada cliente con cuenta ve en «Mi cuenta».
 * Sirve para que compren por la web: ofertas solo para quien tiene cuenta, o solo para las cuentas nuevas.
 */
class PromoClienteController extends Controller
{
    public function index(): Response
    {
        $cuentas = User::where('rol', 'cliente');

        return Inertia::render('Admin/PromosClientes/Index', [
            'promos' => PromoCliente::latest('id')->get()->map(fn (PromoCliente $p) => [
                ...$p->only('id', 'titulo', 'descripcion', 'codigo', 'enlace', 'boton', 'solo_nuevos', 'activa'),
                'vence_en' => $p->vence_en?->toDateString(),
                'vigente'  => $p->vigente(),
            ]),
            // A cuántas cuentas les llega: todas, o solo las creadas en los últimos días
            'alcance' => [
                'todas'  => (clone $cuentas)->count(),
                'nuevas' => (clone $cuentas)->where('created_at', '>=', now()->subDays(PromoCliente::DIAS_NUEVA))->count(),
                'dias'   => PromoCliente::DIAS_NUEVA,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        PromoCliente::create($this->validar($request));

        return back()->with('success', 'Oferta publicada: ya la ven en «Mi cuenta».');
    }

    public function update(Request $request, PromoCliente $promo): RedirectResponse
    {
        // El interruptor manda solo «activa»; el formulario manda todo
        if ($request->keys() === ['activa']) {
            $promo->update($request->validate(['activa' => 'required|boolean']));

            return back()->with('success', $promo->activa ? 'Oferta encendida.' : 'Oferta apagada: ya no se ve en «Mi cuenta».');
        }

        $promo->update($this->validar($request));

        return back()->with('success', 'Oferta guardada.');
    }

    public function destroy(PromoCliente $promo): RedirectResponse
    {
        $promo->delete();

        return back()->with('success', 'Se borró la oferta.');
    }

    private function validar(Request $request): array
    {
        $datos = $request->validate([
            'titulo'      => 'required|string|max:120',
            'descripcion' => 'nullable|string|max:500',
            'codigo'      => 'nullable|string|max:40',
            // Solo una dirección de la tienda («/catalogo») o una web segura: nunca javascript: ni otro esquema
            'enlace'      => ['nullable', 'string', 'max:500', 'regex:#^(/(?!/)|https://)#'],
            'boton'       => 'nullable|string|max:40',
            'solo_nuevos' => 'boolean',
            'activa'      => 'boolean',
            'vence_en'    => 'nullable|date|after_or_equal:today',
        ], [
            'titulo.required'         => 'Ponle un título a la oferta.',
            'enlace.regex'            => 'El enlace tiene que ser de la tienda (empieza con /) o una web segura (https://).',
            'vence_en.after_or_equal' => 'La fecha de cierre no puede ser de un día que ya pasó.',
        ]);

        // Sin etiquetas HTML: esto lo lee el cliente en su cuenta
        foreach (['titulo', 'descripcion', 'codigo', 'boton'] as $campo) {
            if (isset($datos[$campo])) {
                $datos[$campo] = trim(strip_tags($datos[$campo])) ?: null;
            }
        }

        return $datos;
    }
}
