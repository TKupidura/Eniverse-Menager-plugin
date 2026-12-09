<?php
if (!defined('ABSPATH')) exit;
/** Store inert, encoded assets; never execute or directly expose extracted HTML. */
final class ETM_Demo {
    const MAX_TOTAL = 104857600;
    public static function mime($path) {
        $types = ['html'=>'text/html','htm'=>'text/html','css'=>'text/css','js'=>'application/javascript','mjs'=>'application/javascript','json'=>'application/json','map'=>'application/json','txt'=>'text/plain','md'=>'text/plain','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','gif'=>'image/gif','webp'=>'image/webp','avif'=>'image/avif','svg'=>'image/svg+xml','ico'=>'image/x-icon','woff'=>'font/woff','woff2'=>'font/woff2','ttf'=>'font/ttf','otf'=>'font/otf','eot'=>'application/vnd.ms-fontobject','pdf'=>'application/pdf','xml'=>'application/xml'];
        return $types[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? '';
    }
    public static function safe_path($name) {
        if (!is_string($name) || $name==='' || strlen($name)>512 || preg_match('~[\\\\:\x00-\x1f\x7f?#%]~', $name) || $name[0]==='/') return false;
        foreach (explode('/',rtrim($name,'/')) as $p) if ($p==='' || $p==='.' || $p==='..') return false;
        return $name!=='';
    }
    public static function root() {
        $u=wp_upload_dir();
        return empty($u['error']) ? trailingslashit($u['basedir']).'eniverse-demo-store' : '';
    }
    public static function remove($post_id,$token) {
        if (!preg_match('/^[a-f0-9]{32}$/D',(string)$token)) return;
        $root=self::root(); if (!$root) return;
        $dir=self::legacy_dir($post_id,$token);
        if (!$dir) return;
        foreach (glob($dir.'/*.txt') ?: [] as $f) if (is_file($f) && !is_link($f)) unlink($f);
        @rmdir($dir);
    }
    private static function legacy_dir($id,$token){
        if(!preg_match('/^[a-f0-9]{32}$/D',(string)$token))return '';
        $root=self::root();$real=$root?realpath($root):false;if(!$real||is_link($root))return '';
        $dir=$real.'/'.absint($id).'/'.$token;
        return is_dir($dir)&&!is_link($dir)&&realpath($dir)===$dir?$dir:'';
    }
    /** REST is read-only compatibility for previously imported projects. */
    public static function is_legacy($d) {
        return is_array($d) && !ETM_Static::is_static($d) && preg_match('/^[a-f0-9]{32}$/D',(string)($d['token']??'')) && is_array($d['files']??null) && !empty($d['files']['index.html']);
    }
    public static function url($id,$demo) {
        if (ETM_Static::is_static($demo)) return ETM_Static::url($id,$demo);
        return self::is_legacy($demo) ? rest_url('eniverse/v1/demo/'.absint($id).'/'.$demo['token'].'/index.html') : '';
    }
    public static function register() {
        register_rest_route('eniverse/v1','/demo/(?P<id>\d+)/(?P<token>[a-f0-9]{32})/(?P<asset>.+)',[
            'methods'=>'GET','permission_callback'=>'__return_true','callback'=>[__CLASS__,'asset']]);
        add_filter('rest_pre_serve_request',[__CLASS__,'serve'],20,4);
    }
    public static function asset($r) {
        $id=absint($r['id']); $d=get_post_meta($id,'_etm_demo',true); $p=$r['asset'];
        // Old shared index URLs keep working after migration without serving old code on WP's origin.
        if(ETM_Static::is_static($d)){
            $legacy=get_post_meta($id,'_etm_legacy_demo',true);
            if($p==='index.html'&&get_post_type($id)==='eniverse_template'&&ETM_Static::public_ready($id,$d)&&is_array($legacy)&&hash_equals((string)($legacy['demo']['token']??''),(string)$r['token'])){
                $response=new WP_REST_Response(null,302);$response->header('Location',ETM_Static::url($id,$d));$response->header('Cache-Control','no-store');return $response;
            }
            return new WP_Error('etm_missing','Podgląd niedostępny.',['status'=>404]);
        }

        if (get_post_type($id)!=='eniverse_template' || get_post_status($id)!=='publish' || get_post_meta($id,'_etm_active',true)!=='1' || !self::is_legacy($d) || !hash_equals((string)($d['token']??''),(string)$r['token']) || !self::safe_path($p) || !isset($d['files'][$p])) return new WP_Error('etm_missing','Podgląd niedostępny.',['status'=>404]);
        $dir=self::legacy_dir($id,$d['token']);$h=$d['files'][$p];$mime=self::mime($p);if(!$dir||!$mime||!is_string($h)||!preg_match('/^[a-f0-9]{64}$/D',$h))return new WP_Error('etm_missing','Brak pliku.',['status'=>404]);
        $file=$dir.'/'.$h.'.txt';$encoded=is_file($file)&&!is_link($file)&&realpath($file)===$file&&is_readable($file)?@file_get_contents($file):false;
        $raw=$encoded!==false?base64_decode($encoded,true):false;
        if ($raw===false) return new WP_Error('etm_missing','Brak pliku.',['status'=>404]);
        return new WP_REST_Response(['etm_raw'=>$raw,'mime'=>$mime],200);
    }
    public static function serve($served,$response,$request,$server) {
        if ($served || strpos($request->get_route(),'/eniverse/v1/demo/')!==0 || $response->get_status()!==200) return $served;
        $data=$response->get_data(); if (!isset($data['etm_raw'],$data['mime'])) return $served;
        header('Content-Type: '.$data['mime'].(strpos($data['mime'],'text/')===0?'; charset=UTF-8':''));
        header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: no-referrer'); header('Cache-Control: no-store');
        header_remove('Access-Control-Allow-Credentials'); header('Access-Control-Allow-Origin: *');
        header("Content-Security-Policy: sandbox allow-scripts; default-src 'none'; script-src 'unsafe-inline' https:; style-src 'unsafe-inline' https:; img-src https: data: blob:; font-src https: data:; media-src https:; connect-src 'none'; form-action 'none'; base-uri 'none'; object-src 'none'; frame-src 'none'; frame-ancestors https://eniverse.pl https://www.eniverse.pl https://tkupidura.github.io");
        echo $data['etm_raw']; return true;
    }
}
