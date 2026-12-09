<?php
/** Restricted data-only JavaScript reader and writer. Never executes source code. */
namespace Eniverse\Manager\Pricing;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class JsData {
    const MAX_BYTES = 524288;
    private $source;
    private $offset = 0;
    private $count = 0;
    private $root;

    public function __construct( $source ) {
        if ( ! is_string( $source ) || strlen( $source ) > self::MAX_BYTES || ! preg_match( '//u', $source ) ) {
            throw new \RuntimeException( 'Niepoprawny lub zbyt duży plik cennika.' );
        }
        $this->source = $source;
        if ( substr( $source, 0, 3 ) === "\xEF\xBB\xBF" ) { $this->offset = 3; }
        foreach ( array( 'window', '.', 'ENIVERSE_CENNIK', '=' ) as $token ) { $this->expect( $token ); }
        $this->root = $this->parse( 0 );
        if ( ! is_object( $this->root['value'] ) ) { $this->fail(); }
        if ( $this->peek() === ';' ) { $this->take(); }
        if ( $this->peek() !== null ) { $this->fail(); }
    }

    public function data() { return $this->root['value']; }

    private function fail() {
        $line = substr_count( substr( $this->source, 0, $this->offset ), "\n" ) + 1;
        throw new \RuntimeException( 'Nieobsługiwana składnia pricing.js (wiersz ' . $line . '). Plik nie został zmieniony.' );
    }

    private function skip() {
        while ( $this->offset < strlen( $this->source ) ) {
            if ( preg_match( '~\G(?:\s+|//[^\r\n]*|/\*[\s\S]*?\*/)~u', $this->source, $m, 0, $this->offset ) ) {
                $this->offset += strlen( $m[0] );
            } else { break; }
        }
    }

    private function peek() {
        $this->skip();
        if ( $this->offset >= strlen( $this->source ) ) { return null; }
        if ( ! preg_match( '~\G(?:[{}\[\]:,;.=]|"(?:\\\\[^\r\n]|[^"\\\\\r\n])*"|\'(?:\\\\[^\r\n]|[^\'\\\\\r\n])*\'|-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?|[A-Za-z_$][A-Za-z0-9_$]*)~', $this->source, $m, 0, $this->offset ) ) { $this->fail(); }
        return $m[0];
    }

    private function take() {
        $token = $this->peek();
        if ( $token === null ) { $this->fail(); }
        $this->offset += strlen( $token );
        return $token;
    }

    private function expect( $token ) { if ( $this->take() !== $token ) { $this->fail(); } }

    private function string_value( $token ) {
        // Accept JSON-compatible escapes, including escaped apostrophes in single-quoted JS strings.
        if ( $token[0] === "'" ) {
            $inner = substr( $token, 1, -1 );
            $json = '"';
            for ( $i = 0; $i < strlen( $inner ); $i++ ) {
                $c = $inner[$i];
                if ( $c === '\\' ) {
                    $n = $inner[++$i] ?? '';
                    $json .= $n === "'" ? "'" : '\\' . $n;
                } else { $json .= $c === '"' ? '\\"' : $c; }
            }
            $token = $json . '"';
        }
        $value = json_decode( $token, false, 32 );
        if ( json_last_error() !== JSON_ERROR_NONE || ! is_string( $value ) ) { $this->fail(); }
        return $value;
    }

