<?php
/** Eniverse Templates Manager 2.2.0 — templates module. */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/demo.php';
require_once __DIR__ . '/static.php';
ETM_Static::init();
require_once __DIR__ . '/diagnostics.php';
ETM_Diagnostics::init();
require_once __DIR__ . '/thumbnails.php';
ETM_Thumbnails::init();

final class Eniverse_Templates_Manager {
    const TYPE = 'eniverse_template';
    const VERSION = '2.2.0';

    public static function init() {
        add_action( 'init', array( __CLASS__, 'register_type' ) );
        add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
        add_action( 'save_post_' . self::TYPE, array( __CLASS__, 'save_meta' ) );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin' ) );
        add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
        add_action('admin_footer', [__CLASS__,'thumb_form']);
        add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
        add_filter( 'manage_' . self::TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
        add_action( 'manage_' . self::TYPE . '_posts_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );
        add_action( 'rest_api_init', array( 'ETM_Demo', 'register' ) );
        add_action( 'before_delete_post', array( __CLASS__, 'cleanup' ) );
        add_action( 'wp_ajax_etm_reorder', array( __CLASS__, 'reorder' ) );
        add_action( 'pre_get_posts', array( __CLASS__, 'filter_admin_list' ) );
        add_action('admin_init',[__CLASS__,'upgrade_order']);
        add_action('transition_post_status',[__CLASS__,'order_transition'],30,3);
        add_action('deleted_post',[__CLASS__,'order_deleted'],10,2);
        add_action('quick_edit_custom_box',[__CLASS__,'quick_edit'],10,2);
        add_action('save_post_'.self::TYPE,[__CLASS__,'save_quick'],20);

    }

    public static function activate() {
        self::register_type();
        $role = get_role( 'administrator' );
        if ( ! $role ) {
            return;
        }
        $caps = array(
            'edit_eniverse_template', 'read_eniverse_template', 'delete_eniverse_template',
            'edit_eniverse_templates', 'edit_others_eniverse_templates',
            'publish_eniverse_templates', 'read_private_eniverse_templates',
            'delete_eniverse_templates', 'delete_private_eniverse_templates',
            'delete_published_eniverse_templates', 'delete_others_eniverse_templates',
            'edit_private_eniverse_templates', 'edit_published_eniverse_templates',
            'create_eniverse_templates',
        );
        foreach ( $caps as $cap ) {
            $role->add_cap( $cap );
        }
    }

    public static function register_type() {
        register_post_type( self::TYPE, array(
            'labels' => array(
                'name' => 'Szablony Eniverse',
                'singular_name' => 'Szablon Eniverse',
                'menu_name' => 'Szablony',
                'add_new_item' => 'Dodaj nowy szablon',
                'edit_item' => 'Edytuj szablon',
                'new_item' => 'Nowy szablon',
                'all_items' => 'Szablony',
                'search_items' => 'Szukaj szablonów',
                'not_found' => 'Nie znaleziono szablonów',
            ),
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => 'eniverse-manager',
            'show_in_rest' => false,
            'exclude_from_search' => true,
            'publicly_queryable' => false,
            'menu_icon' => 'dashicons-layout',
            'menu_position' => 26,
            'supports' => array( 'title' ),
            'capability_type' => array( 'eniverse_template', 'eniverse_templates' ),
            'map_meta_cap' => true,
        ) );
    }

    public static function add_meta_box() {
        add_meta_box(
            'etm-details',
            'Informacje i pliki szablonu',
            array( __CLASS__, 'render_meta_box' ),
            self::TYPE,
            'normal',
            'high'
        );
    }

    private static function meta( $post_id, $key, $default = '' ) {
        $value = get_post_meta( $post_id, '_etm_' . $key, true );
        return '' === $value ? $default : $value;
    }

    public static function render_meta_box( $post ) {
        wp_nonce_field( 'etm_save_template', 'etm_nonce' );
        $thumb_id = absint( self::meta( $post->ID, 'thumbnail_id' ) );
        $zip_id   = absint( self::meta( $post->ID, 'zip_id' ) );
        $image    = $thumb_id ? wp_get_attachment_image_url( $thumb_id, 'full' ) : '';
        $pending_zip = absint(self::meta($post->ID,'pending_zip_id'));
        $selected_zip = $pending_zip ?: $zip_id;
        $zip_path = $selected_zip ? get_attached_file($selected_zip) : '';
        $active_zip_path = $zip_id ? get_attached_file($zip_id) : '';

        $active   = get_post_meta( $post->ID, '_etm_active', true );
        $active   = '' === $active ? '1' : $active;
        $demo = get_post_meta($post->ID,'_etm_demo',true);
        $public = get_post_meta($post->ID,'_etm_public_demo',true);
        $public = $public === '' ? $active : $public;
        ?>
        <div class="etm-fields">
            <p class="etm-help">Wybierz ZIP i zapisz szablon. Nowe projekty i wymiany ZIP korzystają z publikacji statycznej z krótkim URL. Diagnostyka jest opcjonalna. REST służy wyłącznie starszym projektom.</p>
            <p><label for="etm_industry"><strong>Branża</strong></label>
                <input id="etm_industry" name="etm_industry" type="text" maxlength="100" value="<?php echo esc_attr( self::meta( $post->ID, 'industry' ) ); ?>" placeholder="np. Fotografia, Beauty, Elektryk" /></p>
            <p><label for="etm_description"><strong>Krótki opis</strong></label>
                <textarea id="etm_description" name="etm_description" rows="3" maxlength="500" placeholder="Co wyróżnia ten szablon?"><?php echo esc_textarea( self::meta( $post->ID, 'description' ) ); ?></textarea></p>
            <p><strong>Adres podglądu</strong><br /><?php $url = self::meta($post->ID,'preview_url'); if ($url) : ?><a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($url); ?></a><?php else : ?>Powstanie po poprawnym imporcie ZIP.<?php endif; ?><small>Stały adres projektu. Otwórz podgląd, aby sprawdzić działanie w przeglądarce. Dostęp zależy od publikacji i ustawienia publicznego demo. Projekty REST zachowują dotychczasowe zasady do czasu migracji.</small></p>
            <p><label for="etm_static_slug"><strong>Indywidualny adres demo (slug)</strong></label><span>https://szablony.eniverse.pl/</span><input id="etm_static_slug" name="etm_static_slug" type="text" maxlength="80" value="<?php echo esc_attr(ETM_Static::is_static($demo)?$demo['slug']:self::meta($post->ID,'static_slug')); ?>" placeholder="automatycznie z nazwy szablonu" /><small>Zmiana nazwy szablonu nie zmienia adresu. Zmiana slugu istniejącego demo zmienia jego URL — stary link nie będzie działał. Możesz zmienić slug i ZIP podczas jednego zapisu.</small></p>
            <div class="etm-media-row">
                <div><label><strong>Miniatura (generowana automatycznie)</strong></label>
                    <div class="etm-thumb"><?php if ($image) : ?><img src="<?php echo esc_url($image); ?>" alt="Miniatura szablonu" /><?php else : ?>Brak miniatury<?php endif; ?></div>
                    <small><?php echo esc_html(self::meta($post->ID,'thumb_status','Po publikacji demo i zapisaniu klucza API.')); ?></small>
                    <?php if ($zip_id && $post->post_status==='publish') : ?>
                    <button type="submit" class="button" form="etm-refresh-external">Odśwież miniaturę</button>
                    <small>Odświeżenie zużywa jedno wywołanie API. Najpierw zapisz zmiany.</small>
                    <?php endif; ?>
                </div>
                <div><label><strong>Archiwum projektu (ZIP)</strong></label>
                    <input type="hidden" name="etm_zip_id" id="etm_zip_id" value="<?php echo esc_attr( $selected_zip ); ?>" />
                    <div id="etm_zip_filename" class="etm-zip-label"><?php echo esc_html( $zip_path ? basename( $zip_path ) : 'Brak pliku ZIP' ); ?></div>
                    <button type="button" class="button etm-select" data-etm-media="zip" data-etm-target="etm_zip_id">Wybierz / wgraj ZIP</button>
                    <?php if($pending_zip): ?>
                    <p><strong>ZIP oczekuje na import.</strong> Dotychczasowe demo: <?php echo esc_html($active_zip_path?basename($active_zip_path):'brak'); ?>. Po usunięciu przyczyny błędu kliknij Aktualizuj.</p>
                    <button type="button" class="button etm-cancel-pending" data-id="<?php echo esc_attr($zip_id); ?>" data-filename="<?php echo esc_attr($active_zip_path?basename($active_zip_path):''); ?>">Anuluj oczekujący import</button>
                    <?php else: ?><button type="button" class="button etm-clear" data-etm-target="etm_zip_id">Usuń</button><?php endif; ?>
                    <?php $static_error=get_post_meta($post->ID,'_etm_static_error',true); if($static_error): ?><p class="notice notice-error inline" style="padding:8px"><strong>Ostatni błąd importu:</strong> <?php echo esc_html($static_error); ?> <a href="<?php echo esc_url(admin_url('admin.php?page=etm-diagnostics')); ?>" target="_blank" rel="noopener">Diagnostyka (opcjonalna)</a></p><?php endif; ?>
                    <small>HTML/CSS/JS, grafiki i fonty. ZIP do 40 MB. Nie dołączaj PHP. Archiwum pozostaje w Bibliotece mediów.</small>
                </div>
            </div>
            <input type="hidden" name="etm_order_default" value="<?php echo esc_attr(self::meta($post->ID,'sort_order',self::next_order())); ?>" />
            <input type="hidden" name="etm_order_new" value="<?php echo metadata_exists('post',$post->ID,'_etm_sort_order')?'0':'1'; ?>" />
            <p><label for="etm_sort_order"><strong>Kolejność wyświetlania</strong></label>
                <input id="etm_sort_order" name="etm_sort_order" type="number" min="1" value="<?php echo esc_attr( self::meta( $post->ID, 'sort_order', self::next_order() ) ); ?>" /></p>
            <p><label class="etm-checkbox"><input name="etm_active" type="checkbox" value="1" <?php checked( $active, '1' ); ?> /> <strong>Widoczny w katalogu</strong></label></p>
            <p><label class="etm-checkbox"><input name="etm_public_demo" type="checkbox" value="1" <?php checked($public,'1'); ?> /> <strong>Publiczny adres demo aktywny</strong></label><small>Dotyczy projektów statycznych 2.2. Szkic i kosz blokują nowe żądania do demo. Wcześniej pobranych zasobów nie można odwołać z pamięci przeglądarki.</small></p>
            <p><strong>Mechanizm:</strong> <?php echo ETM_Static::is_static($demo)?'Statyczny 2.2':(ETM_Demo::is_legacy($demo)?'REST (dotychczasowy)':'Statyczny 2.2 — oczekuje na import'); ?><?php if(ETM_Static::is_static($demo)): ?> — <?php echo ETM_Static::public_ready($post->ID,$demo)?'publiczny':'niepubliczny'; ?><?php endif; ?></p>
            <p class="etm-help">API wspólnej biblioteki: <code><?php echo esc_html(rest_url('eniverse/v1/templates')); ?></code></p>

        </div>
        <?php
    }

    public static function thumb_form() {
        $screen=get_current_screen(); global $post;
        if (!$screen || $screen->post_type!==self::TYPE || $screen->base!=='post' || !$post || !current_user_can('manage_options')) return;
        echo '<form id="etm-refresh-external" method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="etm_thumb_refresh"><input type="hidden" name="id" value="'.esc_attr($post->ID).'">'; wp_nonce_field('etm_thumb_refresh_'.$post->ID); echo '</form>';
    }

    public static function enqueue_admin( $hook ) {
        $screen = get_current_screen();
        if ( ! $screen || self::TYPE !== $screen->post_type || ! in_array( $hook, array( 'post.php', 'post-new.php', 'edit.php' ), true ) ) {
            return;
        }
        wp_enqueue_media();
        if ('edit.php' === $hook) {
            wp_enqueue_script('jquery-ui-sortable');
        }
        wp_enqueue_script( 'etm-admin', plugins_url( 'assets/admin.js', __FILE__ ), array( 'jquery', 'media-views', 'jquery-ui-sortable' ), self::VERSION, true );
        wp_localize_script('etm-admin','etmAdmin',array('nonce'=>wp_create_nonce('etm_reorder'),'list'=>('edit.php'===$hook && empty($_GET['s']) && empty($_GET['post_status']) && empty($_GET['orderby']) && empty($_GET['m']) && empty($_GET['paged']))));
        wp_enqueue_style( 'etm-admin', plugins_url( 'assets/admin.css', __FILE__ ), array(), self::VERSION );
    }

    public static function save_meta( $post_id ) {
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }
        if ( wp_is_post_revision( $post_id ) || ! isset( $_POST['etm_nonce'] ) || ! is_string($_POST['etm_nonce']) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['etm_nonce'] ) ), 'etm_save_template' ) ) {
            return;
        }
        if ( ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $data = wp_unslash( $_POST );
        update_post_meta( $post_id, '_etm_industry', sanitize_text_field( $data['etm_industry'] ?? '' ) );
        update_post_meta( $post_id, '_etm_description', sanitize_textarea_field( $data['etm_description'] ?? '' ) );
        if(isset($data['etm_sort_order']) && (empty($data['etm_order_new']) || (isset($data['etm_order_default']) && absint($data['etm_sort_order'])!==absint($data['etm_order_default'])))) self::move_order($post_id,absint($data['etm_sort_order']));
        elseif(!metadata_exists('post',$post_id,'_etm_sort_order')) self::move_order($post_id,self::next_order());
        update_post_meta( $post_id, '_etm_active', isset( $data['etm_active'] ) ? '1' : '0' );

        if(!isset($data['etm_zip_id'])||!is_scalar($data['etm_zip_id'])){self::static_notice($post_id,'Brak poprawnego pola archiwum. Nie zmieniono plików projektu.');return;}
        $zip = absint($data['etm_zip_id']);
        $old = get_post_meta($post_id,'_etm_demo',true);
        $old_zip = absint(get_post_meta($post_id,'_etm_zip_id',true));
        $zip_hash=$zip?ETM_Static::archive_hash($zip):'';
        // Metadata-only edits must not depend on the continued availability of the original ZIP.
        $needs_import=$zip&&($zip!==$old_zip||!is_array($old)||empty($old['token'])||(ETM_Static::is_static($old)&&$zip_hash!==''&&($zip_hash!==($old['zip_hash']??'')||!ETM_Static::has_files($post_id,$old))));
        update_post_meta($post_id,'_etm_public_demo',isset($data['etm_public_demo'])?'1':'0');
        // Hide immediately even if an attempted replacement later fails.
        if (ETM_Static::is_static($old) && (!ETM_Static::public_requested($post_id) || get_post_status($post_id)!=='publish')) {
            $sync=ETM_Static::sync($post_id);
            if(is_wp_error($sync)){self::static_notice($post_id,$sync->get_error_message());return;}
        }
        if($needs_import) {
            $path=get_attached_file($zip);
            if(get_post_type($zip)==='attachment' && current_user_can('edit_post',$zip) && $path && strtolower(pathinfo($path,PATHINFO_EXTENSION))==='zip' && $zip_hash) update_post_meta($post_id,'_etm_pending_zip_id',$zip);
            else { self::static_notice($post_id,'Wybierz dostępny ZIP do 40 MB.'); return; }
        } else { delete_post_meta($post_id,'_etm_pending_zip_id'); }
        if(isset($data['etm_static_slug'])&&!ETM_Static::is_static($old)){ $slug_result=ETM_Static::set_slug_preference($post_id,$data['etm_static_slug']);if(is_wp_error($slug_result)){self::static_notice($post_id,$slug_result->get_error_message());return;} }
        if (!$zip) {
            if ($old_zip || is_array($old)) {
                if (ETM_Static::is_static($old)) {
                    $removed=ETM_Static::remove($post_id,$old);
                    if(is_wp_error($removed)){self::static_notice($post_id,$removed->get_error_message());return;}
                } elseif(is_array($old)) ETM_Demo::remove($post_id,$old['token']??'');
                // Explicit removal clears rollback as well; original media attachment remains.
                $legacy=get_post_meta($post_id,'_etm_legacy_demo',true);
                if(is_array($legacy)) ETM_Demo::remove($post_id,$legacy['demo']['token']??'');
                foreach(['_etm_zip_id','_etm_demo','_etm_preview_url','_etm_legacy_demo'] as $key)delete_post_meta($post_id,$key);
            }
        } elseif ($needs_import) {
            $new_slug=ETM_Static::is_static($old)&&isset($data['etm_static_slug'])?$data['etm_static_slug']:null;
            $result=ETM_Static::install($post_id,$zip,false,$new_slug);
            if(is_wp_error($result)){self::static_notice($post_id,$result->get_error_message());return;}
            delete_post_meta($post_id,'_etm_pending_zip_id');
        } elseif(ETM_Static::is_static($old)) {
            $sync=ETM_Static::sync($post_id);
            if(is_wp_error($sync)){self::static_notice($post_id,$sync->get_error_message());return;}
        }
        if(!$needs_import&&isset($data['etm_static_slug']) && ETM_Static::is_static($old) && $zip && $data['etm_static_slug']!==($old['slug']??'')){
            $result=ETM_Static::rename_slug($post_id,$data['etm_static_slug']);
            if(is_wp_error($result)){self::static_notice($post_id,$result->get_error_message());return;}
        }
        delete_post_meta($post_id,'_etm_static_error');
        delete_post_meta($post_id,'_etm_quick_error');
        ETM_Thumbnails::queue($post_id);
    }
    private static function static_notice($id,$message){
        update_post_meta($id,'_etm_static_error',$message);
        set_transient('etm_notice_'.get_current_user_id(),$message,90);
    }
    public static function cleanup($id) {
        if (get_post_type($id)!==self::TYPE) return;
        $d=get_post_meta($id,'_etm_demo',true);
        if(ETM_Static::is_static($d)){
            $r=ETM_Static::remove($id,$d);
            if(is_wp_error($r))wp_die(esc_html($r->get_error_message().' Nie usunięto wpisu.'));
        }elseif(is_array($d)) ETM_Demo::remove($id,$d['token']??'');
        $legacy=get_post_meta($id,'_etm_legacy_demo',true);
        if(is_array($legacy))ETM_Demo::remove($id,$legacy['demo']['token']??'');
        ETM_Thumbnails::cleanup($id);
    }

    public static function notice() {
        $screen = get_current_screen();
        if ( ! $screen || self::TYPE !== $screen->post_type ) {
            return;
        }
        ETM_Thumbnails::notice();
        $key = 'etm_notice_' . get_current_user_id();
        $msg = get_transient( $key );
        if ( $msg ) {
            delete_transient( $key );
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $msg ) . ' Sprawdź status importu w edycji szablonu.</p></div>';
        }
    }

    public static function register_rest() {
        register_rest_route( 'eniverse/v1', '/templates', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array( __CLASS__, 'get_public_templates' ),
            'permission_callback' => '__return_true',
        ) );
    }

    /** Wspólna lista; dotychczasowy adres API pozostaje bez zmian. */
    public static function get_public_templates( $request = null ) {
        $query = new WP_Query( array(
            'post_type' => self::TYPE,
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'no_found_rows' => true,
            'orderby' => array( 'menu_order' => 'ASC', 'date' => 'DESC' ),
            'meta_query' => array(
                'relation' => 'AND',
                array( 'key' => '_etm_active', 'value' => '1', 'compare' => '=' ),
            ),
        ) );
        $items = array();
        foreach ( $query->posts as $post ) {
            $thumb_id = absint( get_post_meta( $post->ID, '_etm_thumbnail_id', true ) );
            $demo=get_post_meta($post->ID,'_etm_demo',true);
            if (ETM_Static::is_static($demo) && !ETM_Static::public_ready($post->ID,$demo)) continue;
            $url=ETM_Demo::url($post->ID,$demo);
            if(!$url&&!is_array($demo))$url=(string)get_post_meta($post->ID,'_etm_preview_url',true);
            if (!$url) continue;
            $items[] = array(
                'id' => 'wp-' . (int) $post->ID,
                'name' => get_the_title( $post->ID ),
                'type' => (string) get_post_meta( $post->ID, '_etm_industry', true ),
                'details' => (string) get_post_meta( $post->ID, '_etm_description', true ),
                'thumbnail_url' => $thumb_id ? ( wp_get_attachment_image_url( $thumb_id, 'large' ) ?: '' ) : '',
                'preview_url' => $url,
                'embedded' => is_array($demo),
                'order' => absint( self::meta($post->ID,'sort_order','0') ),
                'technology' => 'html-css-js',
            );
        }
        usort( $items, static function ( $a, $b ) {
            $diff = $a['order'] <=> $b['order'];
            return 0 !== $diff ? $diff : strcmp( $a['name'], $b['name'] );
        } );
        $items=array_slice($items,0,100);
        $response = rest_ensure_response( array( 'templates' => $items, 'count' => count( $items ), 'managed' => true ) );
        $response->header( 'Cache-Control', 'no-store' );
        return $response;
    }

    private static function order_ids() {
        $ids=array_map('intval',get_posts(['post_type'=>self::TYPE,'post_status'=>['publish','draft','pending','private','future'],'numberposts'=>-1,'fields'=>'ids','orderby'=>'ID','order'=>'ASC']));
        $ranks=[];$names=[];
        foreach($ids as $id){$v=get_post_meta($id,'_etm_sort_order',true);$ranks[$id]=$v===''||(int)$v<1?PHP_INT_MAX:(int)$v;$names[$id]=get_the_title($id);}
        usort($ids,static function($a,$b)use($ranks,$names){return ($ranks[$a]<=>$ranks[$b])?:strcasecmp($names[$a],$names[$b])?:($a<=>$b);});
        return $ids;
    }
    private static function write_order($ids){foreach(array_values($ids) as $i=>$id)update_post_meta($id,'_etm_sort_order',$i+1);}
    public static function next_order(){return count(self::order_ids())+1;}
    public static function upgrade_order(){
        if(!current_user_can('manage_options')||get_option('etm_order_schema')==='2.1.0')return;
        self::write_order(self::order_ids());update_option('etm_order_schema','2.1.0',false);
    }
    private static function move_order($id,$position){
        $ids=self::order_ids();$id=(int)$id;if(!in_array($id,$ids,true))return;
        $ids=array_values(array_diff($ids,[$id]));$position=max(1,min(count($ids)+1,(int)$position));
        array_splice($ids,$position-1,0,[$id]);self::write_order($ids);
    }
    public static function order_transition($new,$old,$post){
        if($post->post_type!==self::TYPE||$new===$old)return;
        $statuses=['publish','draft','pending','private','future'];
        if(in_array($new,$statuses,true)&&!in_array($old,$statuses,true))self::move_order($post->ID,count(self::order_ids()));
        elseif(!in_array($new,$statuses,true)&&in_array($old,$statuses,true))self::write_order(self::order_ids());
    }
    public static function order_deleted($id,$post){if($post&&$post->post_type===self::TYPE)self::write_order(self::order_ids());}
    public static function quick_edit($column,$type){
        if($type!==self::TYPE||$column!=='etm_slug'||!current_user_can('manage_options'))return;
        wp_nonce_field('etm_quick_edit','etm_quick_nonce');
        echo '<fieldset class="inline-edit-col-right"><div class="inline-edit-col"><label><span class="title">Slug demo</span><span class="input-text-wrap"><input type="text" name="etm_quick_slug" maxlength="80"></span></label><p class="description">https://szablony.eniverse.pl/ — stary adres przestanie działać.</p><label><span class="title">Kolejność</span><span class="input-text-wrap"><input type="number" min="1" name="etm_quick_order"></span></label><label class="alignleft"><input type="checkbox" name="etm_quick_active" value="1"> Widoczny w katalogu</label></div></fieldset>';
    }
    public static function save_quick($id){
        if(!isset($_POST['etm_quick_nonce'])||!is_string($_POST['etm_quick_nonce'])||!wp_verify_nonce(wp_unslash($_POST['etm_quick_nonce']),'etm_quick_edit')||!current_user_can('manage_options')||!current_user_can('edit_post',$id)||wp_is_post_revision($id)||(defined('DOING_AUTOSAVE')&&DOING_AUTOSAVE))return;
        if(!isset($_POST['etm_quick_slug'])||!is_string($_POST['etm_quick_slug']))return;
        $slug=trim(wp_unslash($_POST['etm_quick_slug']));$d=get_post_meta($id,'_etm_demo',true);
        $current=ETM_Static::is_static($d)?$d['slug']:self::meta($id,'static_slug');
        delete_post_meta($id,'_etm_quick_error');
        if($slug!==$current){
            $r=ETM_Static::is_static($d)?ETM_Static::rename_slug($id,$slug):ETM_Static::set_slug_preference($id,$slug);
            if(is_wp_error($r)){update_post_meta($id,'_etm_quick_error',$r->get_error_message());self::static_notice($id,$r->get_error_message());return;}
        }
        if(isset($_POST['etm_quick_order']))self::move_order($id,absint($_POST['etm_quick_order']));
        update_post_meta($id,'_etm_active',isset($_POST['etm_quick_active'])?'1':'0');
    }

    public static function filter_admin_list($query) {
        if (!is_admin() || !$query->is_main_query() || self::TYPE!==$query->get('post_type') || !empty($_GET['orderby'])) return;
        $query->set('meta_query',array('relation'=>'OR','etm_order'=>array('key'=>'_etm_sort_order','compare'=>'EXISTS','type'=>'NUMERIC'),array('key'=>'_etm_sort_order','compare'=>'NOT EXISTS')));
        $query->set('orderby',array('etm_order'=>'ASC','title'=>'ASC','ID'=>'ASC'));
    }
    public static function reorder() {
        check_ajax_referer('etm_reorder','nonce');
        if (!current_user_can('manage_options')) wp_send_json_error('Brak uprawnień.',403);
        $ids=array_values(array_unique(array_map('absint',(array)($_POST['ids']??array()))));
        $all=get_posts(array('post_type'=>self::TYPE,'post_status'=>array('publish','draft','pending','private','future'),'numberposts'=>-1,'fields'=>'ids'));
        $a=$ids;$b=array_map('intval',$all);sort($a);sort($b);
        if ($a!==$b) wp_send_json_error('Wyświetl wszystkie szablony na jednej stronie (Opcje ekranu).',400);
        foreach ($ids as $i=>$id) update_post_meta($id,'_etm_sort_order',$i+1);
        wp_send_json_success();
    }

    public static function columns( $columns ) {
        $out = array();
        foreach ( $columns as $key => $label ) {
            $out[ $key ] = $label;
            if ( 'title' === $key ) {
                $out['etm_order'] = 'Kolejność';
                $out['etm_slug'] = 'Slug';
                $out['etm_industry'] = 'Branża';
                $out['etm_visible'] = 'Widoczny';
                $out['etm_preview'] = 'Podgląd';
            }
        }
        return $out;
    }

    public static function column_content( $column, $post_id ) {
        if ( 'etm_order' === $column ) {
            echo '<span class="etm-drag dashicons dashicons-menu" title="Przeciągnij"></span> ' . esc_html(self::meta($post_id,'sort_order','0'));
        } elseif ('etm_slug' === $column) {
            $d=get_post_meta($post_id,'_etm_demo',true);
            $slug=ETM_Static::is_static($d)?$d['slug']:self::meta($post_id,'static_slug');
            echo '<span class="etm-slug-value" data-slug="'.esc_attr($slug).'" data-order="'.esc_attr(self::meta($post_id,'sort_order','0')).'" data-active="'.esc_attr(self::meta($post_id,'active','1')).'">'.esc_html($slug?:'—').'</span>';
            $err=get_post_meta($post_id,'_etm_quick_error',true);
            if($err)echo '<p class="etm-quick-error" style="color:#b32d2e">'.esc_html($err).'</p>';
        } elseif ( 'etm_industry' === $column ) {
            echo esc_html( get_post_meta( $post_id, '_etm_industry', true ) ?: '—' );
        } elseif ( 'etm_visible' === $column ) {
            $d=get_post_meta($post_id,'_etm_demo',true);
            echo 'publish' === get_post_status($post_id) && '1' === get_post_meta($post_id,'_etm_active',true) && (ETM_Static::is_static($d)?ETM_Static::public_ready($post_id,$d):(ETM_Demo::is_legacy($d)||(!is_array($d)&&get_post_meta($post_id,'_etm_preview_url',true)))) ? 'Tak' : 'Nie';
        } elseif ( 'etm_preview' === $column ) {
            $demo=get_post_meta($post_id,'_etm_demo',true);
            $url=ETM_Static::is_static($demo)?(ETM_Static::public_ready($post_id,$demo)?ETM_Static::url($post_id,$demo):''):(ETM_Demo::is_legacy($demo)&&get_post_status($post_id)==='publish'&&get_post_meta($post_id,'_etm_active',true)==='1'?ETM_Demo::url($post_id,$demo):'');
            if(!$url&&!is_array($demo)&&get_post_status($post_id)==='publish'&&get_post_meta($post_id,'_etm_active',true)==='1')$url=(string)get_post_meta($post_id,'_etm_preview_url',true);
            echo $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">Otwórz podgląd ↗</a>' : '—';
        }
    }
}

Eniverse_Templates_Manager::init();
