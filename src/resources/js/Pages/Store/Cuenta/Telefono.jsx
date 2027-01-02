import { Head, useForm } from '@inertiajs/react';
import { motion } from 'framer-motion';
import { Lock, Phone } from 'lucide-react';
import { route } from 'ziggy-js';
import StoreLayout from '@/Layouts/StoreLayout';
import { BotonPrincipal, Campo, PaginaCuenta, TarjetaCuenta, TituloCuenta, campoCls, pieza, useSacudida } from '@/Components/Store/CuentaUI';

// /mi-cuenta/telefono: las cuentas creadas con Google no traen teléfono, y la tienda lo necesita para el pedido y el vale
function AgregarTelefono({ nombre, vale = null }) {
    const [sacudida, sacudir] = useSacudida();
    const { data, setData, post, processing, errors } = useForm({ telefono: '' });
    const enviar = (e) => { e.preventDefault(); post(route('cuenta.telefono.guardar'), { preserveScroll: true, onError: sacudir }); };

    return (
        <>
            <Head title="Tu teléfono" />
            <PaginaCuenta>
                <TarjetaCuenta titulo={<TituloCuenta as="h1">{nombre ? `${nombre.split(' ')[0]}, te falta tu teléfono` : 'Te falta tu teléfono'}</TituloCuenta>}
                    subtitulo={vale
                        ? `Con tu teléfono te avisamos de tu pedido por WhatsApp y activamos tu vale de bienvenida de Bs ${vale}.`
                        : 'Con tu teléfono te avisamos de cada paso de tu pedido por WhatsApp.'}>
                    <motion.div variants={pieza}>
                        <motion.form onSubmit={enviar} noValidate animate={sacudida} className="flex flex-col gap-3.5">
                            <Campo icono={Phone} error={errors.telefono}>
                                <input type="tel" inputMode="tel" className={campoCls} placeholder="Teléfono / WhatsApp" aria-label="Teléfono o WhatsApp" autoComplete="tel"
                                    value={data.telefono} onChange={(e) => setData('telefono', e.target.value)} required autoFocus />
                            </Campo>
                            <BotonPrincipal cargando={processing} textoCargando="Guardando…">Guardar y seguir</BotonPrincipal>
                        </motion.form>
                    </motion.div>
                    <motion.div variants={pieza}>
                        <p className="mt-6 flex items-start gap-2 border-t border-slate-100 pt-5 text-xs text-slate-500">
                            <Lock className="mt-0.5 h-4 w-4 shrink-0" />Usamos tu teléfono solo para tus pedidos. No lo vendemos ni lo compartimos.
                        </p>
                    </motion.div>
                </TarjetaCuenta>
            </PaginaCuenta>
        </>
    );
}

export default function Telefono(props) {
    return <StoreLayout><AgregarTelefono {...props} /></StoreLayout>;
}
