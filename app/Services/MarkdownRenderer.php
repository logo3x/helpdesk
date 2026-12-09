<?php

namespace App\Services;

use Illuminate\Support\HtmlString;

/**
 * Markdown seguro para textos que escriben usuarios, agentes o la IA
 * (descripciones, comentarios, artículos de la base de conocimiento).
 *
 * El HTML incrustado se muestra como texto y los enlaces peligrosos
 * (javascript:, data:…) se descartan, para evitar XSS almacenado.
 */
class MarkdownRenderer
{
    public static function safe(?string $text): HtmlString
    {
        return str((string) $text)->markdown([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
        ])->toHtmlString();
    }

    /**
     * Texto plano sin marcas de Markdown (sin **, `, #…), para líneas
     * compactas como los eventos del sistema en la conversación.
     */
    public static function plain(?string $text, ?int $limit = null): string
    {
        $plain = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) self::safe($text)), ENT_QUOTES | ENT_HTML5)));

        return $limit ? (string) str($plain)->limit($limit) : $plain;
    }
}
