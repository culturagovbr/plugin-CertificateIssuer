<?php

namespace CertificateIssuer\Services;

/**
 * Texto de um bloco do certificado: troca os placeholders `{chave}` pelos valores
 * e converte a marcação simples (`**negrito**`, `_itálico_`, quebra de linha) em HTML.
 */
class Template
{
    const PLACEHOLDER = '/\{([a-zA-Z0-9_.]+)\}/';

    /** HTML seguro do texto, com os valores escapados. */
    public static function render(string $text, array $values): string
    {
        $html = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $html = preg_replace('/\*\*(.+?)\*\*/su', '<strong>$1</strong>', $html);
        $html = preg_replace('/(?<![\w])_(.+?)_(?![\w])/su', '<em>$1</em>', $html);

        $html = preg_replace_callback(
            self::PLACEHOLDER,
            fn($match) => htmlspecialchars(self::value($values, $match[1]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            $html
        );

        return str_replace(["\r\n", "\r", "\n"], '<br>', $html);
    }

    /** Texto puro, sem marcação, com os valores aplicados. */
    public static function plain(string $text, array $values): string
    {
        $text = preg_replace('/\*\*(.+?)\*\*/su', '$1', $text);
        $text = preg_replace('/(?<![\w])_(.+?)_(?![\w])/su', '$1', $text);

        return preg_replace_callback(self::PLACEHOLDER, fn($match) => self::value($values, $match[1]), $text);
    }

    /** Valor do placeholder em uma linha, sem espaços repetidos. */
    private static function value(array $values, string $key): string
    {
        $value = (string) ($values[$key] ?? '');

        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    /** Nome de arquivo seguro para o PDF. */
    public static function fileName(string $pattern, array $values): string
    {
        $name = self::plain($pattern, $values);
        $name = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: '';
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name);
        $name = trim($name, '-.');

        return ($name !== '' ? mb_substr($name, 0, 150) : 'certificado') . '.pdf';
    }
}
