<?php
if (!defined('ABSPATH')) exit;
/** Static publication. Only owned, validated project directories are modified. */
final class ETM_Static {
    const BASE = 'https://szablony.eniverse.pl/';
    const PRIVATE_DIR = '.szablony-private';
    const OLD_PRIVATE_DIR = '.etm-private';
    private static $private_migration_error = '';
    const OWNER = '.etm-owner';
    public static function init() {
        add_action('admin_menu',[__CLASS__,'menu']);
        add_action('admin_init',[__CLASS__,'migrate_private_on_admin']);
        add_action('admin_notices',[__CLASS__,'private_migration_notice']);
        add_action('admin_post_etm_migrate_one',[__CLASS__,'migrate']);
        add_action('admin_post_etm_rollback_one',[__CLASS__,'rollback']);
        add_action('admin_post_etm_clean_url',[__CLASS__,'clean_url']);
        add_action('transition_post_status',[__CLASS__,'transition'],20,3);
    }
    public static function root() {
        $wp=realpath(ABSPATH); $dir=rtrim(ABSPATH,'/\\').'/szablony'; $r=realpath($dir);
        if (!$wp || !$r || is_link($dir) || !is_dir($r) || $r!==rtrim($wp,'/\\').DIRECTORY_SEPARATOR.'szablony') throw new RuntimeException('Nieprawidłowy katalog szablony. Uruchom diagnostykę.');
        return $r;
    }
    /** Root is configured once by the administrator. No diagnostic, HTTP or textual comparison. */
    private static function require_protection() {
        $file=self::root().'/.htaccess';
        if(!is_file($file)||is_link($file)||!is_readable($file)||filesize($file)===0) throw new RuntimeException('Brak czytelnego pliku .htaccess w katalogu szablony. Wgraj dostarczoną konfigurację 2.2.0.');
    }
    /** Internal files are created by the plugin only; archive entries cannot supply them. */
    private static function managed_file($dir,$name,$data) {
        if(!is_dir($dir)||is_link($dir)||realpath($dir)!==$dir)throw new RuntimeException('Nieprawidłowy katalog konfiguracji ochronnej.');
        $target=$dir.'/'.$name;
        if(is_link($target)||(self::path_exists($target)&&!is_file($target)))throw new RuntimeException('Nieprawidłowy plik konfiguracji ochronnej: '.$name);
        if(is_file($target)&&@file_get_contents($target)===$data)return;
        $tmp=$dir.'/.etm-config-'.bin2hex(random_bytes(12));
        try{self::write($tmp,$data);if(!@rename($tmp,$target))throw new RuntimeException('Nie można zapisać konfiguracji ochronnej: '.$name);}
        finally{if(is_file($tmp)&&!is_link($tmp))@unlink($tmp);}
    }
    private static function private_protection($dir) {
        self::managed_file($dir,'.htaccess',"# ENIVERSE — katalog prywatny\nRequire all denied\nRewriteEngine On\nRewriteRule ^ - [F,L]\n");
    }
    private static function project_protection($dir,$token) {
        // Flat projects inherit the root configuration. Old projects retain their own guards until conversion.
        self::require_protection();
        if(!is_dir($dir)||is_link($dir)||realpath($dir)!==$dir)throw new RuntimeException('Nieprawidłowy katalog projektu.');
    }
    public static function is_static($d) {return is_array($d)&&($d['mode']??'')==='static';}
    private static function slug_ok($s) {return is_string($s)&&preg_match('/^[a-z0-9][a-z0-9-]{0,79}$/D',$s)&&!in_array($s,['index','robots','etm-check','etm-private','awstats','szablony-private'],true)&&strpos($s,'etm-check-')!==0;}
    private static function token_ok($s){return is_string($s)&&preg_match('/^[a-f0-9]{32}$/D',$s);}
    private static function metadata_ok($d){return self::is_static($d)&&self::slug_ok($d['slug']??'')&&self::token_ok($d['token']??'');}
    public static function url($id,$d,$version=false) {
        if (!self::metadata_ok($d)) return '';
        return self::BASE.$d['slug'].'/';
    }
    /** Rename the entire private tree in place; never merge or overwrite two stores. */
    private static function private_dir($root) {
        $p=$root.'/'.self::PRIVATE_DIR; $old=$root.'/'.self::OLD_PRIVATE_DIR;
        clearstatcache(true);
        if (!self::path_exists($old) && is_dir($p) && !is_link($p) && realpath($p)===$p) {self::private_protection($p);return $p;}
        $lockpath=$root.'/.etm-private-migration.lock';
        if (is_link($lockpath)||(file_exists($lockpath)&&!is_file($lockpath))) throw new RuntimeException('Nieprawidłowa blokada migracji katalogu prywatnego.');
        $lock=@fopen($lockpath,'c');
        if (!$lock || !flock($lock,LOCK_EX)) {if($lock)fclose($lock);throw new RuntimeException('Nie można zablokować migracji katalogu prywatnego.');}
        try {
            clearstatcache(true);
            foreach([$old,$p] as $dir) if(self::path_exists($dir)&&(is_link($dir)||!is_dir($dir)||realpath($dir)!==$dir)) throw new RuntimeException('Nieprawidłowa ścieżka katalogu prywatnego.');
            if(self::path_exists($old)) {
                if(self::path_exists($p)) throw new RuntimeException('Istnieją oba katalogi .etm-private i .szablony-private. Nie przeniesiono ani nie usunięto żadnych danych. Skontaktuj się z administratorem.');
                // Same filesystem, atomic directory rename; preserves hidden projects and backups.
                if(!@rename($old,$p)) throw new RuntimeException('Nie udało się zmienić nazwy .etm-private. Dane pozostawiono bez zmian.');
            } elseif(!is_dir($p)&&!@mkdir($p,0750)) throw new RuntimeException('Nie można utworzyć katalogu prywatnego.');
            clearstatcache(true);
            if(is_link($p)||!is_dir($p)||realpath($p)!==$p) throw new RuntimeException('Nieprawidłowa ścieżka katalogu prywatnego.');
            self::private_protection($p);return $p;
        } finally {flock($lock,LOCK_UN);fclose($lock);}
    }
    public static function migrate_private_on_admin() {
        if(!current_user_can('manage_options'))return;
        try {
            $root=self::root();
            if(self::path_exists($root.'/'.self::OLD_PRIVATE_DIR)) self::private_dir($root);
            $oldlock=$root.'/.etm-private-migration.lock';
            if(!self::path_exists($root.'/'.self::OLD_PRIVATE_DIR)&&is_dir($root.'/'.self::PRIVATE_DIR)&&is_file($oldlock)&&!is_link($oldlock)){
                $priv=self::private_dir($root);$h=@fopen($oldlock,'r+');
                if($h){try{if(flock($h,LOCK_EX|LOCK_NB)&&!self::path_exists($priv.'/legacy-migration.lock'))@rename($oldlock,$priv.'/legacy-migration.lock');}finally{flock($h,LOCK_UN);fclose($h);}}
            }
        } catch(Throwable $e){self::$private_migration_error=$e->getMessage();}
    }
    public static function private_migration_notice() {
        if (!current_user_can('manage_options') || self::$private_migration_error === '' || !\Eniverse\Manager\Admin::is_template_area()) return;
        $dir = rtrim(ABSPATH, '/\\') . '/szablony';
        $message = !file_exists($dir) && !is_link($dir)
            ? 'Katalog szablony nie został skonfigurowany. Publikacja statycznych demo wymaga istniejącego katalogu i konfiguracji ochronnej. Formularze i pozostałe moduły działają niezależnie.'
            : self::$private_migration_error;
        echo '<div class="notice notice-warning"><p><strong>Szablony Eniverse:</strong> '.esc_html($message).'</p></div>';
    }
    /** Private ownership receipt follows an atomic rename on the same filesystem. */
    private static function receipt($dir,$id) {
        if(!is_dir($dir)||is_link($dir)||realpath($dir)!==$dir)return '';
        clearstatcache(true,$dir);$st=@stat($dir);if(!$st||!$st['ino'])return '';
        $priv=self::root().'/'.self::PRIVATE_DIR;
        if(!is_dir($priv)||is_link($priv)||realpath($priv)!==$priv)return '';
        return $priv.'/owner-'.(int)$id.'-'.(int)$st['dev'].'-'.(int)$st['ino'];
    }
    private static function mark_owner($dir,$id) {
        $r=self::receipt($dir,$id);if(!$r)throw new RuntimeException('Nie można zarejestrować właściciela katalogu.');
        if(self::path_exists($r)){if(is_file($r)&&!is_link($r)&&@file_get_contents($r)==='ETM2:'.(int)$id)return;throw new RuntimeException('Konflikt prywatnego rejestru właściciela.');}
        self::write($r,'ETM2:'.(int)$id);
    }
    private static function owner($dir,$id) {
        clearstatcache(true);
        if(!is_dir($dir)||is_link($dir)||realpath($dir)!==$dir)return false;
        $r=self::receipt($dir,$id);
        if($r&&is_file($r)&&!is_link($r)&&@file_get_contents($r)==='ETM2:'.(int)$id)return true;
        // Compatibility for directories published before 2.2; do not adopt unmarked foreign folders.
        if(is_file($dir.'/'.self::OWNER)&&!is_link($dir.'/'.self::OWNER)&&@file_get_contents($dir.'/'.self::OWNER)==='ETM2:'.(int)$id)return true;
        // FTP/backup restore may change device and inode. Recover ownership only if the entire
        // published tree matches the private WordPress metadata, at the registered location.
        $d=get_post_meta($id,'_etm_demo',true);$hash=$d['tree_hash']??'';
        if(!self::metadata_ok($d)||empty($d['flat'])||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash))return false;
        $root=self::root();if($dir!==$root.'/'.$d['slug']&&$dir!==$root.'/'.self::PRIVATE_DIR.'/project-'.(int)$id)return false;
        try{return hash_equals($hash,self::tree_hash($dir));}catch(Throwable $e){return false;}

    }
    private static function tree_hash($dir) {
        if(!is_dir($dir)||is_link($dir)||realpath($dir)!==$dir)throw new RuntimeException('Nieprawidłowy katalog projektu.');
        $rows=[];$total=0;$entries=0;
        $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST);
        foreach($iterator as $f){
            $path=$f->getPathname();$rel=substr($path,strlen($dir)+1);
            if(++$entries>2000||$f->isLink()||!self::path_allowed($rel))throw new RuntimeException('Niedozwolony wpis w katalogu projektu.');
            if($f->isDir())continue;
            if(count($rows)>=500||!$f->isFile()||!self::extension_allowed($rel)||$f->getSize()>20971520||($total+=$f->getSize())>104857600)throw new RuntimeException('Nieprawidłowy rozmiar lub typ pliku projektu.');
            $hash=@hash_file('sha256',$path);if(!$hash)throw new RuntimeException('Nie można odczytać pliku projektu.');$rows[$rel]=$hash;
        }
        ksort($rows,SORT_STRING);return hash('sha256',serialize($rows));
    }
    private static function path_exists($path) {return file_exists($path)||is_link($path);}
    private static function write($path,$raw) {
        $h=@fopen($path,'xb'); if (!$h) throw new RuntimeException('Nie można zapisać pliku projektu.');
        try { if (fwrite($h,$raw)!==strlen($raw)) throw new RuntimeException('Niepełny zapis pliku projektu.'); }
        finally {fclose($h);}
    }
    private static function delete_tree($dir,$id=null) {
        if (is_link($dir)) return @unlink($dir);
        if (!is_dir($dir)) return !self::path_exists($dir)||@unlink($dir);
        try{$receipt=$id===null?'':self::receipt($dir,$id);$ok=true; foreach (new FilesystemIterator($dir,FilesystemIterator::SKIP_DOTS) as $f) $ok=self::delete_tree($f->getPathname())&&$ok;
        if(!@rmdir($dir))return false;if($receipt&&is_file($receipt)&&!is_link($receipt))@unlink($receipt);return $ok;}catch(Throwable $e){return false;}
    }
    private static function lock($id) {
        // Serialize filesystem mutations across projects to protect public AND hidden slug reservations.
        // OS releases the lock even on PHP fatal/timeout; never delete its inode while in use.
        $p=self::private_dir(self::root()).'/lock-publication';
        if (is_link($p)||(self::path_exists($p)&&!is_file($p))) throw new RuntimeException('Nieprawidłowa blokada projektu.');
        $h=@fopen($p,'c'); if (!$h || !flock($h,LOCK_EX|LOCK_NB)) {if($h)fclose($h);throw new RuntimeException('Trwa zapis innego projektu. Spróbuj ponownie po jego zakończeniu.');}
        return $h;
    }
    private static function unlock($h){if(is_resource($h)){flock($h,LOCK_UN);fclose($h);}}
    public static function archive_hash($id){
        $p=get_attached_file($id);if(!$p||!is_readable($p)||!is_file($p)||is_link($p))return '';
        $size=@filesize($p);return is_int($size)&&$size>0&&$size<=41943040?(string)@hash_file('sha256',$p):'';
    }
    public static function set_slug_preference($id,$value){
        $d=get_post_meta($id,'_etm_demo',true);if(self::is_static($d))return true;
        if(!is_string($value))return new WP_Error('etm_slug','Niepoprawna końcówka adresu.');
        $value=trim($value);
        if($value===''){delete_post_meta($id,'_etm_static_slug');return true;}
        if(!self::slug_ok($value))return new WP_Error('etm_slug','Adres: użyj małych liter a–z, cyfr i myślników (maks. 80 znaków).');
        if(get_post_meta($id,'_etm_static_slug',true)===$value)return true;
        $lock=null;
        try{$lock=self::lock($id);if($why=self::slug_conflict($id,$value))return new WP_Error('etm_slug',$why.' Wybierz inny slug.');
            update_post_meta($id,'_etm_static_slug',$value);if(get_post_meta($id,'_etm_static_slug',true)!==$value)throw new RuntimeException('Nie udało się zapisać końcówki adresu.');return true;}
        catch(Throwable $e){return new WP_Error('etm_slug',$e->getMessage());}finally{self::unlock($lock);}
    }
    /** Change only the stable address, preserving the version and thumbnail token. */
    public static function rename_slug($id,$value){
        if(!is_string($value)||!self::slug_ok(trim($value)))return new WP_Error('etm_slug','Adres: użyj małych liter a–z, cyfr i myślników (maks. 80 znaków).');
        $value=trim($value);$lock=null;$moved=false;$saved=false;$from='';$to='';$old=[];$oldurl='';$oldpref='';
        try{
            $lock=self::lock($id);$root=self::root();$old=get_post_meta($id,'_etm_demo',true);$oldurl=get_post_meta($id,'_etm_preview_url',true);
            if(!self::metadata_ok($old))throw new RuntimeException('Nieprawidłowe metadane projektu.');
            if($value===$old['slug'])return true;
            $to=$root.'/'.$value;
            if($why=self::slug_conflict($id,$value))throw new RuntimeException($why.' Nie zmieniono adresu.');
            $from=self::locate($id,$old,$root);if(!$from)throw new RuntimeException('Nie odnaleziono katalogu projektu.');
            $new=$old;$new['slug']=$value;
            $oldurl=get_post_meta($id,'_etm_preview_url',true);$oldpref=get_post_meta($id,'_etm_static_slug',true);
            if($from===$root.'/'.$old['slug']){
                self::require_protection();self::project_protection($from,$old['token']);
                if(!self::desired_public($id))throw new RuntimeException('Najpierw zapisz zmianę widoczności demo.');
                // Reserve the destination atomically; rename only onto our empty directory.
                if(!@mkdir($to,0755))throw new RuntimeException('Nie można zarezerwować nowego adresu.');
                if(!@rename($from,$to)){@rmdir($to);throw new RuntimeException('Nie udało się przenieść projektu.');}
                $moved=true;
            }elseif(self::desired_public($id))throw new RuntimeException('Najpierw włącz i zapisz publiczne demo.');
            $saved=true;
            update_post_meta($id,'_etm_demo',$new);update_post_meta($id,'_etm_preview_url',self::url($id,$new));update_post_meta($id,'_etm_static_slug',$value);
            if(get_post_meta($id,'_etm_demo',true)!==$new||get_post_meta($id,'_etm_preview_url',true)!==self::url($id,$new)||get_post_meta($id,'_etm_static_slug',true)!==$value)throw new RuntimeException('Nie udało się zapisać adresu.');
            return true;
        }catch(Throwable $e){
            $restored=true;
            if($moved){$restored=self::owner($to,$id)&&!self::path_exists($from)&&@rename($to,$from);}
            if($saved){update_post_meta($id,'_etm_demo',$old);update_post_meta($id,'_etm_preview_url',$oldurl);update_post_meta($id,'_etm_static_slug',$oldpref);}
            return new WP_Error('etm_slug',$e->getMessage().($restored?'':' UWAGA: nie udało się przywrócić katalogu; sprawdź FTP.'));
        }finally{self::unlock($lock);}
    }
    private static function slug_conflict($id,$slug) {
        if(self::path_exists(self::root().'/'.$slug))return 'Katalog '.$slug.' już istnieje na serwerze.';
        $owners=get_posts(['post_type'=>'eniverse_template','post_status'=>['publish','draft','pending','private','future','trash'],'numberposts'=>-1,'fields'=>'ids','post__not_in'=>[(int)$id],'meta_key'=>'_etm_static_slug','meta_value'=>$slug]);
        foreach($owners as $other)if(get_post_status($other)!=='trash'||self::is_static(get_post_meta($other,'_etm_demo',true)))return 'Adres zajmuje szablon ID '.(int)$other.'.';
        $all=get_posts(['post_type'=>'eniverse_template','post_status'=>['publish','draft','pending','private','future','trash'],'numberposts'=>-1,'fields'=>'ids','post__not_in'=>[(int)$id]]);
        foreach($all as $other){$d=get_post_meta($other,'_etm_demo',true);if(self::metadata_ok($d)&&$d['slug']===$slug)return 'Adres zajmuje istniejący projekt ID '.(int)$other.'.';}
        return '';
    }
    private static function slug($id,$old) {
        if(self::metadata_ok($old))return $old['slug'];
        $saved=(string)get_post_meta($id,'_etm_static_slug',true);
        if(self::slug_ok($saved)) {if($why=self::slug_conflict($id,$saved))throw new RuntimeException($why.' Wybierz inny slug.');return $saved;}
        $base=strtolower(remove_accents(get_the_title($id)));$base=trim(preg_replace('/[^a-z0-9]+/','-',$base),'-');$base=rtrim(substr($base,0,60),'-');
        if(!self::slug_ok($base))$base='projekt-'.$id;
        for($n=1;$n<=1000;$n++){ $slug=$base.($n===1?'':'-'.$n);if(!self::slug_conflict($id,$slug))return $slug; }
        throw new RuntimeException('Nie znaleziono wolnego adresu demo. Wpisz indywidualny slug.');
    }
    public static function path_allowed($name) {
        if (!ETM_Demo::safe_path($name)) return false;
        foreach(explode('/',rtrim($name,'/')) as $part) {
            if ($part[0]==='.' || !preg_match('/^[\pL\pN _().-]+$/uD',$part) || rtrim($part,'. ')!==$part) return false;
            if (preg_match('/(?:^|\.)(?:php[0-9]*|phtml|pht|phar|cgi|fcgi|pl|py|sh|asp|aspx|jsp|shtml|shtm|ini|inc|sql|log|bak|zip|htaccess|htpasswd|var|phps|php-s|sapi)(?:\.|$)/i',$part)) return false;
        }
        return true;
    }
    private static function skip_mac($name){foreach(explode('/',rtrim($name,'/')) as $p) if($p==='__MACOSX'||$p==='.DS_Store'||strpos($p,'._')===0)return true;return false;}
    private static function documentation($name){return in_array(strtolower(pathinfo($name,PATHINFO_EXTENSION)),['md','map'],true)||preg_match('/^(README|CHANGELOG|INSTALL|INSTRUKCJA|RAPORT[-_]TESTOW|KARTA[-_]|ASSETS)(?:[._-]|$)/i',basename($name));}
    private static function license_file($name){return preg_match('/^(LICENSE|LICENCE|COPYING|NOTICE|AUTHORS|COPYRIGHT)(?:\.txt)?$/iD',basename($name));}
    private static function extension_allowed($name){return self::license_file($name)||in_array(strtolower(pathinfo($name,PATHINFO_EXTENSION)),['html','htm','css','js','mjs','json','txt','jpg','jpeg','png','gif','webp','avif','svg','ico','woff','woff2','ttf','otf','eot'],true);}
    /** Validate every ZIP entry before writing any public files. */
    public static function extract($attachment,$versiondir) {
        $path=get_attached_file($attachment);
        if(get_post_type($attachment)!=='attachment'||!current_user_can('edit_post',$attachment)||!$path||!is_readable($path)||is_link($path)||!is_file($path)||strtolower(pathinfo($path,PATHINFO_EXTENSION))!=='zip'||filesize($path)>41943040) throw new RuntimeException('Wybierz dostępny ZIP do 40 MB.');
        if(!class_exists('ZipArchive'))throw new RuntimeException('Brak rozszerzenia ZipArchive.');
        $z=new ZipArchive();if($z->open($path,ZipArchive::CHECKCONS)!==true)throw new RuntimeException('Nie można otworzyć ZIP.');
        try {
            if($z->numFiles<1||$z->numFiles>500)throw new RuntimeException('Limit: 500 wpisów w ZIP.');
            $seen=[];$files=[];$indexes=[];$total=0;
            for($i=0;$i<$z->numFiles;$i++){
                $s=$z->statIndex($i); if(!$s||!ETM_Demo::safe_path($s['name']))throw new RuntimeException('Niedozwolona ścieżka ZIP.');
                $n=$s['name'];$total+=(int)$s['size'];
                if($total>104857600||$s['size']>20971520||!empty($s['encryption_method']))throw new RuntimeException('Limit rozmiaru lub zaszyfrowany ZIP.');
                if($z->getExternalAttributesIndex($i,$os,$attr)&&$os===ZipArchive::OPSYS_UNIX&&!in_array(($attr>>16)&0170000,[0,0100000,0040000],true))throw new RuntimeException('Niedozwolony typ wpisu ZIP (np. dowiązanie).');
                if(self::skip_mac($n))continue;
                if(!self::path_allowed($n))throw new RuntimeException('Niedozwolona ścieżka lub typ pliku: '.basename($n));
                $k=strtolower(rtrim($n,'/'));if(isset($seen[$k]))throw new RuntimeException('Powtórzona ścieżka ZIP.');$seen[$k]=true;
                if(substr($n,-1)==='/')continue;
                if(self::documentation($n))continue;
                if(!self::extension_allowed($n))throw new RuntimeException('Niedozwolony plik: '.basename($n));
                $files[$n]=$s;if(basename($n)==='index.html')$indexes[]=$n;
            }
            usort($indexes,static function($a,$b){return substr_count($a,'/')<=>substr_count($b,'/');});
            if(!$indexes||(isset($indexes[1])&&substr_count($indexes[0],'/')===substr_count($indexes[1],'/')))throw new RuntimeException('ZIP musi zawierać jedno główne index.html.');
            $index=$indexes[0];$prefix=dirname($index)==='.'?'':dirname($index).'/';$count=0;
            foreach($files as $n=>$s){
                if(strpos($n,$prefix)!==0)continue;$rel=substr($n,strlen($prefix));if(preg_match('/^v-[a-f0-9]{32}(?:\/|$)/D',$rel))throw new RuntimeException('Zarezerwowany katalog starej wersji.');
                $raw=$z->getFromIndex($s['index'],(int)$s['size']+1);if($raw===false||strlen($raw)!==(int)$s['size'])throw new RuntimeException('Błąd odczytu ZIP.');
                // Scan text files; random bytes in compressed images/fonts can contain <?=.
                // Server-side handler restrictions, not substring scanning, are the main boundary.
                $ext=strtolower(pathinfo($rel,PATHINFO_EXTENSION));
                if(in_array($ext,['html','htm','css','js','mjs','json','map','txt','md','svg'],true)&&preg_match('/<\?(?:php\b|=)/i',$raw))throw new RuntimeException('Wykryto znacznik PHP w pliku: '.basename($rel));
                $target=$versiondir.'/'.$rel;$parent=dirname($target);
                if(!is_dir($parent)&&!mkdir($parent,0755,true))throw new RuntimeException('Nie można utworzyć podkatalogu projektu.');
                if(realpath($parent)!==$parent)throw new RuntimeException('Ścieżka zapisu nie jest kanoniczna.');
                self::write($target,$raw);$count++;
            }
            if(!is_file($versiondir.'/index.html')||filesize($versiondir.'/index.html')===0)throw new RuntimeException('Brak poprawnego index.html.');
            return $count;
        }finally{$z->close();}
    }
    private static function desired_public($id){return get_post_status($id)==='publish'&&self::public_requested($id);}
    public static function public_requested($id){$v=get_post_meta($id,'_etm_public_demo',true);return $v===''?get_post_meta($id,'_etm_active',true)==='1':$v==='1';}
    private static function hidden_path($root,$id){return self::private_dir($root).'/project-'.(int)$id;}
    private static function owned_location($id,$d,$root){
        if(!self::metadata_ok($d))throw new RuntimeException('Nieprawidłowe metadane projektu.');
        $public=$root.'/'.$d['slug'];$private=self::hidden_path($root,$id);$owned=[];
        foreach([$public,$private] as $p)if(self::owner($p,$id))$owned[]=$p;
        if(count($owned)>1)throw new RuntimeException('Istnieją dwa katalogi tego projektu. Nie przeniesiono ani nie usunięto żadnego.');
        if($owned&&!empty($d['flat']))self::mark_owner($owned[0],$id);
        return $owned[0]??'';
    }
    private static function locate($id,$d,$root){
        if(!self::metadata_ok($d))return '';
        $p=self::owned_location($id,$d,$root);
        return $p&&(!empty($d['flat'])?self::valid_index($p):self::valid_index($p.'/v-'.$d['token']))?$p:'';
    }
    private static function valid_index($dir){return is_dir($dir)&&!is_link($dir)&&realpath($dir)===$dir&&is_file($dir.'/index.html')&&!is_link($dir.'/index.html');}
    /** Read-only existence test; used to recover an owned demo from its original archive. */
    public static function has_files($id,$d){
        if(!self::metadata_ok($d))return false;
        try{$root=self::root();foreach([$root.'/'.$d['slug'],$root.'/'.self::PRIVATE_DIR.'/project-'.(int)$id,$root.'/'.self::OLD_PRIVATE_DIR.'/project-'.(int)$id] as $dir)if(self::owner($dir,$id)&&self::valid_index($dir)&&(!empty($d['flat'])||self::valid_index($dir.'/v-'.$d['token'])))return true;}
        catch(Throwable $e){}return false;
    }
    public static function public_ready($id,$d) {
        if(!self::metadata_ok($d)||!self::desired_public($id))return false;
        try{$dir=self::root().'/'.$d['slug'];return self::owner($dir,$id)&&self::valid_index($dir)&&(!empty($d['flat'])||self::valid_index($dir.'/v-'.$d['token']));}catch(Throwable $e){return false;}
    }
    /** Copy only regular validated files. The stable tree is a real static website, not a redirect. */
    private static function copy_tree($source,$dest,$token,$rel='') {
        if(is_link($source)||!is_dir($source)||realpath($source)!==$source)throw new RuntimeException('Nieprawidłowy katalog wersji.');
        foreach(new FilesystemIterator($source,FilesystemIterator::SKIP_DOTS) as $entry){
            $name=$entry->getFilename();$path=$rel===''?$name:$rel.'/'.$name;
            if($rel===''&&in_array($name,['.htaccess',self::OWNER],true)&&!$entry->isLink()&&$entry->isFile())continue;
            if($rel===''&&$name==='v-'.$token&&$entry->isDir()&&!$entry->isLink())continue;
            if($entry->isFile()&&!$entry->isLink()&&self::documentation($path))continue;
            if(!self::path_allowed($path)||$entry->isLink()||($rel===''&&preg_match('/^v-[a-f0-9]{32}$/D',$name)))throw new RuntimeException('Niedozwolony lub zarezerwowany plik projektu: '.$name);
            $from=$entry->getPathname();$to=$dest.'/'.$name;
            if($entry->isDir()){
                if(!@mkdir($to,0755))throw new RuntimeException('Konflikt katalogu podczas publikacji.');
                self::copy_tree($from,$to,$token,$path);@rmdir($to); // only removes an empty documentation-only folder
            }elseif($entry->isFile()&&self::extension_allowed($path)&&$entry->getSize()<=20971520){
                $raw=@file_get_contents($from);if($raw===false||strlen($raw)!==$entry->getSize())throw new RuntimeException('Niepełny odczyt pliku.');
                if(in_array(strtolower(pathinfo($path,PATHINFO_EXTENSION)),['html','htm','css','js','mjs','json','txt','svg'],true)&&preg_match('/<\?(?:php\b|=)/i',$raw))throw new RuntimeException('Wykryto znacznik PHP w pliku: '.$name);
                self::write($to,$raw);
            }else throw new RuntimeException('Niedozwolony typ pliku podczas publikacji.');
        }
    }
    /** Import plus DB switch. Legacy metadata/files retained until explicitly rolled back. */
    public static function install($id,$zip,$migration=false,$requested_slug=null) {
        $lock=null;$stage='';$backup='';$target='';$previous='';$old=[];$switched=false;$saved=false;$oldzip=0;$oldurl='';$snapshot=[];
        try{
            self::require_protection();$lock=self::lock($id);$root=self::root();$priv=self::private_dir($root);
            $old=get_post_meta($id,'_etm_demo',true);$oldzip=(int)get_post_meta($id,'_etm_zip_id',true);$oldurl=(string)get_post_meta($id,'_etm_preview_url',true);
            foreach(['_etm_demo','_etm_zip_id','_etm_preview_url','_etm_static_slug','_etm_legacy_demo','_etm_thumb_token','_etm_thumb_attempt'] as $key)$snapshot[$key]=[metadata_exists('post',$id,$key),get_post_meta($id,$key,true)];
            if($migration&&!ETM_Demo::is_legacy($old))throw new RuntimeException('Migracja jest dostępna tylko dla istniejącego demo REST. Nowy projekt zapisz w edytorze szablonu.');
            $slug=self::slug($id,$old);
            if($requested_slug!==null&&self::metadata_ok($old)){
                if(!is_string($requested_slug)||!self::slug_ok(trim($requested_slug)))throw new RuntimeException('Adres: użyj małych liter a–z, cyfr i myślników (maks. 80 znaków).');
                $requested_slug=trim($requested_slug);
                if($requested_slug!==$slug){if($why=self::slug_conflict($id,$requested_slug))throw new RuntimeException($why.' Nie zmieniono projektu.');$slug=$requested_slug;}
            }
            $token=bin2hex(random_bytes(16));$ziphash=self::archive_hash($zip);if(!$ziphash)throw new RuntimeException('Nie można odczytać archiwum.');$new=['mode'=>'static','slug'=>$slug,'token'=>$token,'zip_hash'=>$ziphash,'clean_url'=>true,'flat'=>true];
            $stage=$priv.'/stage-'.(int)$id.'-'.$token;
            if(!mkdir($stage,0755))throw new RuntimeException('Nie można przygotować katalogu importu.');
            self::extract($zip,$stage);if(self::archive_hash($zip)!==$ziphash)throw new RuntimeException('Archiwum zmieniło się podczas importu.');self::project_protection($stage,$token);$new['tree_hash']=self::tree_hash($stage);self::mark_owner($stage,$id);
            $target=self::desired_public($id)?$root.'/'.$slug:self::hidden_path($root,$id);
            if(self::is_static($old)){
                $previous=self::owned_location($id,$old,$root);
                if(!$previous&&(self::path_exists($root.'/'.$old['slug'])||self::path_exists(self::hidden_path($root,$id))))throw new RuntimeException('Nie potwierdzono właściciela poprzedniego katalogu. Nie wykonano nadpisania.');
                // A missing or damaged owned demo can be repaired from its archive, without touching unrelated folders.
            }
            if(self::path_exists($target)&&$target!==$previous)throw new RuntimeException('Katalog docelowy już istnieje. Nie nadpisano go.');
            if($previous){$backup=$priv.'/backup-'.(int)$id.'-'.$token;if(!rename($previous,$backup))throw new RuntimeException('Nie udało się zabezpieczyć poprzedniej wersji.');}
            if(!@mkdir($target,0755))throw new RuntimeException('Nie można zarezerwować katalogu docelowego.');
            if(!@rename($stage,$target)){@rmdir($target);throw new RuntimeException('Nie udało się opublikować katalogu.');}$stage='';$switched=true;
            $saved=true;
            if(ETM_Demo::is_legacy($old)){
                update_post_meta($id,'_etm_legacy_demo',['demo'=>$old,'zip_id'=>$oldzip,'preview_url'=>$oldurl]);
                $legacy=get_post_meta($id,'_etm_legacy_demo',true);if(!is_array($legacy)||($legacy['demo']['token']??'')!==$old['token'])throw new RuntimeException('Nie udało się zapisać danych powrotu do 1.3.1.');
            }
            update_post_meta($id,'_etm_demo',$new);update_post_meta($id,'_etm_zip_id',(int)$zip);update_post_meta($id,'_etm_preview_url',self::url($id,$new));update_post_meta($id,'_etm_static_slug',$slug);
            if(get_post_meta($id,'_etm_demo',true)!==$new||(int)get_post_meta($id,'_etm_zip_id',true)!==(int)$zip||get_post_meta($id,'_etm_preview_url',true)!==self::url($id,$new)||get_post_meta($id,'_etm_static_slug',true)!==$slug)throw new RuntimeException('Nie udało się zapisać metadanych.');
            // No new screenshot for a migrated, unchanged archive with an existing image.
            if($migration&&(int)get_post_meta($id,'_etm_thumbnail_id',true)){
                update_post_meta($id,'_etm_thumb_token',$token);update_post_meta($id,'_etm_thumb_attempt',$token);
            }
            if($backup&&self::owner($backup,$id))self::delete_tree($backup,$id);
            return $new;
        }catch(Throwable $e){
            $restored=true;
            if($switched&&$target&&self::owner($target,$id))$restored=self::delete_tree($target,$id);
            if($backup&&self::path_exists($backup))$restored=($previous&&!self::path_exists($previous)&&@rename($backup,$previous))&&$restored;
            if($stage&&is_dir($stage)&&!is_link($stage))self::delete_tree($stage,self::owner($stage,$id)?$id:null);
            if($saved)foreach($snapshot as $key=>$entry){if($entry[0])update_post_meta($id,$key,$entry[1]);else delete_post_meta($id,$key);if(metadata_exists('post',$id,$key)!==$entry[0]||($entry[0]&&get_post_meta($id,$key,true)!==$entry[1]))$restored=false;}
            return new WP_Error('etm_static',$e->getMessage().($restored?'':' UWAGA: nie udało się całkowicie przywrócić poprzedniego stanu. Sprawdź kopię w .szablony-private.'));
        }finally{self::unlock($lock);}
    }
    /** Move between public and blocked private area; preserve the stable slug. */
    public static function sync($id){
        $d=get_post_meta($id,'_etm_demo',true);if(!self::is_static($d))return true;$lock=null;
        try{
            $lock=self::lock($id);$root=self::root();$d=get_post_meta($id,'_etm_demo',true);if(!self::metadata_ok($d))throw new RuntimeException('Nieprawidłowe metadane projektu.');
            $want=self::desired_public($id);$from=$want?self::locate($id,$d,$root):self::owned_location($id,$d,$root);
            $to=$want?$root.'/'.$d['slug']:self::hidden_path($root,$id);
            if(!$from){if(!$want&&!self::path_exists($root.'/'.$d['slug'])&&!self::path_exists(self::hidden_path($root,$id)))return true;throw new RuntimeException('Nie odnaleziono poprawnego katalogu projektu. Wybierz archiwum ZIP, aby go odtworzyć.');}
            if($from===$to)return true;
            if($want){self::require_protection();self::project_protection($from,$d['token']);}if(self::path_exists($to))throw new RuntimeException('Konflikt katalogu docelowego.');
            if(!@mkdir($to,0755))throw new RuntimeException('Nie można zarezerwować katalogu docelowego.');
            if(!@rename($from,$to)){@rmdir($to);throw new RuntimeException('Nie udało się zmienić dostępności demo.');}
            return true;
        }catch(Throwable $e){return new WP_Error('etm_static',$e->getMessage());}finally{self::unlock($lock);}
    }
    public static function remove($id,$d){
        if(!self::is_static($d))return true;$lock=null;
        try{$lock=self::lock($id);$r=self::root();$p=self::owned_location($id,$d,$r);if(!$p){if(self::path_exists($r.'/'.$d['slug'])||self::path_exists(self::hidden_path($r,$id)))throw new RuntimeException('Nie potwierdzono właściciela katalogu projektu.');return true;}if($p===$r.'/'.$d['slug']){ $dest=self::hidden_path($r,$id); if(self::path_exists($dest)||!rename($p,$dest))throw new RuntimeException('Nie udało się wyłączyć publicznego demo.');$p=$dest;} if(!self::delete_tree($p,$id))throw new RuntimeException('Demo wyłączone, ale nie udało się usunąć wszystkich plików prywatnych.');return true;}
        catch(Throwable $e){return new WP_Error('etm_static',$e->getMessage());}finally{self::unlock($lock);}
    }
    public static function transition($new,$old,$post){
        if($post->post_type!=='eniverse_template'||$new===$old)return;
        // On normal edit save, the submitted checkbox is processed by save_meta.
        if($new==='publish'&&isset($_POST['etm_nonce'])&&is_string($_POST['etm_nonce'])&&wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['etm_nonce'])),'etm_save_template'))return;
        $r=self::sync($post->ID);if(is_wp_error($r)){update_post_meta($post->ID,'_etm_static_error',$r->get_error_message());}else {delete_post_meta($post->ID,'_etm_static_error');if($new==='publish')ETM_Thumbnails::queue($post->ID);}
    }
    public static function menu(){add_submenu_page('admin.php','Migracja demo','Migracja demo','manage_options','etm-migration',[__CLASS__,'page']);}
    private static function page_url(){return admin_url('admin.php?page=etm-migration');}
    private static function finish($msg){set_transient('etm_migration_notice_'.get_current_user_id(),$msg,120);wp_safe_redirect(self::page_url());exit;}
    private static function guard($action){$id=absint($_POST['id']??0);if(!current_user_can('manage_options')||!current_user_can('edit_post',$id)||get_post_type($id)!=='eniverse_template')wp_die('Brak uprawnień.');check_admin_referer($action.'_'.$id);return $id;}
    public static function migrate(){
        $id=self::guard('etm_migrate_one');$zip=absint(get_post_meta($id,'_etm_zip_id',true));
        if(!$zip)self::finish('Brak oryginalnego ZIP. Nie zmieniono projektu.');
        $r=self::install($id,$zip,true);if(is_wp_error($r))self::finish('Błąd migracji: '.$r->get_error_message());ETM_Thumbnails::queue($id);self::finish('Migracja zakończona. Zachowano ID, opis, kolejność i istniejącą miniaturę (jeśli była przypisana).');
    }
    public static function clean_url(){
        $id=self::guard('etm_clean_url');$r=self::convert_clean_url($id);
        self::finish(is_wp_error($r)?'Błąd aktualizacji adresu: '.$r->get_error_message():'Uporządkowano katalog. Zachowano ZIP, miniaturę, slug i adres demo.');
    }
    public static function convert_clean_url($id){
        $lock=null;$stage='';$backup='';$from='';$switched=false;$saved=false;$old=[];$oldurl='';
        try{
            self::require_protection();$lock=self::lock($id);$root=self::root();$priv=self::private_dir($root);
            $old=get_post_meta($id,'_etm_demo',true);$oldurl=get_post_meta($id,'_etm_preview_url',true);
            if(!self::metadata_ok($old))throw new RuntimeException('Projekt nie korzysta z mechanizmu statycznego.');
            if(!empty($old['flat']))return true;
            $from=self::locate($id,$old,$root);if(!$from)throw new RuntimeException('Brak katalogu projektu.');
            $token=$old['token'];$nonce=bin2hex(random_bytes(16));
            $stage=$priv.'/clean-stage-'.$id.'-'.$nonce;$backup=$priv.'/clean-backup-'.$id.'-'.$nonce;
            if(!@mkdir($stage,0755))throw new RuntimeException('Nie można przygotować katalogu.');
            $index=@file_get_contents($from.'/index.html');
            $pointer=is_string($index)&&strpos($index,'v-'.$token.'/')!==false&&(stripos($index,'http-equiv="refresh"')!==false||strpos($index,'location.replace(')!==false);
            $source=!empty($old['clean_url'])&&!$pointer&&self::valid_index($from)?$from:$from.'/v-'.$token;
            self::copy_tree($source,$stage,$token);if(!self::valid_index($stage))throw new RuntimeException('Brak index.html po przeniesieniu.');self::project_protection($stage,$token);$treehash=self::tree_hash($stage);self::mark_owner($stage,$id);
            if(!@rename($from,$backup))throw new RuntimeException('Nie można zabezpieczyć poprzedniego projektu.');
            if(!@mkdir($from,0755))throw new RuntimeException('Nie można zarezerwować katalogu docelowego.');
            if(!@rename($stage,$from)){@rmdir($from);throw new RuntimeException('Nie można opublikować krótkiego adresu.');}
            $stage='';$switched=true;$new=$old;$new['clean_url']=true;$new['flat']=true;$new['tree_hash']=$treehash;
            $saved=true;update_post_meta($id,'_etm_demo',$new);update_post_meta($id,'_etm_preview_url',self::url($id,$new));
            if(get_post_meta($id,'_etm_demo',true)!==$new||get_post_meta($id,'_etm_preview_url',true)!==self::url($id,$new))throw new RuntimeException('Nie zapisano metadanych.');
            if(self::owner($backup,$id))self::delete_tree($backup,$id);
            return true;
        }catch(Throwable $e){
            $restored=true;if($switched&&self::owner($from,$id))$restored=self::delete_tree($from,$id);
            if($backup&&self::path_exists($backup))$restored=(!self::path_exists($from)&&@rename($backup,$from))&&$restored;
            if($stage&&is_dir($stage)&&!is_link($stage))self::delete_tree($stage,self::owner($stage,$id)?$id:null);
            if($saved){update_post_meta($id,'_etm_demo',$old);update_post_meta($id,'_etm_preview_url',$oldurl);if(get_post_meta($id,'_etm_demo',true)!==$old||get_post_meta($id,'_etm_preview_url',true)!==$oldurl)$restored=false;}
            return new WP_Error('etm_clean_url',$e->getMessage().($restored?'':' UWAGA: sprawdź prywatną kopię projektu na FTP.'));
        }finally{self::unlock($lock);}
    }
    public static function rollback(){
        $id=self::guard('etm_rollback_one');$old=get_post_meta($id,'_etm_legacy_demo',true);$d=get_post_meta($id,'_etm_demo',true);
        if(!self::is_static($d)||!is_array($old)||empty($old['demo']['token']))self::finish('Brak poprzedniej wersji REST.');
        // Keep static data in a blocked private backup, restore old metadata, not arbitrary paths.
        $lock=null;$moved=false;$from='';$to='';$restored=false;$current_zip=(int)get_post_meta($id,'_etm_zip_id',true);$current_url=(string)get_post_meta($id,'_etm_preview_url',true);
        try{$lock=self::lock($id);$root=self::root();$from=self::locate($id,$d,$root);if(!$from)throw new RuntimeException('Brak katalogu statycznego.');$to=self::private_dir($root).'/rollback-'.$id.'-'.$d['token'];if(self::path_exists($to)||!rename($from,$to))throw new RuntimeException('Nie udało się zabezpieczyć wersji statycznej.');$moved=true;
            update_post_meta($id,'_etm_demo',$old['demo']);update_post_meta($id,'_etm_zip_id',(int)$old['zip_id']);update_post_meta($id,'_etm_preview_url',$old['preview_url']);
            if(get_post_meta($id,'_etm_demo',true)!==$old['demo'])throw new RuntimeException('Nie zapisano danych powrotu.');$restored=true;delete_post_meta($id,'_etm_legacy_demo');
            // Preserve the currently assigned thumbnail; admin may refresh it manually.
            update_post_meta($id,'_etm_thumb_attempt',$old['demo']['token']);update_post_meta($id,'_etm_thumb_token',$old['demo']['token']);
            $msg='Przywrócono poprzedni mechanizm REST. Statyczna kopia pozostała w katalogu prywatnym.';
        }catch(Throwable $e){if($moved&&!$restored){update_post_meta($id,'_etm_demo',$d);update_post_meta($id,'_etm_zip_id',$current_zip);update_post_meta($id,'_etm_preview_url',$current_url);@rename($to,$from);}$msg='Błąd powrotu: '.$e->getMessage();}finally{self::unlock($lock);}self::finish($msg);
    }
    private static function form($id,$action,$label){echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="'.esc_attr($action).'"><input type="hidden" name="id" value="'.esc_attr($id).'">';wp_nonce_field($action.'_'.$id);submit_button($label,'secondary','submit',false);echo '</form>';}
    public static function page(){
        if(!current_user_can('manage_options'))return;$k='etm_migration_notice_'.get_current_user_id();$msg=get_transient($k);if($msg){delete_transient($k);echo '<div class="notice notice-info"><p>'.esc_html($msg).'</p></div>';}
        echo '<div class="wrap"><h1>Eniverse — Migracja i porządkowanie szablonów 2.2</h1><p>Nowe demo: <code>https://szablony.eniverse.pl/</code>. Uporządkuj istniejące projekty statyczne przyciskiem „Uporządkuj katalog”. Nowe projekty od razu mają układ bez wersji. Operacja nie wymaga ZIP ani diagnostyki. Rozpocznij od jednego projektu.</p><p><strong>Diagnostyka opcjonalna — uruchom w razie problemu.</strong> <a href="'.esc_url(admin_url('admin.php?page=etm-diagnostics')).'">Diagnostyka</a></p><table class="widefat striped"><thead><tr><th>Szablon</th><th>Mechanizm</th><th>Adres / status</th><th>Operacja</th></tr></thead><tbody>';
        foreach(get_posts(['post_type'=>'eniverse_template','post_status'=>['publish','draft','pending','private','future'],'numberposts'=>-1]) as $p){$d=get_post_meta($p->ID,'_etm_demo',true);$static=self::is_static($d);$zip=(int)get_post_meta($p->ID,'_etm_zip_id',true);$url=$static?self::url($p->ID,$d):(string)get_post_meta($p->ID,'_etm_preview_url',true);echo '<tr><td><a href="'.esc_url(get_edit_post_link($p->ID)).'">'.esc_html($p->post_title).'</a></td><td>'.($static?(!empty($d['flat'])?'Statyczny 2.2 — uporządkowany':'Statyczny — stary układ katalogów'):(ETM_Demo::is_legacy($d)?'Dotychczasowy REST':'Statyczny 2.2 — oczekuje na import')).'</td><td>'.esc_html($url).($static?(self::public_ready($p->ID,$d)?'<br>Publiczne':'<br>Niepubliczne'):'').'</td><td>';
            if(!$static&&ETM_Demo::is_legacy($d)&&$zip)self::form($p->ID,'etm_migrate_one','Migruj projekt');elseif(!$static&&ETM_Demo::is_legacy($d))echo 'Brak ZIP';elseif(!$static)echo '<a href="'.esc_url(get_edit_post_link($p->ID)).'">Dokończ import w edytorze</a>'; else {if(empty($d['flat'])){self::form($p->ID,'etm_clean_url','Uporządkuj katalog');}else echo 'Katalog uporządkowany';if(get_post_meta($p->ID,'_etm_legacy_demo',true))self::form($p->ID,'etm_rollback_one','Powrót do REST');}echo '</td></tr>';}
        echo '</tbody></table><p>Powrót do REST przywraca ZIP i adres sprzed migracji. Jeśli zmieniono zawartość później, sprawdź miniaturę. Kopii zapasowych nie usuwa automatycznie.</p></div>';
    }
}
