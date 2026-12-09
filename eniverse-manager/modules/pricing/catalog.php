<?php
/** Registry of calculator screens and their independent pricing sources. */
namespace Eniverse\Manager\Pricing;
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Catalog {
    const DEFAULT_ID = 'websites';

    /** A null editor is a placeholder: no storage access, no edit or download. */
    public static function all() {
        return array(
            'websites' => array(
                'label' => 'Strony internetowe',
                'icon' => 'dashicons-desktop',
                'path' => Storage::RELATIVE_PATH,
                'editor' => Admin::class,
            ),
            'ecommerce' => array(
                'label' => 'E-commerce',
                'icon' => 'dashicons-cart',
                'path' => 'eniverse-calculator/ecommerce/pricing.js',
                'editor' => null,
            ),
        );
    }

    public static function selected_id() {
        $id = isset( $_GET['calculator'] ) && is_string( $_GET['calculator'] ) ? sanitize_key( wp_unslash( $_GET['calculator'] ) ) : self::DEFAULT_ID;
        return array_key_exists( $id, self::all() ) ? $id : self::DEFAULT_ID;
    }

    public static function selected() {
        return self::all()[self::selected_id()];
    }

    public static function render_navigation() {
        $selected = self::selected_id();
        echo '<nav class="enm-calculator-grid" aria-label="Wybór kalkulatora">';
        foreach ( self::all() as $id => $item ) {
            $active = $id === $selected;
            $url = add_query_arg( array( 'page' => Admin::PAGE, 'calculator' => $id ), admin_url( 'admin.php' ) );
            printf(
                '<a class="enm-card enm-calculator-choice%s" href="%s"%s><span class="dashicons %s" aria-hidden="true"></span><span class="enm-calculator-label">%s</span><span class="enm-calculator-status">%s</span></a>',
                $active ? ' is-selected' : '', esc_url( $url ), $active ? ' aria-current="page"' : '', esc_attr( $item['icon'] ), esc_html( $item['label'] ), esc_html( $item['editor'] ? 'Dostępny' : 'W przygotowaniu' )
            );
        }
        echo '</nav>';
    }

    public static function render_information() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        echo '<section class="enm-calculator-info"><h2>Pliki cenników kalkulatorów</h2><div class="enm-calculator-grid">';
        foreach ( self::all() as $item ) {
            echo '<section class="enm-card enm-calculator-file">';
            printf( '<h3>%s</h3><p class="description">%s</p><p><code>wp-content/%s</code></p>', esc_html( $item['label'] ), esc_html( $item['editor'] ? 'Ścieżka pliku' : 'Planowana ścieżka pliku' ), esc_html( $item['path'] ) );
            if ( $item['editor'] ) {
                call_user_func( array( $item['editor'], 'render_file_info' ) );
            } else {
                echo '<p>W przygotowaniu. Plik nie jest jeszcze podłączony.</p><button class="button" type="button" disabled>Pobierz aktualny plik</button>';
            }
            echo '</section>';
        }
        echo '</div></section>';
    }
}
