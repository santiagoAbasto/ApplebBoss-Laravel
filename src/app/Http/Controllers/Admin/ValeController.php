<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pedido;
use App\Models\Vale;
use App\Models\Venta;
use App\Support\Busqueda;
use App\Support\ValeBienvenida;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Vales de bienvenida entregados: de quién es cada código, si sigue libre y en qué venta o pedido se usó.
 * Solo lectura: el vale se canjea al registrar la venta (ValeBienvenida::paraVenta) o en el checkout.
 */
class ValeController extends Controller
{
    public function index(Request $request): Response
    {
        $busca = trim($request->string('q')->toString());
        // El número como llega por WhatsApp («+591 7123 0045») se busca por sus últimos 8 dígitos
        $digitos = substr(preg_replace('/\D+/', '', $busca), -8);

        $vales = Vale::with('usuario:id,name,email,telefono')
            ->when($busca !== '', fn (Builder $q) => $q->where(fn (Builder $s) => $s
                ->whereRaw('LOWER(codigo) LIKE ?', [Busqueda::contiene($busca)])
                ->orWhereHas('usuario', fn (Builder $u) => $u
                    ->whereRaw('LOWER(name) LIKE ?', [Busqueda::contiene($busca)])
                    ->orWhereRaw('LOWER(email) LIKE ?', [Busqueda::contiene($busca)])
                    ->when(strlen($digitos) >= 7, fn (Builder $t) => $t->orWhere('telefono', 'like', "%{$digitos}%")))
                ->when(strlen($digitos) >= 7, fn (Builder $t) => $t->orWhere('telefono_canje', 'like', "%{$digitos}%"))))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        // Dónde se usó cada uno, en dos consultas para toda la página
        $canjeados = $vales->getCollection()->whereNotNull('canjeado_en');
        $ventas = Venta::whereIn('id', $canjeados->where('canje_tipo', 'venta')->pluck('canje_id'))->pluck('codigo_nota', 'id');
        $pedidos = Pedido::whereIn('id', $canjeados->where('canje_tipo', 'pedido')->pluck('canje_id'))->pluck('codigo', 'id');

        $vales->through(function (Vale $v) use ($ventas, $pedidos) {
            $cuenta = $v->usuario;
            $libre = ValeBienvenida::libre($v);
            // Libre pero sin teléfono en la cuenta: en la web no se aplica hasta que lo agregue (se le pide al entrar)
            $estado = match (true) {
                ! $libre => 'usado',
                $cuenta && ! ValeBienvenida::telefono($cuenta->telefono) => 'sin_telefono',
                // Igual que «Mi cuenta»: con un correo o teléfono que ya usó otro vale no se puede canjear
                $cuenta && ValeBienvenida::yaUsado([$cuenta->email], [$cuenta->telefono], $v->id) => 'bloqueado',
                default => 'disponible',
            };

            return [
                'id'         => $v->id,
                'codigo'     => $v->codigo,
                'monto'      => (float) $v->monto,
                'cliente'    => $cuenta?->name,
                'cuenta_id'  => $cuenta?->id,
                'email'      => $cuenta?->email,
                'telefono'   => $cuenta?->telefono,
                'creado_en'  => $v->created_at?->toIso8601String(),
                'estado'     => $estado,
                'usado_en'   => $libre ? null : $v->canjeado_en?->toIso8601String(),
                'canje'      => $libre ? null : match ($v->canje_tipo) {
                    'venta'  => ['tipo' => 'venta', 'id' => $v->canje_id, 'codigo' => $ventas[$v->canje_id] ?? "Venta #{$v->canje_id}"],
                    'pedido' => ['tipo' => 'pedido', 'id' => $v->canje_id, 'codigo' => $pedidos[$v->canje_id] ?? "Pedido #{$v->canje_id}"],
                    default  => null,
                },
            ];
        });

        // Usados de verdad: un pedido cancelado sin pago devuelve el vale
        $usados = Vale::whereNotNull('canjeado_en')->get()->reject(fn (Vale $v) => ValeBienvenida::libre($v));

        return Inertia::render('Admin/Vales/Index', [
            'vales'   => $vales,
            'filtros' => ['q' => $busca],
            'resumen' => [
                'entregados' => Vale::count(),
                'usados'     => $usados->count(),
                'descontado' => (float) $usados->sum('monto'),
                'activo'     => ValeBienvenida::activo(),
            ],
        ]);
    }
}
