<?php
namespace Yablonsky\PerformanceSEO\Core;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Input-boundary validators for byte-sensitive request fields.
 *
 * Ordinary scalars are type-checked, unslashed and sanitized at the
 * WordPress request boundary. The fields below must preserve their meaningful syntax (JSON,
 * CSV, redirect patterns, and encoded request URLs), so validation is paired
 * with a separate, context-specific parser/sanitizer at the call site.
 */
final class InputValidation {
    /** @param mixed $value */
    public static function json( $value ) {
        if ( ! is_string( $value ) || '' === $value || strlen( $value ) > 1048576 ) { return null; }
        json_decode( $value, true );
        return JSON_ERROR_NONE === json_last_error() ? $value : null;
    }

    /** @param mixed $value */
    public static function csv( $value ) {
        if ( ! is_string( $value ) || strlen( $value ) > 1048576 ) { return null; }
        return preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value ) ? null : $value;
    }

    /** @param mixed $value */
    public static function urlOrPattern( $value ) {
        if ( ! is_string( $value ) || strlen( $value ) > 4096 ) { return null; }
        return preg_match( '/[\x00-\x1F\x7F]/', $value ) ? null : $value;
    }

    /** @param mixed $value */
    public static function requestTarget( $value ) {
        if ( ! is_string( $value ) || strlen( $value ) > 8192 ) { return null; }
        return preg_match( '/[\x00-\x1F\x7F]/', $value ) ? null : $value;
    }

    /**
     * Sanitize a URL path without removing legitimate percent escapes or Unicode.
     * Reject malformed or non-path request targets rather than rewriting them.
     * @param mixed $value
     */
    public static function urlPath( $value ): string {
        $value = self::requestTarget( $value );
        if ( ! is_string( $value ) || '' === $value || '/' !== $value[0] || 0 === strpos( $value, '//' ) ) { return ''; }
        if ( 1 !== preg_match( '//u', $value ) || preg_match( '/[\x00-\x20\x7F<>"`\\\\]|%(?:0[ad]|00)|%(?![0-9a-f]{2})/i', $value ) ) { return ''; }
        $clean = esc_url_raw( $value, array( 'http', 'https' ) );
        // Reject meaningful sanitizer changes; keep equivalent encodings for existing path keys.
        if ( '' === $clean || ( $clean !== $value && rawurldecode( $clean ) !== rawurldecode( $value ) ) ) { return ''; }
        return $value;
    }

    /** @param mixed $value */
    public static function requestPath( $value ): string {
        $value = self::requestTarget( $value );
        if ( ! is_string( $value ) || '' === $value || '/' !== $value[0] || 0 === strpos( $value, '//' ) ) { return ''; }
        $path = wp_parse_url( $value, PHP_URL_PATH );
        return self::urlPath( $path );
    }

    /** Decode an agent route without introducing unsafe URL syntax into home_url(). */
    public static function decodedRoutePath( string $path ): string {
        $path = self::urlPath( $path );
        if ( '' === $path ) { return ''; }
        $decoded = rawurldecode( $path );
        if ( 1 !== preg_match( '//u', $decoded ) || preg_match( '/[\x00-\x1F\x7F<>"`\\\\]/', $decoded ) || 0 === strpos( $decoded, '//' ) ) { return ''; }
        // Keep reserved delimiters as path data, not a new URL query or fragment.
        $decoded = strtr( $decoded, array( '%' => '%25', ' ' => '%20', '?' => '%3F', '#' => '%23' ) );
        $safe = esc_url_raw( $decoded, array( 'http', 'https' ) );
        return self::urlPath( $safe );
    }

    /** @param mixed $value */
    public static function regexOrigin( $value ): string {
        $value = self::urlOrPattern( $value );
        if ( ! is_string( $value ) || strlen( $value ) > 512 || 1 !== preg_match( '//u', $value ) ) { return ''; }
        // Recognize PCRE angle-bracket constructs without treating them as HTML.
        // Reject other angle brackets instead of rewriting a user-defined expression.
        $literal = preg_replace( '~\(\?P?<[A-Za-z_][A-Za-z0-9_]*>|\\\\(?:[kg]<[A-Za-z_][A-Za-z0-9_]*>|g<[-+]?[0-9]+>)|\(\?<(?=[=!])|\(\?>~', '', $value );
        if ( ! is_string( $literal ) || strpbrk( $literal, '<>' ) !== false ) { return ''; }
        return $value;
    }

    /** @param mixed $value */
    public static function queryString( $value ): ?string {
        $value = self::requestTarget( $value );
        if ( ! is_string( $value ) || 1 !== preg_match( '//u', $value ) || preg_match( '/%(?![0-9a-f]{2})/i', $value ) || 1 !== preg_match( '//u', rawurldecode( $value ) ) ) { return null; }
        // The serialized query is not HTML; callers parse it and sanitize individual retained values.
        return $value;
    }

    /**
     * Preserve meaningful newlines, HTML and percent-encoded bytes for values
     * whose field-specific sanitizer runs at the call site. Reject unexpected
     * control characters and unbounded request payloads before processing.
     * @param mixed $value
     */
    public static function structuredScalar( $value ) {
        if ( ! is_string( $value ) || strlen( $value ) > 1048576 ) { return null; }
        return preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value ) ? null : $value;
    }

    /** @param mixed $value */
    public static function richHtml( $value ) {
        if ( ! is_string( $value ) || strlen( $value ) > 1048576 ) { return null; }
        return wp_kses_post( $value );
    }
}
