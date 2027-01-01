import { motion, useReducedMotion } from 'framer-motion';
import { useState } from 'react';

// Aparece suavemente (sube y se aclara) la primera vez que entra en pantalla. Al entrar le pone la clase `ab-visto`:
// lo que esté dentro de un `.ab-escalona` (una grilla de tarjetas) entra uno tras otro (movimiento.css).
// Respeta "reducir movimiento" del sistema: en ese caso se muestra sin animar.
export default function Reveal({ children, delay = 0, y = 32, className, as = 'div' }) {
    const reduce = useReducedMotion();
    const [visto, setVisto] = useState(false);
    const Tag = motion[as] ?? motion.div;
    const clases = ['ab-revelar', (visto || reduce) && 'ab-visto', className].filter(Boolean).join(' ');

    if (reduce) return <Tag className={clases}>{children}</Tag>;

    return (
        <Tag
            className={clases}
            initial={{ opacity: 0, y }}
            whileInView={{ opacity: 1, y: 0 }}
            onViewportEnter={() => setVisto(true)}
            viewport={{ once: true, margin: '-80px' }}
            transition={{ duration: 0.9, delay, ease: [0.22, 1, 0.36, 1] }}
        >
            {children}
        </Tag>
    );
}