    private function parse( $depth ) {
        if ( $depth > 32 || ++$this->count > 30000 ) { $this->fail(); }
        $this->skip();
        $start = $this->offset;
        $token = $this->take();
        $children = array();
        if ( $token === '{' || $token === '[' ) {
            $object = $token === '{';
            $end = $object ? '}' : ']';
            $value = $object ? new \stdClass() : array();
            while ( $this->peek() !== $end ) {
                if ( $object ) {
                    $key = $this->take();
                    if ( $key[0] === '"' || $key[0] === "'" ) { $key = $this->string_value( $key ); }
                    elseif ( ! preg_match( '/^[A-Za-z_$][A-Za-z0-9_$]*$/D', $key ) ) { $this->fail(); }
                    if ( in_array( $key, array( '__proto__', 'constructor', 'prototype' ), true ) || property_exists( $value, $key ) ) { $this->fail(); }
                    $this->expect( ':' );
                } else { $key = count( $children ); }
                $child = $this->parse( $depth + 1 );
                $children[$key] = $child;
                if ( $object ) { $value->{$key} = $child['value']; }
                else { $value[] = $child['value']; }
                if ( $this->peek() === $end ) { break; }
                $this->expect( ',' );
            }
            $this->expect( $end );
        } elseif ( $token[0] === '"' || $token[0] === "'" ) { $value = $this->string_value( $token ); }
        elseif ( $token === 'true' || $token === 'false' ) { $value = $token === 'true'; }
        elseif ( $token === 'null' ) { $value = null; }
        elseif ( is_numeric( $token ) ) {
            $value = $token + 0;
            if ( ! is_finite( (float) $value ) || abs( $value ) > 9007199254740991 ) { $this->fail(); }
        } else { $this->fail(); }
        return array( 'start' => $start, 'end' => $this->offset, 'value' => $value, 'children' => $children );
    }

    public static function equal( $a, $b ) { return json_encode( $a, JSON_UNESCAPED_UNICODE ) === json_encode( $b, JSON_UNESCAPED_UNICODE ); }

    public function render( $data ) {
        return substr( $this->source, 0, $this->root['start'] ) . $this->patch( $this->root, $data, 0 ) . substr( $this->source, $this->root['end'] );
    }

    /** Keep original whitespace and comments for unchanged structures; rebuild only a changed collection. */
    private function patch( $node, $value, $depth ) {
        $old = $node['value'];
        if ( self::equal( $old, $value ) ) { return substr( $this->source, $node['start'], $node['end'] - $node['start'] ); }
        $same_type = ( is_object( $old ) && is_object( $value ) ) || ( is_array( $old ) && is_array( $value ) );
        if ( $same_type && array_keys( (array) $old ) === array_keys( (array) $value ) ) {
            // Reordering rows must not attach old comments to different service identifiers.
            if ( is_array( $old ) ) {
                foreach ( $old as $i => $item ) {
                    if ( is_object( $item ) && isset( $item->id ) && ( $value[$i]->id ?? null ) !== $item->id ) { return self::format( $value, $depth ); }
                }
            }
            $cursor = $node['start']; $out = '';
            foreach ( (array) $value as $key => $child ) {
                $span = $node['children'][$key];
                $out .= substr( $this->source, $cursor, $span['start'] - $cursor ) . $this->patch( $span, $child, $depth + 1 );
                $cursor = $span['end'];
            }
            return $out . substr( $this->source, $cursor, $node['end'] - $cursor );
        }
        return self::format( $value, $depth );
    }

    private static function format( $value, $depth ) {
        $indent = str_repeat( '  ', $depth );
        if ( is_object( $value ) || is_array( $value ) ) {
            $object = is_object( $value ); $open = $object ? '{' : '['; $close = $object ? '}' : ']';
            $parts = array();
            foreach ( (array) $value as $key => $child ) {
                $name = $object ? ( preg_match( '/^[A-Za-z_$][A-Za-z0-9_$]*$/D', (string) $key ) ? $key : self::format( (string) $key, $depth + 1 ) ) . ': ' : '';
                $parts[] = $name . self::format( $child, $depth + 1 );
            }
            if ( ! $parts ) { return $open . $close; }
            if ( ! $object && ! array_filter( $value, static function ( $v ) { return is_array( $v ) || is_object( $v ); } ) && strlen( implode( ', ', $parts ) ) < 100 ) { return '[' . implode( ', ', $parts ) . ']'; }
            return $open . "\n" . $indent . '  ' . implode( ",\n" . $indent . '  ', $parts ) . "\n" . $indent . $close;
        }
        $encoded = json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        if ( $encoded === false ) { throw new \RuntimeException( 'Nie można zapisać danych JavaScript.' ); }
        return $encoded;
    }
}
