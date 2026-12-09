<?php
/** File is the only live price source. History is private WordPress option data. */
namespace Eniverse\Manager\Pricing;
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Storage {
    const HISTORY = 'enm_pricing_history_v1';
    const LIMIT = 3;
    const RELATIVE_PATH = 'eniverse-calculator/websites/pricing.js';

    public static function path() { return trailingslashit( WP_CONTENT_DIR ) . self::RELATIVE_PATH; }

    public static function read() {
        $path = self::path();
        clearstatcache( true, $path );
        if ( ! is_file( $path ) || is_link( $path ) || ! is_readable( $path ) ) {
            throw new \RuntimeException( 'Nie znaleziono dostępnego pliku pricing.js w katalogu wp-content/' . self::RELATIVE_PATH . '. Wgraj swój istniejący cennik przez FTP. Wtyczka nie tworzy cennika automatycznie.' );
        }
        $source = file_get_contents( $path, false, null, 0, JsData::MAX_BYTES + 1 );
        if ( $source === false || strlen( $source ) > JsData::MAX_BYTES ) { throw new \RuntimeException( 'Nie można odczytać pliku lub przekroczono limit rozmiaru.' ); }
        return array( 'source' => $source, 'hash' => hash( 'sha256', $source ) );
    }

    private static function raw_history() {
        $history = get_option( self::HISTORY, array() );
        return is_array( $history ) ? $history : array();
    }

    public static function history() {
        return array_slice( self::raw_history(), 0, self::LIMIT );
    }

    /** Trim legacy history under the same lock as saves, without touching pricing.js. */
    public static function prune_history() {
        if ( count( self::raw_history() ) <= self::LIMIT ) { return true; }
        $lock_path = dirname( self::path() ) . '/.enm-pricing.lock';
        if ( is_link( $lock_path ) ) { return false; }
        $lock = @fopen( $lock_path, 'c' );
        if ( ! $lock ) { return false; }
        try {
            if ( ! flock( $lock, LOCK_EX | LOCK_NB ) ) { return false; }
            $history = self::raw_history();
            if ( count( $history ) <= self::LIMIT ) { return true; }
            $trimmed = array_slice( $history, 0, self::LIMIT );
            return update_option( self::HISTORY, $trimmed, false ) || get_option( self::HISTORY ) === $trimmed;
        } finally {
            flock( $lock, LOCK_UN ); fclose( $lock );
        }
    }

    public static function backup( $id ) {
        foreach ( self::history() as $item ) {
            if ( isset( $item['id'], $item['source'], $item['hash'] ) && hash_equals( $item['id'], $id ) ) {
                $source = base64_decode( $item['source'], true );
                if ( $source === false || ! hash_equals( $item['hash'], hash( 'sha256', $source ) ) ) { break; }
                return $source;
            }
        }
        throw new \RuntimeException( 'Nie znaleziono poprawnej kopii zapasowej.' );
    }

    public static function save( $data, $expected ) {
        return self::change( $expected, static function ( $source ) use ( $data ) {
            Validation::check( $data );
            $reader = new JsData( $source );
            $candidate = $reader->render( $data );
            $roundtrip = new JsData( $candidate );
            if ( ! JsData::equal( $data, $roundtrip->data() ) ) { throw new \RuntimeException( 'Kontrola ponownego odczytu pliku nie powiodła się.' ); }
            return $candidate;
        } );
    }

    public static function restore( $id, $expected ) {
        return self::change( $expected, static function () use ( $id ) { return self::backup( $id ); } );
    }

    private static function change( $expected, $make_candidate ) {
        $path = self::path(); $directory = dirname( $path );
        if ( ! is_string( $expected ) || ! preg_match( '/^[a-f0-9]{64}$/D', $expected ) ) { throw new \RuntimeException( 'Brak wersji pliku. Odśwież panel.' ); }
        if ( ! is_dir( $directory ) || ! is_writable( $directory ) || ! is_writable( $path ) || is_link( $path ) ) { throw new \RuntimeException( 'Brak uprawnień zapisu cennika. Sprawdź uprawnienia katalogu i pliku. Nie zmieniono cen.' ); }
        $lock_path = $directory . '/.enm-pricing.lock';
        if ( is_link( $lock_path ) ) { throw new \RuntimeException( 'Nieprawidłowa blokada pliku.' ); }
        $lock = @fopen( $lock_path, 'c' );
        if ( ! $lock ) { throw new \RuntimeException( 'Nie można utworzyć blokady zapisu.' ); }
        $temp = null; $previous = null; $staged = false; $committed = false;
        try {
            if ( ! flock( $lock, LOCK_EX | LOCK_NB ) ) { throw new \RuntimeException( 'Trwa inny zapis cennika. Spróbuj ponownie.' ); }
            $current = self::read();
            if ( ! hash_equals( $current['hash'], $expected ) ) { throw new \RuntimeException( 'Cennik został zmieniony od czasu otwarcia panelu (np. przez FTP). Odśwież stronę, aby nie nadpisać cudzych zmian.' ); }
            $candidate = $make_candidate( $current['source'] );
            Validation::check( ( new JsData( $candidate ) )->data() );
            if ( $candidate === $current['source'] ) { return false; }
            $temp = tempnam( $directory, '.enm-price-' );
            if ( $temp === false || dirname( $temp ) !== $directory ) { throw new \RuntimeException( 'Nie można utworzyć pliku tymczasowego w katalogu cennika.' ); }
            $mode = fileperms( $path );
            if ( $mode === false || file_put_contents( $temp, $candidate, LOCK_EX ) !== strlen( $candidate ) || file_get_contents( $temp ) !== $candidate || ! chmod( $temp, $mode & 0777 ) ) { throw new \RuntimeException( 'Zapis lub kontrola pliku tymczasowego nie powiodła się.' ); }
            $previous = self::raw_history();
            $history = $previous;
            array_unshift( $history, array( 'id' => bin2hex( random_bytes( 16 ) ), 'date' => gmdate( 'c' ), 'hash' => $current['hash'], 'source' => base64_encode( $current['source'] ) ) );
            $history = array_slice( $history, 0, self::LIMIT );
            // Make a durable copy before replacing the live file; restore old history on ordinary write failure.
            if ( ! update_option( self::HISTORY, $history, false ) && get_option( self::HISTORY ) !== $history ) { throw new \RuntimeException( 'Nie udało się zapisać kopii zapasowej. Cennik pozostaje bez zmian.' ); }
            $staged = true;
            if ( ! hash_equals( self::read()['hash'], $expected ) ) { throw new \RuntimeException( 'Plik zmienił się w czasie zapisu. Nie nadpisano zmian.' ); }
            if ( ! @rename( $temp, $path ) ) { throw new \RuntimeException( 'Nie udało się zastąpić pliku pricing.js. Przywrócono dotychczasowe ustawienia.' ); }
            $committed = true;
            clearstatcache( true, $path );
            return true;
        } finally {
            if ( $staged && ! $committed ) { update_option( self::HISTORY, $previous, false ); }
            if ( is_string( $temp ) && is_file( $temp ) ) { @unlink( $temp ); }
            flock( $lock, LOCK_UN ); fclose( $lock );
        }
    }
}
