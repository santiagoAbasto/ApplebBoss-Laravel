import { Link } from '@inertiajs/react';
import StoreLayout, { useStoreCart } from '@/Layouts/StoreLayout';
import ProductCard from '@/Components/Store/ProductCard';
import FichasDeModelos from '@/Components/Store/FichasDeModelos';
import { useNombreTienda } from '@/Components/Store/tienda';

// La página de iPad, la de Apple Watch y la de AirPods son esta misma: el servidor manda cuál es (hub), lo disponible y los modelos.
// El carrito vive dentro de StoreLayout: el contenido que usa useStoreCart va en un componente hijo.
export default function AppleHub(props) {
    return (
        <StoreLayout>
            <AppleHubContent {...props} />
        </StoreLayout>
    );
}

function AppleHubContent({ hub, products = [], fichas = [] }) {
    const { add } = useStoreCart();
    const nombre = useNombreTienda();

    return (
        <>
            <section className="bg-[#011446] px-4 py-16 text-white">
                <div className="mx-auto max-w-4xl text-center">
                    <p className="mb-2 text-xs font-semibold uppercase tracking-widest text-blue-300">{nombre}</p>
                    <h1 className="text-4xl font-black tracking-tight sm:text-5xl">{hub.nombre}</h1>
                    <p className="mx-auto mt-4 max-w-xl text-base text-blue-100">
                        Lo que hay hoy en la tienda, con su precio, y la ficha técnica de cada modelo.
                    </p>
                    <div className="mt-6 flex flex-wrap justify-center gap-3">
                        <Link
                            href="/comparar/apple"
                            className="rounded-full bg-white px-6 py-2.5 text-sm font-semibold text-[#011446] transition-colors hover:bg-blue-50"
                        >
                            Comparar modelos
                        </Link>
                        <Link
                            href="/catalogo?categoria=productos-apple"
                            className="rounded-full border border-white/40 px-6 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-white/10"
                        >
                            Ver todo Apple
                        </Link>
                    </div>
                </div>
            </section>

            <div className="mx-auto max-w-6xl space-y-14 px-4 py-12">
                {products.length > 0 ? (
                    <section>
                        <h2 className="mb-4 text-xl font-bold text-gray-900">Disponibles hoy</h2>
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                            {products.map((p) => (
                                <ProductCard key={p.key} product={p} onAdd={add} />
                            ))}
                        </div>
                    </section>
                ) : (
                    <div className="py-20 text-center text-gray-400">
                        <p className="text-lg font-semibold">No hay {hub.nombre} disponibles en este momento.</p>
                    </div>
                )}

                <FichasDeModelos titulo={`Todos los modelos de ${hub.nombre}`} fichas={fichas} />
            </div>
        </>
    );
}
