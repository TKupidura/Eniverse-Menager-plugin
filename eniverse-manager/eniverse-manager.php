<?php
/**
 * Plugin Name: Eniverse Manager
 * Description: Biblioteka szablonów, formularze, kalkulatory i pakiety Eniverse w jednym panelu.
 * Version: 1.6
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Eniverse Agency
 * Text Domain: eniverse-manager
 */

namespace Eniverse\Manager;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Plugin {
    const VERSION = '1.6';

    /** @var array<string, bool> Modules owned by this plugin for the current request. */
    private static $loaded = array(
        'templates' => false,
        'quote_mail' => false,
    );

    /** Load after standalone plugins so a mistaken overlap cannot redeclare symbols. */
    public static function boot() {
        self::load_templates();
        self::load_quote_mail();

        if ( is_admin() ) {
            require_once __DIR__ . '/admin/admin.php';
            require_once __DIR__ . '/modules/pricing/admin.php';
            \Eniverse\Manager\Pricing\Admin::init();
            Admin::init();
        }
    }

    public static function has_module( $module ) {
        return ! empty( self::$loaded[ $module ] );
    }

    private static function templates_present() {
        foreach ( array( 'Eniverse_Templates_Manager', 'ETM_Static', 'ETM_Demo', 'ETM_Thumbnails', 'ETM_Diagnostics' ) as $class ) {
            if ( class_exists( $class, false ) ) {
                return true;
            }
        }
        return false;
    }

    private static function quote_mail_present() {
        foreach ( array( 'eniverse_quote_mail_components', 'eniverse_quote_pdf_model', 'eniverse_quote_api_settings' ) as $function ) {
            if ( function_exists( $function ) ) {
                return true;
            }
        }
        return false;
    }

    private static function load_templates() {
        if ( self::has_module( 'templates' ) || self::templates_present() ) {
            return;
        }
        require_once __DIR__ . '/modules/templates/templates.php';
        self::$loaded['templates'] = true;
    }

    private static function load_quote_mail() {
        if ( self::has_module( 'quote_mail' ) || self::quote_mail_present() ) {
            return;
        }
        require_once __DIR__ . '/modules/quote-mail/quote-mail.php';
        self::$loaded['quote_mail'] = true;
    }

    /** Reuse the original role capabilities. No import, migration or option reset. */
    public static function activate( $network_wide = false ) {
        if ( $network_wide ) {
            wp_die( esc_html( 'Eniverse Manager obsługuje instalację pojedynczej witryny, nie aktywację sieciową.' ) );
        }
        if ( ( ! self::has_module( 'templates' ) && self::templates_present() ) ||
            ( ! self::has_module( 'quote_mail' ) && self::quote_mail_present() ) ) {
            wp_die( esc_html( 'Przed aktywacją Eniverse Manager wyłącz Eniverse Templates Manager oraz Eniverse Quote Mail. Nie usuwaj ich.' ) );
        }
        self::load_templates();
        \Eniverse_Templates_Manager::activate();
    }
}

add_action( 'plugins_loaded', array( Plugin::class, 'boot' ), 20 );
register_activation_hook( __FILE__, array( Plugin::class, 'activate' ) );
