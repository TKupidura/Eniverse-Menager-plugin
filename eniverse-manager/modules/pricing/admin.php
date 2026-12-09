<?php
/** Admin-only pricing editor. No hooks on calculator requests. */
namespace Eniverse\Manager\Pricing;

use Eniverse\Manager\Plugin;
if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/js-data.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/catalog.php';

final class Admin {
    const PAGE = 'eniverse-pricing';
    const NONCE = 'enm_pricing_edit';

    public static function init() {
        add_action( 'wp_ajax_enm_pricing_save', array( __CLASS__, 'save' ) );
        add_action( 'wp_ajax_enm_pricing_restore', array( __CLASS__, 'restore' ) );
        add_action( 'admin_post_enm_pricing_download', array( __CLASS__, 'download' ) );
    }

    public static function enqueue() {
        if ( ! current_user_can( 'manage_options' ) || Catalog::selected()['editor'] !== self::class ) { return; }
        wp_enqueue_style( 'enm-pricing', plugins_url( 'pricing.css', __FILE__ ), array( 'eniverse-manager-admin' ), Plugin::VERSION );
        wp_enqueue_script( 'enm-pricing', plugins_url( 'pricing.js', __FILE__ ), array(), Plugin::VERSION, true );
    }

    private static function authorize() {
        if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( self::NONCE, 'nonce', false ) ) { wp_send_json_error( array( 'message' => 'Brak uprawnień lub wygasła sesja. Odśwież stronę.' ), 403 ); }
        if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST' ) { wp_send_json_error( array( 'message' => 'Wymagane żądanie POST.' ), 405 ); }
    }
    private static function post( $key ) { return isset( $_POST[$key] ) && is_string( $_POST[$key] ) ? wp_unslash( $_POST[$key] ) : ''; }
    public static function save() {
        self::authorize();
        try {
            $json = self::post( 'data' );
            if ( strlen( $json ) > JsData::MAX_BYTES ) { throw new \RuntimeException( 'Zbyt duży cennik.' ); }
            $data = json_decode( $json, false, 32 );
            if ( json_last_error() !== JSON_ERROR_NONE ) { throw new \RuntimeException( 'Niepoprawne dane formularza.' ); }
            $saved = Storage::save( $data, self::post( 'hash' ) );
            wp_send_json_success( array( 'message' => $saved ? 'Zapisano pricing.js i utworzono kopię poprzedniej wersji.' : 'Brak zmian w cenniku.' ) );
        } catch ( \RuntimeException $error ) { wp_send_json_error( array( 'message' => $error->getMessage() ), 400 ); }
    }
    public static function restore() {
        self::authorize();
        try {
            $changed = Storage::restore( self::post( 'id' ), self::post( 'hash' ) );
            wp_send_json_success( array( 'message' => $changed ? 'Przywrócono cennik. Poprzedni plik został zachowany w historii.' : 'Wybrana wersja jest już aktywna.' ) );
        } catch ( \RuntimeException $error ) { wp_send_json_error( array( 'message' => $error->getMessage() ), 400 ); }
    }
    public static function download() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Brak uprawnień.', '', array( 'response' => 403 ) ); }
        check_admin_referer( self::NONCE );
        $id = isset( $_GET['id'] ) && is_string( $_GET['id'] ) ? sanitize_key( wp_unslash( $_GET['id'] ) ) : '';
        try { $source = $id === 'current' ? Storage::read()['source'] : Storage::backup( $id ); }
        catch ( \RuntimeException $error ) { wp_die( esc_html( $error->getMessage() ), '', array( 'response' => 404 ) ); }
        nocache_headers();
        header( 'Content-Type: application/octet-stream' );
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Disposition: attachment; filename="pricing.js"' );
        echo $source; // Raw exact bytes, explicitly downloaded as a file, not rendered as HTML.
        exit;
    }
    private static function download_url( $id ) { return wp_nonce_url( add_query_arg( array( 'action' => 'enm_pricing_download', 'id' => $id ), admin_url( 'admin-post.php' ) ), self::NONCE ); }

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        $selected = Catalog::selected();
        ?>
        <div class="wrap enm-wrap enm-pricing">
          <div class="enm-heading"><div><p class="enm-eyebrow">ENIVERSE MANAGER</p><h1>Kalkulatory i Pakiety</h1><p>Wybierz kalkulator, którym chcesz zarządzać.</p></div><span class="enm-version"><?php echo esc_html( Plugin::VERSION ); ?></span></div>
          <?php Catalog::render_navigation(); ?>
          <?php if ( $selected['editor'] ) : ?>
            <?php call_user_func( array( $selected['editor'], 'render_editor' ) ); ?>
          <?php else : ?>
            <section class="enm-card enm-calculator-placeholder"><h2><?php echo esc_html( $selected['label'] ); ?></h2><p>Ten kalkulator jest w przygotowaniu. Edycja pakietów i cen będzie dostępna po podłączeniu jego własnego pliku pricing.js oraz dedykowanego edytora.</p></section>
          <?php endif; ?>
        </div>
        <?php
    }

    /** Read-only file information; do not prune history or modify prices. */
    public static function render_file_info() {
        $current = null; $error = '';
        try { $current = Storage::read(); }
        catch ( \RuntimeException $e ) { $error = $e->getMessage(); }
        ?>
        <p><?php echo esc_html( $current ? 'Plik dostępny do pobrania. Jedno aktywne źródło cen.' : $error ); ?></p>
        <?php if ( $current ) : ?><a class="button button-secondary" href="<?php echo esc_url( self::download_url( 'current' ) ); ?>">Pobierz aktualny plik</a><?php endif; ?>
        <?php
    }

    public static function render_editor() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        $current = null; $data = null; $error = ''; $writable = false;
        $history_trimmed = Storage::prune_history();
        try {
            $current = Storage::read();
            $writable = is_writable( Storage::path() ) && is_writable( dirname( Storage::path() ) );
            $data = ( new JsData( $current['source'] ) )->data();
            // An invalid existing file stays untouched; use FTP or a verified backup to recover.
            Validation::check( $data );
        } catch ( \RuntimeException $e ) { $data = null; $error = $e->getMessage(); }
        ?>
          <p class="description">Wszystkie kwoty w PLN netto.</p>
          <?php if ( $error ) : ?><div class="notice notice-warning inline"><p><?php echo esc_html( $error ); ?></p></div><?php endif; ?>
          <?php if ( $current && ! $writable ) : ?><div class="notice notice-warning inline"><p>Plik lub jego katalog nie ma uprawnień zapisu. Możesz przeglądać cennik, ale zapis jest niedostępny.</p></div><?php endif; ?>
          <div id="enm-price-message" role="status" aria-live="polite" hidden></div>
          <?php if ( $data ) : ?><div id="enm-price-app"><noscript>Włącz JavaScript, aby edytować cennik.</noscript></div><?php endif; ?>
          <section class="enm-card enm-pricing-history"><h2>Kopie zapasowe cennika</h2><p>Maksymalnie 3 poprzednie kopie. Kopia 1 jest najnowsza. Kopia powstaje przy rzeczywistej zmianie pliku, również podczas przywracania.</p>
          <?php if ( ! $history_trimmed ) : ?><p class="description">Starsze kopie zostaną usunięte przy kolejnym udanym zapisie lub otwarciu panelu, gdy blokada będzie dostępna.</p><?php endif; ?>
          <?php $history = Storage::history(); if ( ! $history ) : ?><p>Brak kopii zapasowych.</p><?php else : ?><table class="widefat striped"><thead><tr><th>Data zapisu</th><th>Kopia</th><th>Operacje</th></tr></thead><tbody>
          <?php foreach ( $history as $index => $item ) : ?><tr><td><?php echo esc_html( wp_date( 'd.m.Y H:i:s', strtotime( $item['date'] ) ) ); ?></td><td><?php echo esc_html( 'Kopia ' . ( $index + 1 ) ); ?></td><td><a class="button" href="<?php echo esc_url( self::download_url( $item['id'] ) ); ?>">Pobierz</a> <button type="button" class="button enm-restore" data-id="<?php echo esc_attr( $item['id'] ); ?>" <?php disabled( ! $writable ); ?>>Przywróć</button></td></tr><?php endforeach; ?>
          </tbody></table><?php endif; ?></section>
        <script type="application/json" id="enm-price-config"><?php echo wp_json_encode( array( 'data' => $data, 'hash' => $current['hash'] ?? '', 'writable' => $writable, 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( self::NONCE ) ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></script>
        <?php
    }
}
