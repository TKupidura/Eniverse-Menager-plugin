<?php
if (!defined('ABSPATH')) exit;
final class ETM_Thumbnails {
    const OPTION = 'etm_screenshotone_key';
    const HOOK = 'etm_generate_thumbnail';
    public static function init() {
        add_action('admin_menu',[__CLASS__,'menu']);
        add_action('admin_post_etm_thumb_settings',[__CLASS__,'settings']);
        add_action('admin_post_etm_thumb_refresh',[__CLASS__,'refresh']);
        add_action('admin_post_etm_thumb_bulk',[__CLASS__,'bulk']);
        add_action('admin_post_etm_thumb_test',[__CLASS__,'test']);
        add_action(self::HOOK,[__CLASS__,'generate'],10,2);
    }
    private static function key() { return (string)get_option(self::OPTION,''); }
    private static function page_url() { return admin_url('admin.php?page=etm-thumbnails'); }
    public static function menu() { add_submenu_page('admin.php','Ustawienia miniatur','Ustawienia miniatur','manage_options','etm-thumbnails',[__CLASS__,'page']); }
    private static function guard($action) { if (!current_user_can('manage_options')) wp_die('Brak uprawnień.',403); check_admin_referer($action); }
    private static function finish($message,$url=null) { set_transient('etm_thumb_notice_'.get_current_user_id(),$message,120); wp_safe_redirect($url?:self::page_url()); exit; }
    public static function notice() { $k='etm_thumb_notice_'.get_current_user_id(); $m=get_transient($k); if ($m) { delete_transient($k); echo '<div class="notice notice-info is-dismissible"><p>'.esc_html($m).'</p></div>'; } }
    public static function page() {
        if (!current_user_can('manage_options')) return;
        self::notice(); ?>
        <div class="wrap"><h1>Eniverse — Ustawienia miniatur</h1><p>ScreenshotOne tworzy zrzut publicznego demo. Miniatura jest zapisywana lokalnie jako WebP (720 × 450 px). Klucz nie jest udostępniany przez REST API.</p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="etm_thumb_settings"><?php wp_nonce_field('etm_thumb_settings'); ?>
        <table class="form-table"><tr><th><label for="etm_api_key">ScreenshotOne Access key</label></th><td><input id="etm_api_key" name="key" type="password" autocomplete="new-password" class="regular-text" maxlength="256" placeholder="<?php echo self::key()?'Klucz zapisany — pozostaw puste':'Wklej Access key'; ?>"><p class="description"><a href="https://screenshotone.com/" target="_blank" rel="noopener noreferrer">ScreenshotOne</a> — użyj Access key, nie Secret key.</p><label><input type="checkbox" name="remove_key" value="1"> Usuń zapisany klucz (zatrzymuje generowanie)</label></td></tr></table><?php submit_button('Zapisz ustawienia'); ?></form>
        <hr><p>Test wykonuje jeden zrzut pierwszego dostępnego publicznego demo i zużywa jedno wywołanie API.</p>
        <?php self::form('etm_thumb_test','Testuj API'); ?>
        <hr><h2>Istniejące szablony</h2><p>Wygeneruj brakujące lub nieaktualne miniatury publicznych szablonów. Zadania wykonuje WP-Cron; przy małym ruchu może być potrzebne ponowne odwiedzenie strony.</p>
        <?php self::form('etm_thumb_bulk','Wygeneruj brakujące miniatury'); ?></div><?php
    }
    private static function form($action,$label) { echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="'.esc_attr($action).'">'; wp_nonce_field($action); submit_button($label,'secondary','submit',false); echo '</form>'; }
    public static function settings() {
        self::guard('etm_thumb_settings'); $k=isset($_POST['key'])&&is_string($_POST['key'])?trim(wp_unslash($_POST['key'])):'';
        if (!empty($_POST['remove_key'])) delete_option(self::OPTION);
        elseif ($k!=='') { if (!preg_match('/^[A-Za-z0-9_-]{1,256}$/D',$k)) self::finish('Niepoprawny format klucza.'); update_option(self::OPTION,$k,false); }
        self::finish('Ustawienia zapisane.');
    }
    private static function eligible($id) {
        $d=get_post_meta($id,'_etm_demo',true);
        return get_post_type($id)==='eniverse_template' && get_post_status($id)==='publish' && (ETM_Static::is_static($d)?ETM_Static::public_ready($id,$d):get_post_meta($id,'_etm_active',true)==='1') && is_array($d) && preg_match('/^[a-f0-9]{32}$/D',$d['token']??'') ? $d : false;
    }
    private static function ids() { return get_posts(['post_type'=>'eniverse_template','post_status'=>'publish','numberposts'=>-1,'fields'=>'ids']); }
    public static function queue($id,$force=false,$delay=5) {
        try{
            $d=self::eligible($id);if(!$d)return false;
            if(!self::key()){if(!get_post_meta($id,'_etm_thumbnail_id',true))update_post_meta($id,'_etm_thumb_status','Brak klucza ScreenshotOne. Demo pozostaje dostępne.');return false;}
            $token=$d['token']; if (!$force && get_post_meta($id,'_etm_thumb_attempt',true)===$token) return false;
            $args=[(int)$id,$token]; if (wp_next_scheduled(self::HOOK,$args)) return false;
            $ok=wp_schedule_single_event(time()+$delay,self::HOOK,$args,true);
            if (is_wp_error($ok)||!$ok) { update_post_meta($id,'_etm_thumb_status','Nie udało się zaplanować generowania. Demo pozostaje dostępne.'); return false; }
            update_post_meta($id,'_etm_thumb_attempt',$token); update_post_meta($id,'_etm_thumb_status','Oczekuje na wygenerowanie.'); return true;
        }catch(Throwable $e){update_post_meta($id,'_etm_thumb_status','Nie udało się zaplanować miniatury. Demo pozostaje dostępne.');return false;}
    }
    public static function refresh() { $id=absint($_POST['id']??0); self::guard('etm_thumb_refresh_'.$id); if (!current_user_can('edit_post',$id)) wp_die('Brak uprawnień.'); $ok=self::queue($id,true); self::finish($ok?'Zlecono odświeżenie miniatury.':'Nie zlecono: sprawdź klucz, publikację i status zadania.',get_edit_post_link($id,'raw')?:self::page_url()); }
    public static function bulk() { self::guard('etm_thumb_bulk'); $n=0; foreach(self::ids() as $id) { $d=self::eligible($id); if ($d && get_post_meta($id,'_etm_thumb_token',true)!==$d['token'] && self::queue($id,true,5+15*$n)) $n++; } self::finish('Zaplanowano miniatury: '.$n.'.'); }
    public static function test() { self::guard('etm_thumb_test'); foreach(self::ids() as $id) { $d=self::eligible($id); if ($d) { wp_clear_scheduled_hook(self::HOOK,[(int)$id,$d['token']]); $r=self::generate((int)$id,$d['token']); self::finish(is_wp_error($r)?$r->get_error_message():'API działa. Zapisano miniaturę testowanego szablonu.'); } } self::finish('Najpierw opublikuj widoczny szablon z poprawnie zaimportowanym ZIP.'); }
    private static function error($id,$message) { update_post_meta($id,'_etm_thumb_status',$message); return new WP_Error('etm_thumb',$message); }
    public static function generate($id,$token) {
        $d=self::eligible($id); if (!$d || $d['token']!==$token) return new WP_Error('etm_thumb','Demo nie jest już dostępne.');
        $key=self::key(); if (!$key) return self::error($id,'Brak klucza ScreenshotOne.');
        // Atomic option lock, with expiry for interrupted requests.
        $lock='etm_thumb_lock_'.absint($id); if (!add_option($lock,time(),'','no')) { if ((int)get_option($lock)>time()-180) return new WP_Error('etm_thumb','Generowanie już trwa.'); delete_option($lock); if (!add_option($lock,time(),'','no')) return new WP_Error('etm_thumb','Generowanie już trwa.'); }
        try {
            update_post_meta($id,'_etm_thumb_attempt',$token);
            $url=ETM_Static::is_static($d)?ETM_Static::url($id,$d):ETM_Demo::url($id,$d);
            if (wp_parse_url($url,PHP_URL_SCHEME)!=='https') return self::error($id,'Demo musi mieć publiczny adres HTTPS.');
            $endpoint=add_query_arg(['url'=>$url,'viewport_width'=>1440,'viewport_height'=>900,'device_scale_factor'=>1,'image_width'=>720,'image_height'=>450,'format'=>'webp','image_quality'=>85,'full_page'=>'false','delay'=>3,'timeout'=>45,'cache'=>'false'],'https://api.screenshotone.com/take');
            $r=wp_safe_remote_get($endpoint,['headers'=>['X-Access-Key'=>$key,'Accept'=>'image/webp'],'timeout'=>60,'redirection'=>0,'limit_response_size'=>4194304,'sslverify'=>true]);
            if (is_wp_error($r)) return self::error($id,'Nie udało się połączyć z ScreenshotOne. Sprawdź HTTPS i spróbuj ponownie.');
            $code=wp_remote_retrieve_response_code($r); if ($code!==200) return self::error($id,'ScreenshotOne: HTTP '.$code.'. Sprawdź klucz, limit i dostępność demo.');
            $raw=wp_remote_retrieve_body($r); $info=@getimagesizefromstring($raw);
            if (!$info || ($info['mime']??'')!=='image/webp' || $info[0]!==720 || $info[1]!==450) return self::error($id,'API nie zwróciło poprawnego WebP 720 × 450.');
            $latest=self::eligible($id); if (!$latest || $latest['token']!==$token) return new WP_Error('etm_thumb','Demo zmieniło się podczas generowania.');
            $upload=wp_upload_bits('eniverse-thumb-'.$id.'-'.wp_generate_password(12,false,false).'.webp',null,$raw);
            if (!empty($upload['error'])) return self::error($id,'Nie udało się zapisać obrazu w uploads.');
            $attachment=wp_insert_attachment(['post_mime_type'=>'image/webp','post_title'=>'Eniverse — '.get_the_title($id),'post_status'=>'inherit'],$upload['file'],$id,true);
            if (is_wp_error($attachment)||!$attachment) { wp_delete_file($upload['file']); return self::error($id,'Nie udało się zapisać miniatury w bibliotece mediów.'); }
            update_post_meta($attachment,'_etm_generated_for',$id);
            $latest=self::eligible($id);if(!$latest||$latest['token']!==$token){wp_delete_attachment($attachment,true);return new WP_Error('etm_thumb','Demo zmieniło się podczas zapisu miniatury.');}
            wp_update_attachment_metadata($attachment,['width'=>720,'height'=>450,'file'=>_wp_relative_upload_path($upload['file']),'sizes'=>[]]);
            $old=absint(get_post_meta($id,'_etm_thumbnail_id',true));
            if (!update_post_meta($id,'_etm_thumbnail_id',$attachment)) { wp_delete_attachment($attachment,true); return self::error($id,'Nie udało się przypisać miniatury.'); }
            update_post_meta($id,'_etm_thumb_token',$token); update_post_meta($id,'_etm_thumb_status','Gotowa — '.current_time('mysql'));
            if ($old && $old!==$attachment && (int)get_post_meta($old,'_etm_generated_for',true)===$id) wp_delete_attachment($old,true);
            return true;
        } catch (Throwable $e) { return self::error($id,'Nieoczekiwany błąd generowania miniatury.'); } finally { delete_option($lock); }
    }
    public static function cleanup($id) { $a=absint(get_post_meta($id,'_etm_thumbnail_id',true)); if ($a && (int)get_post_meta($a,'_etm_generated_for',true)===$id) wp_delete_attachment($a,true); }
}
