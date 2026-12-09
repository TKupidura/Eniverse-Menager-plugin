<?php
/** Validate the same data contract as calculator.js, with additional reference checks. */
namespace Eniverse\Manager\Pricing;
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Validation {
    const LISTS = array( 'pakiety', 'dodatki', 'seo', 'marketing', 'kontakt', 'szkolenia', 'uslugiRoczne' );
    const EXPANSIONS = array( 'dodatkowaSekcja', 'dodatkowaPodstrona', 'dodatkowyJezyk', 'dodatkowaRundaPoprawek' );

    private static function require( $condition, $message ) {
        if ( ! $condition ) { throw new \RuntimeException( $message ); }
    }
    private static function number( $v ) { return ( is_int( $v ) || is_float( $v ) ) && is_finite( (float) $v ); }
    private static function price( $v ) { return self::number( $v ) && $v >= 0 && $v * 100 <= 9007199254740991 && abs( $v * 100 - round( $v * 100 ) ) < 0.000001; }
    private static function percent( $v ) { return self::number( $v ) && $v >= 0 && $v <= 100; }
    private static function integer( $v ) { return self::number( $v ) && floor( $v ) == $v && $v >= 0 && $v <= 9007199254740991; }
    private static function name( $v ) { return is_string( $v ) && trim( $v ) !== '' && ! preg_match( '/[<>\x00-\x1F]/u', $v ); }
    private static function id( $v ) {
        return is_string( $v ) && preg_match( '/^[A-Za-z][A-Za-z0-9_-]*$/D', $v ) && ! in_array( $v, array( 'constructor', 'prototype', '__proto__', 'toString', 'toLocaleString', 'valueOf', 'hasOwnProperty', 'isPrototypeOf', 'propertyIsEnumerable', '__defineGetter__', '__defineSetter__', '__lookupGetter__', '__lookupSetter__' ), true );
    }
    public static function period( $value, $fallback = '' ) {
        if ( $value === null ) { return $fallback; }
        self::require( is_string( $value ), 'Okres opłaty musi być tekstem.' );
        $value = strtolower( strtr( trim( $value ), array( 'ą'=>'a','ć'=>'c','ę'=>'e','ł'=>'l','ń'=>'n','ó'=>'o','ś'=>'s','ź'=>'z','ż'=>'z','Ą'=>'a','Ć'=>'c','Ę'=>'e','Ł'=>'l','Ń'=>'n','Ó'=>'o','Ś'=>'s','Ź'=>'z','Ż'=>'z' ) ) );
        if ( $value === '' ) { return ''; }
        if ( in_array( $value, array( 'miesiecznie','miesiac','miesieczna','miesieczny','mies','mies.','mc','m-c','monthly','/ mies.','/ miesiac' ), true ) ) { return 'miesiecznie'; }
        if ( in_array( $value, array( 'rocznie','rok','roczna','roczny','annual','yearly','/ rok' ), true ) ) { return 'rocznie'; }
        throw new \RuntimeException( 'Nieprawidłowy okres opłaty: ' . $value );
    }
    private static function annual_rate( $price, $period ) { return $period === 'miesiecznie' ? round( $price * 12, 2 ) : $price; }
    private static function safe_tree( $v, $depth = 0 ) {
        self::require( $depth <= 32, 'Zbyt złożona struktura cennika.' );
        if ( is_object( $v ) || is_array( $v ) ) {
            foreach ( (array) $v as $k => $child ) {
                self::require( ! in_array( (string) $k, array( '__proto__', 'constructor', 'prototype' ), true ), 'Niedozwolony klucz danych.' );
                self::safe_tree( $child, $depth + 1 );
            }
        } else {
            self::require( is_null( $v ) || is_string( $v ) || is_bool( $v ) || ( self::number( $v ) && abs( $v ) <= 9007199254740991 ), 'Niedozwolona wartość danych.' );
        }
    }
    private static function service( $row, $label ) {
        self::require( is_object( $row ) && self::name( $row->nazwa ?? null ) && self::price( $row->cena ?? null ), 'Niepoprawna nazwa lub cena: ' . $label );
        self::period( $row->okresOplaty ?? null );
        if ( property_exists( $row, 'opis' ) ) { self::require( is_string( $row->opis ) && ! preg_match( '/[<>\x00]/u', $row->opis ), 'Niepoprawny opis: ' . $label ); }
    }

    public static function check( $data ) {
        self::require( is_object( $data ), 'Brak struktury cennika.' );
        self::safe_tree( $data );
        $ids = array();
        foreach ( self::LISTS as $list ) {
            self::require( isset( $data->{$list} ) && is_array( $data->{$list} ), 'Brak listy: ' . $list );
            $ids[$list] = array();
            foreach ( $data->{$list} as $row ) {
                self::require( is_object( $row ) && self::id( $row->id ?? null ) && ! in_array( $row->id, $ids[$list], true ), 'Niepoprawny lub powtórzony identyfikator: ' . $list );
                $ids[$list][] = $row->id;
                if ( $list !== 'pakiety' ) { self::service( $row, $row->id ); }
            }
        }
        self::require( count( $ids['pakiety'] ) > 0, 'Pozostaw przynajmniej jeden pakiet w cenniku.' );
        $reserved = array( 'training','sections','pages','seo','contact','revisions','billing','hosting','care','languages','templateId','annual' );
        foreach ( array_merge( $ids['dodatki'], $ids['marketing'] ) as $id ) {
            self::require( ! in_array( $id, $reserved, true ), 'Powtórzony lub zarezerwowany identyfikator dodatku: ' . $id );
            $reserved[] = $id;
        }
        foreach ( $data->pakiety as $p ) {
            self::require( self::integer( $p->revisions ?? null ) && in_array( $p->hosting ?? null, array( 'subscription','optional','year' ), true ), 'Niepoprawny zakres pakietu: ' . $p->id );
            foreach ( array( 'seo'=>'seo','kontakt'=>'kontakt','szkolenie'=>'szkolenia' ) as $field => $list ) {
                self::require( in_array( $p->{$field} ?? null, $ids[$list], true ) || ( ( $p->{$field} ?? null ) === '__none' && ( ! $data->{$list} || $data->{$list}[0]->cena != 0 ) ), 'Pakiet ' . $p->id . ': wybierz istniejący wariant ' . $field . '.' );
            }
            if ( $p->id === 'mini' ) {
                $a = $p->platnosc ?? null;
                self::require( is_object( $a ), 'Brak stawek Abonamentu.' );
                foreach ( array( 'miesiecznie','roczniePromocja','rocznieRegularna' ) as $k ) { self::require( self::price( $a->{$k} ?? null ), 'Niepoprawna stawka Abonamentu: ' . $k ); }
                self::require( ! isset( $a->okresOplaty ) || is_object( $a->okresOplaty ), 'Niepoprawne okresy Abonamentu.' );
                self::period( $a->okresOplaty->miesiecznie ?? null, 'miesiecznie' );
                $promo = self::annual_rate( $a->roczniePromocja, self::period( $a->okresOplaty->roczniePromocja ?? null, 'rocznie' ) );
                $regular = self::annual_rate( $a->rocznieRegularna, self::period( $a->okresOplaty->rocznieRegularna ?? null, 'rocznie' ) );
                self::require( $promo <= $regular, 'Cena promocyjna Abonamentu nie może przekraczać regularnej (po przeliczeniu okresu).' );
                if ( isset( $p->zaliczka ) ) {
                    $z = $p->zaliczka;
                    self::require( is_object( $z ) && is_bool( $z->aktywna ?? null ) && self::price( $z->progKwotowy ?? null ) && self::percent( $z->procent ?? null ) && ( ! isset( $z->tylkoPlatnoscRoczna ) || $z->tylkoPlatnoscRoczna === true ), 'Niepoprawna zaliczka Abonamentu. Obecny kalkulator obsługuje ją wyłącznie rocznie.' );
                }
            } else {
                self::require( self::price( $p->cena ?? null ), 'Niepoprawna cena pakietu: ' . $p->id );
                self::period( $p->okresOplaty ?? null );
            }
        }
        foreach ( array( 'dodatki','marketing','uslugiRoczne' ) as $list ) {
            foreach ( $data->{$list} as $row ) {
                foreach ( array( 'wPakietach','dostepneWPakietach' ) as $key ) {
                    if ( property_exists( $row, $key ) ) {
                        self::require( is_array( $row->{$key} ), 'Niepoprawne przypisania: ' . $row->id );
                        $seen = array();
                        foreach ( $row->{$key} as $id ) {
                            self::require( self::id( $id ) && in_array( $id, $ids['pakiety'], true ) && ! in_array( $id, $seen, true ), 'Nieznany lub powtórzony pakiet w usłudze: ' . $row->id );
                            $seen[] = $id;
                        }
                    }
                }
                if ( isset( $row->dostepneWPakietach ) ) {
                    $included = $row->wPakietach ?? array();
                    if ( $list === 'uslugiRoczne' && $row->id === 'hosting' && ! isset( $row->wPakietach ) ) {
                        $included = array_map( static function ( $p ) { return $p->id; }, array_filter( $data->pakiety, static function ( $p ) { return $p->hosting !== 'optional'; } ) );
                    }
                    self::require( ! array_diff( $included, $row->dostepneWPakietach ), 'Usługa w cenie musi być dostępna: ' . $row->id );
                }
            }
        }
        self::require( isset( $data->rozbudowa ) && is_object( $data->rozbudowa ), 'Brak sekcji rozbudowy.' );
        foreach ( $data->rozbudowa as $key => $row ) { self::require( in_array( $key, self::EXPANSIONS, true ), 'Nieobsługiwany mechanizm rozbudowy: ' . $key ); self::service( $row, $key ); }
        $l = $data->jezyki ?? null;
        self::require( is_object( $l ) && is_bool( $l->aktywne ?? null ) && is_array( $l->stawkiProcentowe ?? null ) && count( $l->stawkiProcentowe ) > 0 && is_array( $l->lista ?? null ) && count( $l->lista ) > 0, 'Niepoprawne ustawienia języków.' );
        foreach ( $l->stawkiProcentowe as $rate ) { self::require( self::percent( $rate ), 'Stawka języka musi mieścić się w zakresie 0–100%.' ); }
        $seen = array(); foreach ( $l->lista as $language ) { self::require( self::name( $language ) && ! in_array( $language, $seen, true ), 'Niepoprawny lub powtórzony język.' ); $seen[] = $language; }
        $u = $data->ustawienia ?? null;
        self::require( is_object( $u ) && self::integer( $u->okresAbonamentu ?? null ) && $u->okresAbonamentu >= 1 && $u->okresAbonamentu <= 120 && self::percent( $u->zaliczkaProcent ?? null ) && is_bool( $u->zaokraglanieRat ?? null ) && self::price( $u->progZaokraglania ?? null ) && $u->progZaokraglania <= 1, 'Niepoprawne ustawienia rozliczeń.' );
        return $data;
    }
}
