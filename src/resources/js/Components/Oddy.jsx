// Oddy, la mascota de Apple Boss, con el mismo dibujo de los videos (videos-tiktok/oddy/_comun/oddy.py): collar lima,
// argolla de acero y medalla azul con el logo. Se mueve solo con CSS (ano-nuevo.css, clases .oddy-*): respira, parpadea,
// mueve la cola y las orejas y, con `saluda`, levanta la pata. Con «reducir movimiento» queda quieto.
import { useId } from 'react';

const LOGO = [
    'M315.6042 658.6135 m -48.4297 0 a 48.4297 48.4297 0 1 0 96.8594 0 a 48.4297 48.4297 0 1 0 -96.8594 0',
    'M341.7532,511.6514c1.1669,20.4965,15.1522,36.9813,34.0417,43.0261,1.684.5389,3.0933,1.6025,3.389,2.8654.4543,1.9408-.165,3.5682-1.689,4.8247-28.179,23.2331-70.3643,21.2347-95.491-5.501-10.3379-10.9999-22.0372-29.399-37.7623-16.9867-6.3755,5.0324-11.0792,11.6249-16.7183,17.4616-26.3661,27.2901-70.0523,28.1051-97.7688,2.6569-24.1516-22.175-29.0421-58.2969-11.0653-85.8909,12.786-19.6262,34.583-31.3276,57.6604-31.6511,23.8199-.3339,45.4583,11.0897,59.3084,30.6511,4.2189,5.9586,8.6029,11.4655,13.8553,16.354,2.8916,2.6913,6.9145,3.0388,9.9516.6906,1.9371-1.4977,4.042-3.2126,5.5418-5.1386l10.3406-13.2787c23.1041-31.9768,67.8899-38.8943,99.4887-15.1797.9786.7345,1.9592,2.6721,1.826,3.7335-.1492,1.1882-1.3867,3.0383-2.6575,3.498-19.9433,7.2146-33.4978,25.965-32.251,47.8647Z',
    'M310.3279,372.9568c7.5391,39.0212-19.9621,73.554-59.1045,77.0097-7.6712-38.83,20.0499-73.6192,59.1045-77.0097Z',
    'M370.5601 602.2384 m -28.5472 0 a 28.5472 28.5472 0 1 0 57.0944 0 a 28.5472 28.5472 0 1 0 -57.0944 0',
];

