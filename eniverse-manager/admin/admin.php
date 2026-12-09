<?php
/** Shared administration. Business logic stays in the original modules. */

namespace Eniverse\Manager;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Admin {
    const MENU = 'eniverse-manager';
    const TEMPLATES = 'edit.php?post_type=eniverse_template';
    const DIAGNOSTICS = 'eniverse-manager-diagnostics';
    const QUOTE_MAIL = 'eniverse-quote-mail';
    const PRICING = 'eniverse-pricing';

    public static function init() {
        add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 5 );
        add_action( 'admin_menu', array( __CLASS__, 'finalize_menu' ), 999 );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
        add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
        add_action( 'admin_notices', array( __CLASS__, 'overlap_notice' ) );
        add_action( 'all_admin_notices', array( __CLASS__, 'template_navigation' ) );
        add_action( 'admin_menu', array( __CLASS__, 'redirect_old_pages' ), 1 );
        add_filter( 'parent_file', array( __CLASS__, 'parent_file' ) );
        add_filter( 'submenu_file', array( __CLASS__, 'submenu_file' ) );
    }

    public static function register_menu() {
        add_menu_page( 'Eniverse Manager', 'Eniverse Manager', 'manage_options', self::MENU, array( __CLASS__, 'dashboard' ), 'dashicons-screenoptions', 26 );
        add_submenu_page( self::MENU, 'Pulpit', 'Pulpit', 'manage_options', self::MENU, array( __CLASS__, 'dashboard' ) );
        add_submenu_page( self::MENU, 'Kalkulatory i Pakiety', 'Kalkulatory i Pakiety', 'manage_options', self::PRICING, array( \Eniverse\Manager\Pricing\Admin::class, 'render' ) );
        $hook = add_submenu_page( self::MENU, 'Informacje i diagnostyka', 'Informacje i diagnostyka', 'manage_options', self::DIAGNOSTICS, array( __CLASS__, 'diagnostics' ) );
        if ( $hook ) {
            add_action( 'load-' . $hook, array( __CLASS__, 'verify_diagnostic_request' ) );
        }
    }

    /** The native template post-type menu is appended by WordPress after our menu. */
    public static function finalize_menu() {
        global $submenu;
        if ( ! isset( $submenu[ self::MENU ] ) ) {
            return;
        }
        // Internal screens use the non-visible admin.php parent and keep their registered callbacks.
        remove_submenu_page( self::MENU, 'post-new.php?post_type=eniverse_template' );
        $order = array( self::MENU, self::TEMPLATES, self::QUOTE_MAIL, self::PRICING, self::DIAGNOSTICS );
        $rank = array_flip( $order );
        usort( $submenu[ self::MENU ], static function ( $a, $b ) use ( $rank ) {
            return ( $rank[ $a[2] ] ?? 100 ) <=> ( $rank[ $b[2] ] ?? 100 );
        } );
    }

    private static function page() {
        return isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
    }

    private static function url( $page ) {
        return add_query_arg( 'page', $page, admin_url( 'admin.php' ) );
    }

    private static function is_template_screen() {
        $screen = get_current_screen();
        return $screen && 'eniverse_template' === $screen->post_type;
    }

    public static function is_template_area() {
        return self::is_template_screen() || in_array( self::page(), array( 'etm-thumbnails', 'etm-migration', 'etm-diagnostics' ), true );
    }

    private static function is_manager_area() {
        return self::is_template_area() || in_array( self::page(), array( self::MENU, self::QUOTE_MAIL, self::PRICING, self::DIAGNOSTICS ), true );
    }

    public static function body_class( $classes ) {
        return self::is_manager_area() ? $classes . ' enm-admin' : $classes;
    }

    public static function enqueue() {
        if ( self::is_manager_area() ) {
            wp_enqueue_style( 'eniverse-manager-admin', plugins_url( 'admin.css', __FILE__ ), array(), Plugin::VERSION );
        }
        if ( self::page() === self::PRICING ) {
            \Eniverse\Manager\Pricing\Admin::enqueue();
        }
    }

    public static function overlap_notice() {
        if ( self::is_manager_area() && current_user_can( 'manage_options' ) && ( ! Plugin::has_module( 'templates' ) || ! Plugin::has_module( 'quote_mail' ) ) ) {
            echo '<div class="notice notice-warning"><p><strong>Eniverse Manager:</strong> co najmniej jeden poprzedni moduł jest już załadowany. Manager nie rejestruje go ponownie. Wyłącz stare wtyczki przed korzystaniem ze wspólnego panelu.</p></div>';
        }
    }

    public static function parent_file( $parent ) {
        if ( Plugin::has_module( 'templates' ) && ( self::is_template_screen() || in_array( self::page(), array( 'etm-thumbnails', 'etm-migration', 'etm-diagnostics' ), true ) ) ) {
            return self::MENU;
        }
        return $parent;
    }

    public static function submenu_file( $file ) {
        if ( ! Plugin::has_module( 'templates' ) ) {
            return $file;
        }
        if ( 'etm-diagnostics' === self::page() ) {
            return self::DIAGNOSTICS;
        }
        if ( self::is_template_screen() || in_array( self::page(), array( 'etm-thumbnails', 'etm-migration' ), true ) ) {
            return self::TEMPLATES;
        }
        return $file;
    }

    public static function template_navigation() {
        if ( ! Plugin::has_module( 'templates' ) || ! current_user_can( 'manage_options' ) ||
            ( ! self::is_template_screen() && ! in_array( self::page(), array( 'etm-thumbnails', 'etm-migration' ), true ) ) ) {
            return;
        }
        $links = array(
            array( admin_url( self::TEMPLATES ), 'Biblioteka' ),
            array( admin_url( 'post-new.php?post_type=eniverse_template' ), 'Dodaj szablon' ),
            array( self::url( 'etm-thumbnails' ), 'Ustawienia miniatur' ),
            array( self::url( 'etm-migration' ), 'Migracja demo' ),
        );
        echo '<nav class="enm-nav" aria-label="Szablony Eniverse">';
        foreach ( $links as $link ) {
            printf( '<a class="button" href="%s">%s</a>', esc_url( $link[0] ), esc_html( $link[1] ) );
        }
        echo '</nav>';
    }

    /** Preserve old bookmarked admin links without registering duplicate menus. */
    public static function redirect_old_pages() {
        global $pagenow;
        if ( ! current_user_can( 'manage_options' ) || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
            return;
        }
        $page = self::page();
        $post_type = isset( $_GET['post_type'] ) && is_string( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
        if ( Plugin::has_module( 'templates' ) && 'edit.php' === $pagenow && 'eniverse_template' === $post_type && in_array( $page, array( 'etm-thumbnails', 'etm-migration', 'etm-diagnostics' ), true ) ) {
            wp_safe_redirect( self::url( $page ) );
            exit;
        }
        if ( Plugin::has_module( 'quote_mail' ) && 'options-general.php' === $pagenow && self::QUOTE_MAIL === $page ) {
            wp_safe_redirect( self::url( self::QUOTE_MAIL ) );
            exit;
        }
    }

    private static function card( $title, $description, $url, $label, $icon ) {
        echo '<section class="enm-card">';
        printf( '<span class="dashicons %s" aria-hidden="true"></span><h2>%s</h2><p>%s</p>', esc_attr( $icon ), esc_html( $title ), esc_html( $description ) );
        if ( $url ) {
            printf( '<p><a class="button button-secondary" href="%s">%s</a></p>', esc_url( $url ), esc_html( $label ) );
        }
        echo '</section>';
    }

    public static function dashboard() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        echo '<div class="wrap enm-wrap"><div class="enm-heading"><div><p class="enm-eyebrow">ENIVERSE</p><h1>Eniverse Manager</h1><p>Zarządzaj szablonami, formularzami, kalkulatorami i pakietami w jednym miejscu.</p></div><span class="enm-version">' . esc_html( Plugin::VERSION ) . '</span></div><div class="enm-grid">';
        self::card( 'Szablony', 'Biblioteka projektów, import ZIP, miniatury i publikacja demo.', Plugin::has_module( 'templates' ) ? admin_url( self::TEMPLATES ) : '', 'Zarządzaj szablonami', 'dashicons-layout' );
        self::card( 'Formularze i e-maile', 'Przypisania Contact Form 7, integracja API i wyceny PDF.', Plugin::has_module( 'quote_mail' ) ? self::url( self::QUOTE_MAIL ) : '', 'Zarządzaj formularzami', 'dashicons-email-alt' );
        self::card( 'Kalkulatory i Pakiety', 'Zarządzaj kalkulatorami, cenami pakietów, dodatkami i rozliczeniami.', self::url( self::PRICING ), 'Zarządzaj kalkulatorami', 'dashicons-calculator' );
        self::card( 'Informacje i diagnostyka', 'Pliki cenników, ścieżki i niezależne narzędzia do rozpoznawania usterek.', self::url( self::DIAGNOSTICS ), 'Otwórz informacje i diagnostykę', 'dashicons-admin-tools' );
        echo '</div></div>';
    }

    /** Verify an explicit diagnostic request before WordPress sends the admin header. */
    public static function verify_diagnostic_request() {
        if ( isset( $_GET['eniverse_check'] ) ) {
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( esc_html( 'Brak uprawnień.' ), '', array( 'response' => 403 ) );
            }
            check_admin_referer( 'eniverse_quote_api_check' );
        }
    }

    public static function diagnostics() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        echo '<div class="wrap enm-wrap"><div class="enm-heading"><div><p class="enm-eyebrow">ENIVERSE MANAGER</p><h1>Informacje i diagnostyka</h1><p>Informacje o plikach kalkulatorów i pomocnicze narzędzia diagnostyczne. Otwarcie tej strony nie uruchamia testów i nie zmienia ustawień.</p></div></div>';
        \Eniverse\Manager\Pricing\Catalog::render_information();
        echo '<h2>Diagnostyka modułów</h2><div class="enm-grid enm-grid-two">';
        self::card( 'Szablony', 'Sprawdź środowisko PHP, katalog projektów i subdomenę demo.', Plugin::has_module( 'templates' ) ? self::url( 'etm-diagnostics' ) : '', 'Diagnostyka szablonów', 'dashicons-layout' );
        self::card( 'Formularze i e-maile', 'Sprawdź przypisania formularzy, CF7 i konfigurację API. Nie wysyła testowych wiadomości.', Plugin::has_module( 'quote_mail' ) ? wp_nonce_url( add_query_arg( 'eniverse_check', '1', self::url( self::DIAGNOSTICS ) ), 'eniverse_quote_api_check' ) : '', 'Diagnostyka formularzy', 'dashicons-email-alt' );
        echo '</div>';
        if ( Plugin::has_module( 'quote_mail' ) && isset( $_GET['eniverse_check'] ) ) {
            eniverse_quote_api_diagnostics();
        }
        echo '</div>';
    }
}
