<?php

namespace App\Support\Meta;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * De qué anuncio llegó la visita: los UTMs, el fbclid y los IDs de campaña, conjunto y anuncio que Meta pone en
 * la URL ({{campaign.id}}, {{adset.id}}, {{ad.id}} en los parámetros del anuncio). Se guarda en la sesión al
 * entrar y se copia al pedido al comprar.
 *
 * El consentimiento de publicidad lo deja el aviso de cookies en la cookie `ab_consentimiento` (= «meta»).
 * Sin él, el pedido no lleva fbp, fbc ni user agent, y a Meta no se le manda nada.
 */
class Atribucion
{
    public const COOKIE_CONSENTIMIENTO = 'ab_consentimiento';

    /** parámetro de la URL => columna del pedido */
    private const PARAMETROS = [
        'utm_source'   => 'utm_source',
        'utm_medium'   => 'utm_medium',
        'utm_campaign' => 'utm_campaign',
        'utm_content'  => 'utm_content',
        'utm_term'     => 'utm_term',
        'fbclid'       => 'fbclid',
        'campaign_id'  => 'meta_campana_id',
        'adset_id'     => 'meta_conjunto_id',
        'ad_id'        => 'meta_anuncio_id',
    ];

    private const LARGOS = ['utm_source' => 100, 'utm_medium' => 100, 'fbclid' => 255];

    /** Si la URL trae algún parámetro de campaña, reemplaza lo guardado (gana el último anuncio que trajo la visita). */
    public static function capturar(Request $request): void
    {
        $datos = [];
        foreach (self::PARAMETROS as $param => $columna) {
            $valor = $request->query($param);
            if (! is_string($valor) || trim($valor) === '') {
                continue;
            }
            $valor = trim($valor);
            if (str_starts_with($columna, 'meta_')) {
                if (! ctype_digit($valor) || strlen($valor) > 30) {
                    continue; // un ID de Meta son solo dígitos: lo demás es un {{macro}} sin resolver o basura
                }
            } else {
                $valor = Str::limit(strip_tags($valor), self::LARGOS[$param] ?? 150, '');
            }
            $datos[$columna] = $valor;
        }

        if ($datos === []) {
            return;
        }

        $datos['pagina_entrada'] = Str::limit('/' . ltrim($request->path(), '/'), 300, '');
        $datos['capturado_ms'] = (int) floor(microtime(true) * 1000);
        $request->session()->put('atribucion', $datos);
    }

    public static function consintio(Request $request): bool
    {
        return $request->cookie(self::COOKIE_CONSENTIMIENTO) === 'meta';
    }

    /** Las columnas del pedido: la atribución de la sesión y, solo con consentimiento, lo que Meta usa para cruzar. */
    public static function paraPedido(Request $request): array
    {
        $guardado = (array) $request->session()->get('atribucion', []);
        $datos = array_intersect_key($guardado, array_flip([...array_values(self::PARAMETROS), 'pagina_entrada']));

        $consiente = self::consintio($request);
        $datos['meta_consentimiento'] = $consiente;

        if ($consiente) {
            $fbp = (string) $request->cookie('_fbp');
            $fbc = (string) $request->cookie('_fbc');
            $datos['meta_fbp'] = preg_match('/^fb\.\d\.\d{10,13}\.\d{1,25}$/', $fbp) ? $fbp : null;
            // Sin la cookie _fbc del píxel, se arma desde el fbclid de la URL (formato de Meta: fb.1.<ms>.<fbclid>)
            $desdeUrl = filled($guardado['fbclid'] ?? null) ? 'fb.1.' . ($guardado['capturado_ms'] ?? now()->getTimestampMs()) . '.' . $guardado['fbclid'] : null;
            $datos['meta_fbc'] = preg_match('/^fb\.\d\.\d{10,13}\.[\w-]{1,230}$/', $fbc) ? $fbc
                : ($desdeUrl !== null && strlen($desdeUrl) <= 255 ? $desdeUrl : null); // recortado ya no sería el clic
            $datos['meta_user_agent'] = Str::limit((string) $request->userAgent(), 300, '') ?: null;
        }

        return $datos;
    }
}