export default function Oddy({ className = '', gorro = false, saluda = false, habla = null }) {
    const id = `od${useId().replace(/[^a-zA-Z0-9]/g, '')}`;
    const u = (n) => `url(#${id}-${n})`;
    return (
        <svg viewBox="-24 -14 168 160" className={`oddy ${saluda ? 'oddy-saluda' : ''} ${className}`} aria-hidden="true" focusable="false">
            <defs>
                <linearGradient id={`${id}-fur`} x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stopColor="#FADDA0" /><stop offset="55%" stopColor="#F0BE62" /><stop offset="100%" stopColor="#E0A043" /></linearGradient>
                <linearGradient id={`${id}-ear`} x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stopColor="#DDA24B" /><stop offset="100%" stopColor="#B57627" /></linearGradient>
                <linearGradient id={`${id}-lim`} x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stopColor="#D4F56E" /><stop offset="100%" stopColor="#A8D82A" /></linearGradient>
                <linearGradient id={`${id}-col`} x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stopColor="#D0F264" /><stop offset="100%" stopColor="#86B21E" /></linearGradient>
                <linearGradient id={`${id}-steel`} x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stopColor="#F4F6FA" /><stop offset="100%" stopColor="#9AA3B2" /></linearGradient>
                <radialGradient id={`${id}-med`} cx="42%" cy="34%" r="72%"><stop offset="0%" stopColor="#22397A" /><stop offset="100%" stopColor="#0E1A3C" /></radialGradient>
                <radialGradient id={`${id}-shine`} cx="38%" cy="30%" r="60%"><stop offset="0%" stopColor="#fff" stopOpacity=".55" /><stop offset="100%" stopColor="#fff" stopOpacity="0" /></radialGradient>
                <linearGradient id={`${id}-mouth`} x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stopColor="#2A0E1A" /><stop offset="100%" stopColor="#5A1A2C" /></linearGradient>
                <linearGradient id={`${id}-gorro`} x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stopColor="#FBE08A" /><stop offset="100%" stopColor="#D9A21F" /></linearGradient>
                {/* borde blanco de calcomanía y sombra suave, como en los videos */}
                <filter id={`${id}-stk`} x="-25%" y="-25%" width="150%" height="150%">
                    <feMorphology in="SourceAlpha" operator="dilate" radius="2.3" result="d" />
                    <feFlood floodColor="#ffffff" /><feComposite in2="d" operator="in" result="w" />
                    <feGaussianBlur in="d" stdDeviation="3.2" result="b" /><feOffset in="b" dy="3.5" result="bo" />
                    <feFlood floodColor="#060B1F" floodOpacity=".55" /><feComposite in2="bo" operator="in" result="sh" />
                    <feMerge><feMergeNode in="sh" /><feMergeNode in="w" /><feMergeNode in="SourceGraphic" /></feMerge>
                </filter>
            </defs>
            <ellipse cx="60" cy="121" rx="34" ry="5" fill="#000" opacity=".22" className="oddy-sombra" />
            <g className="oddy-cuerpo">
                <g filter={u('stk')}>
                    <g className="oddy-cola">
                        <path d="M84 106 C99 103 108 91 104 75 C103 70 96 70 97.5 76 C100 89 94 97 82 100 Z" fill={u('fur')} />
                        <path d="M100 78 C102 88 97 96 88 100" fill="none" stroke="#D59A44" strokeWidth="1.4" opacity=".55" strokeLinecap="round" />
                    </g>
                    <path d="M36 90 C30 98 30 110 34 116 L86 116 C90 110 90 98 84 90 Z" fill={u('fur')} />
                    <path d="M42 88 Q50 101 60 101 Q70 101 78 88 Q75 106 60 107 Q45 106 42 88 Z" fill="#FBE6BA" />
                    <ellipse cx="71" cy="111" rx="9.5" ry="6.8" fill={u('fur')} />
                    <path d="M67.5 112 v3 M71 112.6 v3.3 M74.5 112 v3" stroke="#C99A55" strokeWidth="1.1" strokeLinecap="round" />
                    {/* el collar con su argolla y la medalla con el logo */}
                    <path d="M38 84 Q60 95 82 84 Q82 88 81 89 Q60 99 39 89 Q38 88 38 84 Z" fill={u('col')} />
                    <path d="M40.5 85 Q60 94.3 79.5 85" fill="none" stroke="#fff" strokeWidth=".9" opacity=".5" strokeLinecap="round" />
                    <rect x="58.9" y="92.5" width="2.2" height="5.2" rx="1.1" fill={u('steel')} />
                    <circle cx="60" cy="95.6" r="2.5" fill="none" stroke={u('steel')} strokeWidth="1.6" />
                    <g className="oddy-medalla">
                        <circle cx="60" cy="103.5" r="7.6" fill={u('med')} />
                        <circle cx="60" cy="103.5" r="7.6" fill="none" stroke={u('lim')} strokeWidth="1.4" />
                        <g fill="#fff" transform="translate(60,103.9) scale(0.028) translate(-253.5,-540)">{LOGO.map((d) => <path key={d.slice(0, 12)} d={d} />)}</g>
                        <circle cx="57.6" cy="100.8" r="3.2" fill={u('shine')} />
                    </g>
                    <g className="oddy-oreja oddy-oreja-i">
                        <path d="M40 40 C21 41 15 64 20 86 C21 94 29 97 35 92 C34 96 39 98 42 94 C47 82 48 54 45 43 Z" fill={u('ear')} />
                        <path d="M39 46 C29 50 26 66 30 82" fill="none" stroke="#C98C3A" strokeWidth="2" opacity=".5" strokeLinecap="round" />
                    </g>
                    <g className="oddy-oreja oddy-oreja-d">
                        <path d="M80 40 C99 41 105 64 100 86 C99 94 91 97 85 92 C86 96 81 98 78 94 C73 82 72 54 75 43 Z" fill={u('ear')} />
                        <path d="M81 46 C91 50 94 66 90 82" fill="none" stroke="#C98C3A" strokeWidth="2" opacity=".5" strokeLinecap="round" />
                    </g>
                    <g className="oddy-cabeza">
                        <ellipse cx="60" cy="58" rx="34" ry="30" fill={u('fur')} />
                        <path d="M53 30 Q57 20 61 29 Q65 21 68 31 Q60 34 53 30 Z" fill="#FADDA0" />
                        <ellipse cx="60" cy="52" rx="6.5" ry="17" fill="#FCEBC4" opacity=".65" />
                        <ellipse cx="48" cy="40" rx="12" ry="6" fill="#fff" opacity=".16" transform="rotate(-18 48 40)" />
                        <ellipse cx="60" cy="80" rx="12" ry="5.5" fill="#F6DDA9" />
                        <ellipse cx="60" cy="70" rx="19" ry="14" fill="#FDF1D4" />
                        <g className="oddy-ojos">
                            <circle cx="49" cy="55" r="6.8" fill="#16223D" /><circle cx="71" cy="55" r="6.8" fill="#16223D" />
                            <circle cx="51.4" cy="52.5" r="2.3" fill="#fff" /><circle cx="73.4" cy="52.5" r="2.3" fill="#fff" />
                            <circle cx="47.4" cy="57.6" r="1.1" fill="#fff" opacity=".75" /><circle cx="69.4" cy="57.6" r="1.1" fill="#fff" opacity=".75" />
                        </g>
                        <rect className="oddy-parpado" x="42" y="47.8" width="14" height="15" rx="7" fill="#F2C470" />
                        <rect className="oddy-parpado" x="64" y="47.8" width="14" height="15" rx="7" fill="#F2C470" />
                        <g fill="none" stroke="#C98838" strokeWidth="1.9" strokeLinecap="round" opacity=".75">
                            <path d="M43.5 45.5 q5.5 -3 11 0" /><path d="M65.5 45.5 q5.5 -3 11 0" />
                        </g>
                        <g key={habla ?? 'quieto'} className={habla != null ? 'oddy-boca oddy-boca-habla' : 'oddy-boca'}>
                            <path d="M50.5 71 Q60 74.5 69.5 71 Q68.5 85 60 86.5 Q51.5 85 50.5 71 Z" fill={u('mouth')} />
                            <path d="M54 80.5 Q60 76.5 66 80.5 Q65 86.4 60 86.4 Q55 86.4 54 80.5 Z" fill="#F2899A" />
                        </g>
                        <path d="M60 67.5 V71.5" stroke="#16223D" strokeWidth="2" strokeLinecap="round" />
                        <path d="M50.5 71.2 Q47.5 73.8 45.5 71.6 M69.5 71.2 Q72.5 73.8 74.5 71.6" fill="none" stroke="#16223D" strokeWidth="1.8" strokeLinecap="round" />
                        <ellipse cx="60" cy="64" rx="5.6" ry="4.4" fill="#16223D" /><ellipse cx="58.1" cy="62.6" rx="1.6" ry="1.1" fill="#fff" opacity=".55" />
                        <circle cx="40" cy="67" r="4.4" fill="#F6A98E" opacity=".5" /><circle cx="80" cy="67" r="4.4" fill="#F6A98E" opacity=".5" />
                        {gorro && (
                            // gorro de fiesta sentado sobre la cabeza, entre las orejas, un poco ladeado
                            <g transform="translate(62 -6) rotate(12)">
                                <path d="M0 0 L15 35 Q0 40 -15 35 Z" fill={u('gorro')} />
                                <path d="M-4.7 11 L4.7 11 L6.4 15 L-6.4 15 Z M-9.9 23 L9.9 23 L11.6 27 L-11.6 27 Z" fill="#585E9F" />
                                <path d="M-15 35 Q0 40 15 35" fill="none" stroke="#FBE6BA" strokeWidth="2.4" strokeLinecap="round" />
                                <circle cx="0" cy="0" r="4.2" fill="#fff" stroke="#F7DC7A" strokeWidth="1.2" />
                            </g>
                        )}
                    </g>
                    <g className="oddy-pata">
                        <path d="M38 94 Q36 103 41 111 L57 111 Q55 101 50 93 Z" fill={u('fur')} />
                        <ellipse cx="49" cy="111" rx="9.5" ry="6.8" fill={u('fur')} />
                        <path d="M45.5 112 v3 M49 112.6 v3.3 M52.5 112 v3" stroke="#C99A55" strokeWidth="1.1" strokeLinecap="round" />
                    </g>
                </g>
            </g>
        </svg>
    );
}
