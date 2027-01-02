import { Link } from '@inertiajs/react';
import { TapaDeRegalo } from '@/Components/Temporada';
import { Plus, GitCompare } from '@/Components/Store/Icons';
import ProductVisual from './ProductVisual';
import { useCompare } from './CompareContext';
import { RotuloDeAniversario } from '@/Components/Aniversario';
import { useUsdt } from '@/Layouts/StoreLayout';
import { PrecioConVale } from './ValeBienvenida';

const money = (value) =>
    new Intl.NumberFormat('es-BO', {
        style: 'currency',
        currency: 'BOB',
        maximumFractionDigits: 0,
    }).format(value);

// Etiqueta de oferta (tag «oferta» de la ficha): sin precio tachado, el precio ya es el rebajado
const OFERTA_ESTILO = { background: '#C6CB36', color: '#1F2200' };

// Color del texto de la condición: se lee como dato, no como etiqueta
const CONDICION_COLOR = {
    Seminuevo: '#3F4585',
    'Open Box': '#5C6200',
    Reacondicionado: '#0B5E43',
};

const contiene = (nombre, texto) => nombre.toLowerCase().includes(String(texto).toLowerCase());

export default function ProductCard({ product, onAdd, priority = false }) {
    const enUsdt = useUsdt();
    const isMyskin = product.is_myskin ?? false;
    const { inCompare, toggle, items, max } = useCompare();
    const compared = inCompare(product.slug);
    const full = items.length >= max && !compared;

    const nombre = product.name ?? '';
    const precio = product.promo_price ?? product.price;
    const usdt = enUsdt(precio);
    // Un solo renglón de datos, sin repetir lo que ya dice el título (marca, capacidad, batería)
    const marca = product.marca ?? product.category_label;
    const condicion = product.condition && product.condition !== 'Nuevo' ? product.condition : null;
    // La batería va en el renglón de datos y sale del título: así no se pierde cuando el título se corta en 2 líneas
    const BATERIA_EN_NOMBRE = /\s*·?\s*bater[ií]a(?:\s+al)?\s+(\d+)\s*%/i;
    const pct = product.battery ?? nombre.match(BATERIA_EN_NOMBRE)?.[1];
    const bateria = pct && product.condition === 'Seminuevo' ? `Batería ${pct}%` : null;
    const titulo = bateria ? nombre.replace(BATERIA_EN_NOMBRE, '') : nombre;
    const datos = [
        marca && !contiene(nombre, marca) ? marca : null,
        bateria,
        // Sin «12 GB» sueltos: en la tarjeta la RAM se confunde con la capacidad
        ...(product.specs ?? []).filter((x) => x && !contiene(nombre, x) && !/^\d+\s*(GB|TB)$/i.test(x)).slice(0, 1),
    ].filter(Boolean);

    return (
        <article className="group min-w-0">
            <div className="relative">
                {/* Imagen — tile blanco con borde sutil, igual para todas las cards (foto o placeholder) */}
                <Link
                    href={product.url}
                    aria-label={nombre}
                    className="block overflow-hidden rounded-2xl border transition-shadow duration-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 group-hover:shadow-[0_8px_24px_-12px_rgba(1,20,70,0.18)]"
                    style={{ borderColor: 'rgba(1,20,70,0.07)', '--tw-ring-color': 'var(--ab-periwinkle)' }}
                >
                    <ProductVisual
                        product={product}
                        style={{ aspectRatio: '1 / 1' }}
                        className="transition-transform duration-500 ease-out group-hover:scale-[1.03]"
                        priority={priority}
                    />
                </Link>
                {/* Navidad: la tapa de regalo cubre la foto hasta el primer clic (Components/Temporada) */}
                <TapaDeRegalo id={product.slug ?? product.url} nombre={nombre} />

                {/* Comparar: en la esquina de la foto. Con mouse aparece al pasar; en el celular queda siempre a mano */}
                <button
                    type="button"
                    onClick={() => toggle(product)}
                    disabled={full}
                    className={`absolute right-2.5 top-2.5 z-[5] grid h-8 w-8 place-items-center rounded-full transition-[opacity,transform] duration-200 ease-out active:scale-95 focus:outline-none focus-visible:opacity-100 focus-visible:ring-2 disabled:opacity-30 ${compared ? '' : '[@media(hover:hover)]:opacity-0 [@media(hover:hover)]:group-hover:opacity-100'}`}
                    style={{
                        background: compared ? 'var(--ab-periwinkle)' : 'rgba(255,255,255,0.94)',
                        color: compared ? '#FFFFFF' : 'var(--text-secondary)',
                        boxShadow: '0 1px 3px rgba(1,20,70,0.14)',
                        '--tw-ring-color': 'var(--ab-periwinkle)',
                    }}
                    title={compared ? 'Quitar de comparación' : full ? 'Máximo 3 productos' : 'Comparar'}
                    aria-label={compared ? `Quitar ${nombre} de comparación` : `Comparar ${nombre}`}
                    aria-pressed={compared}
                >
                    <GitCompare className="h-3.5 w-3.5" />
                </button>
            </div>

            {/* Info — slots de alto fijo (datos 1 línea, título 2 líneas) para que los precios queden a la misma altura */}
            <div className="pt-3">
                <p className="flex h-4 min-w-0 items-center gap-1.5 text-[11px] font-medium" style={{ color: 'var(--text-muted)' }}>
                    {isMyskin && (
                        <span className="shrink-0 rounded-full px-1.5 py-px text-[10px] font-bold tracking-wide" style={{ background: '#A3BD31', color: '#0C1B47' }}>
                            MYSKIN
                        </span>
                    )}
                    {product.oferta && (
                        <span className="shrink-0 rounded-full px-1.5 py-px text-[10px] font-bold" style={OFERTA_ESTILO}>
                            Oferta
                        </span>
                    )}
                    <span className="truncate">
                        {condicion && <span className="font-semibold" style={{ color: CONDICION_COLOR[condicion] ?? 'var(--text-secondary)' }}>{condicion}</span>}
                        {condicion && datos.length > 0 && ' · '}
                        {datos.join(' · ')}
                    </span>
                </p>

                <Link
                    href={product.url}
                    className="mt-1 block text-[14.5px] font-semibold leading-[1.3] tracking-[-0.01em] transition-opacity hover:opacity-70 focus:outline-none focus-visible:underline"
                    style={{ color: 'var(--text-primary)' }}
                >
                    {/* Sin «block»: anulaba el corte en 2 líneas y los títulos largos empujaban el precio */}
                    <span className="line-clamp-2 min-h-[2.6em]">{titulo}</span>
                </Link>

                {/* El precio de contado es lo único fuerte; el + va a su lado */}
                <div className="mt-2.5 flex items-start justify-between gap-3">
                    <div className="min-w-0">
                        <RotuloDeAniversario product={product} className="mb-1" />
                        <p className="flex flex-wrap items-baseline gap-x-1.5">
                            <span className="text-[17px] font-bold leading-6 tracking-[-0.01em] tabular-nums" style={{ color: 'var(--ab-navy)' }}>
                                {money(precio)}
                            </span>
                            {product.promo_price && (
                                <span className="text-[11px] font-medium tabular-nums line-through" style={{ color: 'var(--text-muted)' }}>
                                    {money(product.price)}
                                </span>
                            )}
                        </p>
                        {usdt && (
                            <p className="text-[11px] tabular-nums" style={{ color: 'var(--text-muted)' }}>≈ {usdt}</p>
                        )}
                    </div>
                    <button
                        type="button"
                        onClick={() => onAdd(product)}
                        className="grid h-9 w-9 shrink-0 place-items-center rounded-full transition-transform duration-150 ease-out active:scale-95 focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2"
                        style={{ background: 'var(--ab-lime)', color: 'var(--text-on-lime)', '--tw-ring-color': 'var(--ab-periwinkle)' }}
                        aria-label={`Agregar ${nombre} al carrito`}
                    >
                        <Plus className="h-4 w-4" />
                    </button>
                </div>

                {/* Vale (solo celulares, iPad y MacBook; el servidor dice si le toca) y crédito (solo equipos de la tienda): letra chica */}
                <div className="mt-1.5 space-y-0.5">
                    <PrecioConVale product={product} />
                    {product.credito && (
                        <p className="text-[11px] tabular-nums leading-snug" style={{ color: 'var(--text-muted)' }}>
                            A crédito {money(product.credito.total)} <span className="whitespace-nowrap">(mitad + {product.credito.meses} cuotas)</span>
                        </p>
                    )}
                </div>
            </div>
        </article>
    );
}
