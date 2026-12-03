<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * La política de cookies y la de privacidad suman el píxel de Meta y la API de conversiones.
 *
 * Decían «No usamos cookies de publicidad»: con el píxel eso deja de ser cierto cuando la tienda lo activa. Cada
 * frase se reemplaza solo si sigue escrita como la dejó 2026_10_11_210000_textos_legales; lo que ya se haya
 * cambiado en el panel (Tienda online → Páginas) no se toca. down() devuelve las frases originales.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->aplicar(false);
    }

    public function down(): void
    {
        $this->aplicar(true);
    }

    private function aplicar(bool $revertir): void
    {
        foreach ($this->cambios() as $slug => $pares) {
            $pagina = DB::table('pages')->where('slug', $slug)->first();
            if (! $pagina) {
                continue;
            }

            $texto = (string) $pagina->content;
            foreach ($pares as [$antes, $despues]) {
                [$buscar, $poner] = $revertir ? [$despues, $antes] : [$antes, $despues];
                if (substr_count($texto, $buscar) === 1) {
                    $texto = str_replace($buscar, $poner, $texto);
                }
            }

            if ($texto !== $pagina->content) {
                // La fecha de vigencia pasa a la de hoy (la página promete actualizarla cuando cambian las cookies)
                $texto = preg_replace(
                    '#(<p><strong>Última actualización y entrada en vigor:</strong> )[^<]+(</p>)#u',
                    '${1}' . now()->locale('es')->isoFormat('D [de] MMMM [de] YYYY') . '${2}',
                    $texto,
                    1,
                );
                DB::table('pages')->where('id', $pagina->id)->update(['content' => $texto, 'updated_at' => now()]);
            }
        }
    }

    /** slug => [[frase original, frase nueva], …] */
    private function cambios(): array
    {
        $publicidad = '<h2>Cookies de publicidad (opcionales)</h2>'
            . "\n<p>Solo existen si la tienda activa el píxel de Meta y tú pulsas «Aceptar» en el aviso:</p>\n<ul>\n"
            . "<li><strong>_fbp</strong> — Meta (Facebook e Instagram). Distingue tu navegador para medir qué anuncios traen visitas y compras a la tienda. Dura 90 días.</li>\n"
            . "<li><strong>_fbc</strong> — Meta. Guarda el identificador del anuncio en el que hiciste clic, si llegaste desde uno. Dura 90 días.</li>\n"
            . "<li><strong>Cookies de Meta en sus propios dominios</strong> (en facebook.com) — Las crea Meta al cargar el píxel. No las leemos ni las controlamos; se borran desde tu navegador.</li>\n"
            . "</ul>\n<p>Si aceptaste y compras, cuando confirmamos tu pago le avisamos la compra a Meta desde nuestro servidor (API de conversiones): el monto, los productos y tu correo y teléfono cifrados con un hash, que Meta usa solo para relacionar la compra con un anuncio. Si rechazaste, no le enviamos nada.</p>\n";

        return [
            'cookies' => [
                [
                    'Las de analítica de terceros, si la tienda las activa, se crean solo si aceptas el aviso. No usamos cookies de publicidad.',
                    'Las de analítica y publicidad de terceros, si la tienda las activa, se crean solo si aceptas el aviso.',
                ],
                [
                    "<h2>Cookies de terceros al ver el mapa</h2>",
                    $publicidad . "<h2>Cookies de terceros al ver el mapa</h2>",
                ],
                [
                    '<li><strong>XSRF-TOKEN</strong> — Propia. Protege los formularios contra envíos falsificados desde otros sitios. Dura lo mismo que la sesión.</li>',
                    '<li><strong>XSRF-TOKEN</strong> — Propia. Protege los formularios contra envíos falsificados desde otros sitios. Dura lo mismo que la sesión.</li>'
                        . "\n<li><strong>ab_consentimiento</strong> — Propia. Le dice a nuestro servidor si aceptaste la publicidad de Meta: si no, no le avisamos nada de tu compra. Se crea cuando eliges en el aviso y dura 1 año.</li>",
                ],
                [
                    'Recuerda si aceptaste o rechazaste las cookies de analítica, para no preguntarte en cada visita.',
                    'Recuerda si aceptaste o rechazaste las cookies de analítica y publicidad, para no preguntarte en cada visita.',
                ],
                [
                    'Cuando la tienda usa analítica de terceros, en tu primera visita aparece un aviso con dos botones, «Aceptar» y «Rechazar». Ninguna herramienta de analítica se carga hasta que aceptes, y puedes seguir comprando sin elegir.',
                    'Cuando la tienda usa analítica o publicidad de terceros, en tu primera visita aparece un aviso con dos botones, «Aceptar» y «Rechazar». Ninguna herramienta de analítica ni de publicidad se carga hasta que aceptes, y puedes seguir comprando sin elegir. Si aceptaste solo la analítica y después la tienda suma la publicidad de Meta, el aviso vuelve a preguntarte.',
                ],
                [
                    'borra tu decisión y las cookies propias de Google Analytics y Clarity, y el aviso vuelve a preguntarte.',
                    'borra tu decisión y las cookies propias de Google Analytics, Clarity y Meta, y el aviso vuelve a preguntarte.',
                ],
            ],
            'privacidad' => [
                [
                    'Si la tienda usa Google Analytics o Microsoft Clarity, solo se cargan si aceptas el aviso de cookies.',
                    'Si la tienda usa Google Analytics, Microsoft Clarity o el píxel de Meta, solo se cargan si aceptas el aviso de cookies.',
                ],
                [
                    'Los configuramos sin funciones publicitarias. El detalle está en la <a href="/paginas/cookies">política de cookies</a>.</li>',
                    'Los configuramos sin funciones publicitarias. El detalle está en la <a href="/paginas/cookies">política de cookies</a>.</li>'
                        . "\n<li><strong>Meta (Facebook e Instagram):</strong> solo si la tienda activa su píxel y tú aceptas las cookies de publicidad. Meta recibe las páginas y los productos que ves y, si compras, el monto, los productos y tu correo y teléfono cifrados con un hash, para medir nuestros anuncios. Si rechazas, no recibe nada. El detalle está en la <a href=\"/paginas/cookies\">política de cookies</a>.</li>",
                ],
                [
                    'como el newsletter o las cookies de analítica.',
                    'como el newsletter o las cookies de analítica y publicidad.',
                ],
            ],
        ];
    }
};
