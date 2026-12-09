<?php
if (!defined('ABSPATH')) exit;

/** Fixed-target, administrator-triggered probes. Never modifies server configuration. */
final class ETM_Static_Diagnostics {
    private const BASE = 'https://szablony.eniverse.pl/';
    private const MAIN = 'https://eniverse.pl/szablony/';
    private static function request($url) {
        $r = wp_safe_remote_get($url, ['timeout'=>8,'redirection'=>0,'limit_response_size'=>32768,'sslverify'=>true,'headers'=>['Cache-Control'=>'no-cache']]);
        if (is_wp_error($r)) return [0,'',[]];
        $h=[];
        foreach (['content-type','cache-control','expires','etag','last-modified','x-robots-tag','content-security-policy','x-frame-options','set-cookie','location','access-control-allow-origin','access-control-allow-credentials'] as $k) {$value=wp_remote_retrieve_header($r,$k);$h[$k]=is_array($value)?implode(', ',array_map('strval',$value)):(string)$value;}
        return [(int)wp_remote_retrieve_response_code($r),wp_remote_retrieve_body($r),$h];
    }
    private static function blocked($r) { return in_array($r[0],[401,403,404,410],true); }
    private static function write($path,$data) {
        $f=@fopen($path,'xb'); if (!$f) return false;
        try { return fwrite($f,$data)===strlen($data); } finally { fclose($f); }
    }
    public static function checks() {
        $rows=[]; $add=static function($n,$s,$d) use (&$rows){$rows[]=[$n,$s,$d];};
        $root=rtrim(ABSPATH,'/\\').'/szablony';
        $real=realpath($root); $wp=realpath(ABSPATH);
        $valid=$real!==false && $wp!==false && !is_link($root) && is_dir($root) && $real===rtrim($wp,'/\\').DIRECTORY_SEPARATOR.'szablony';
        $add('Katalog szablony',$valid?'OK':'STOP',$valid?'Istniejący katalog obok wp-content; ścieżka kanoniczna zgodna.':'Brak katalogu lub ścieżka niezgodna; nie tworzono katalogu.');
        $add('open_basedir','INFO',ini_get('open_basedir')?'Ograniczenie aktywne (nie zmieniano).':'Brak ustawionego ograniczenia w tym procesie PHP.');
        $base=self::request(self::BASE);
        $add('HTTPS subdomeny',$base[0]?'OK':'NIEPOTWIERDZONE',$base[0]?'Odpowiedź HTTP '.$base[0].' (sam kod nie potwierdza mapowania).':'Brak odpowiedzi HTTPS; TLS/DNS/loopback do sprawdzenia.');
        if (!$valid) return $rows;
        $id='etm-check-'.str_replace('-','',wp_generate_uuid4()); $dir=$real.'/'.$id; $marker='ETM-'.wp_generate_uuid4();
        if (!@mkdir($dir,0755)) { $add('Zapis w szablony','STOP','Nie udało się utworzyć tymczasowego katalogu.'); return $rows; }
        $files=['index.html'=>'<!doctype html><meta charset="utf-8"><title>ETM test</title><link rel="stylesheet" href="probe.css"><script src="probe.js" defer></script><p>'.$marker.'</p>', 'probe.css'=>'/* '.$marker.' */ body { color: #123456; }','probe.js'=>'/* '.$marker.' */ document.documentElement.dataset.etm="ok";','listing/probe.txt'=>$marker];
        // Inert canary: test access denial, never write executable PHP in diagnostics.
        $phpMarker='ETM-PHP-'.wp_generate_uuid4(); $files['probe.php']=$phpMarker;
        // Additional checks for executable extensions and disguised names.
        foreach(['probe.phtml','probe.php8','probe.php.jpg','probe.phar','probe.cgi','probe.shtml','probe.user.ini','probe.asp','probe.pl','probe.py','probe.sh','probe.pht'] as $name) $files[$name]='ETM blocked extension '.$marker;
        $hidden=$real.'/.etm-check-'.str_replace('-','',wp_generate_uuid4());
        $hidden_created=false; $created=[];
        try {
            if (!@mkdir($dir.'/listing',0755)) { $add('Zapis w szablony','STOP','Nie udało się utworzyć podkatalogu testowego.'); return $rows; }
            foreach($files as $name=>$content) { $path=$dir.'/'.$name; $created[]=$path; if(!self::write($path,$content)){ $add('Zapis w szablony','STOP','Nie udało się zapisać kompletu plików.'); return $rows; } }
            $add('Zapis w szablony','OK','Utworzono katalog i pliki testowe bez zmiany uprawnień istniejących plików.');
            if (@mkdir($hidden,0755)) { $hidden_created=true; self::write($hidden.'/index.html',$marker); }
            $hr=self::request(self::BASE.basename($hidden).'/index.html');
            $add('Katalogi prywatne',$hidden_created&&is_file($hidden.'/index.html')&&self::blocked($hr)?'OK':'STOP','HTTP '.$hr[0].'; wymagane zablokowanie katalogów zaczynających się od kropki.');
            $url=self::BASE.$id.'/'; $main=self::MAIN.$id.'/';
            $html=self::request($url.'index.html'); $mapped=$html[0]===200 && strpos($html[1],$marker)!==false;
            $add('Mapowanie subdomeny',$mapped?'OK':'STOP','index.html: HTTP '.$html[0].'; '.($mapped?'zgodny unikalny znacznik.':'nie potwierdzono zgodności pliku.'));
            $index=self::request($url); $add('Adres katalogowy /',$index[0]===200&&strpos($index[1],$marker)!==false?'OK':'NIEPOTWIERDZONE','HTTP '.$index[0].'; test domyślnego index.html.');
            foreach (['probe.css'=>'text/css','probe.js'=>'javascript'] as $name=>$mime) {
                $r=self::request($url.$name); $ok=$r[0]===200&&strpos($r[1],$marker)!==false&&stripos($r[2]['content-type'],$mime)!==false;
                $add('Zasób '.$name,$ok?'OK':'NIEPOTWIERDZONE','HTTP '.$r[0].'; typ: '.($r[2]['content-type']??'brak').'; test odpowiedzi, nie renderowania.');
            }
            foreach (['index.html','probe.css','probe.js','probe.php'] as $name) {
                $r=self::request($main.$name); $redirect=in_array($r[0],[301,302,303,307,308],true)&&($r[2]['location']??'')===$url.$name;
                $add('Główna domena: '.$name,self::blocked($r)||$redirect?'OK':($r[0]===200?'STOP':'NIEPOTWIERDZONE'),'HTTP '.$r[0].($redirect?'; przekierowanie na właściwą subdomenę.':'; oczekiwano blokady lub dokładnego przekierowania.'));
            }
            $php=self::request($url.'probe.php');
            $add('Blokada PHP',self::blocked($php)?'OK':($php[0]===200?'STOP':'NIEPOTWIERDZONE'),'HTTP '.$php[0].'; '.(strpos($php[1],$phpMarker)!==false?'Znacznik pliku PHP dostępny — reguła blokady nie działa.':'Oczekiwano odmowy dostępu.'));
            $bad=[];
            foreach(['probe.phtml','probe.php8','probe.php.jpg','probe.phar','probe.cgi','probe.shtml','probe.user.ini','probe.asp','probe.pl','probe.py','probe.sh','probe.pht'] as $name){
                $r=self::request($url.$name); if(!self::blocked($r))$bad[]=$name.': HTTP '.$r[0];
            }
            $add('Blokada innych rozszerzeń',!$bad?'OK':'STOP',!$bad?'Zablokowano wszystkie 12 prób.':implode(', ',$bad));
            $listing=self::request($url.'listing/');
            $add('Listowanie katalogu',self::blocked($listing)?'OK':($listing[0]===200&&strpos($listing[1],'probe.txt')!==false?'STOP':'NIEPOTWIERDZONE'),'HTTP '.$listing[0].'; oczekiwano odmowy dostępu.');
            if ($mapped) {
                $h=$html[2]; $robots=strtolower($h['x-robots-tag']);
                $add('Indeksowanie',strpos($robots,'noindex')!==false?'OK':'NIEPOTWIERDZONE','X-Robots-Tag: '.($robots?:'brak').'; test nagłówka HTML.');
                $css=self::request($url.'probe.css'); $ch=$css[2]; $cc=strtolower($ch['cache-control']??'');
                $cache=$css[0]===200&&(strpos($cc,'no-cache')!==false||strpos($cc,'no-store')!==false||(preg_match('/(?:^|[, ])max-age\s*=\s*0(?:[, ]|$)/',$cc)&&strpos($cc,'must-revalidate')!==false));
                $add('Cache CSS',$cache?'OK':'OSTRZEŻENIE','Stały adres: '.($cc?:'brak').'; zalecana rewalidacja. Brak może powodować wyświetlanie starych zasobów po zmianie ZIP; nie blokuje publikacji.');
                $csp=$h['content-security-policy'];
                $required=['sandbox allow-scripts','default-src \'none\'','script-src \'unsafe-inline\' https://szablony.eniverse.pl','style-src \'unsafe-inline\' https://szablony.eniverse.pl','connect-src \'none\'','form-action \'none\'','frame-ancestors https://eniverse.pl https://www.eniverse.pl https://tkupidura.github.io'];
                $directives=array_map(static function($v){$v=preg_split('/\s+/',trim($v));$key=array_shift($v);sort($v);return $key.' '.implode(' ',$v);},explode(';',$csp));$strict=true;foreach($required as $directive){$v=preg_split('/\s+/',trim($directive));$key=array_shift($v);sort($v);if(!in_array($key.' '.implode(' ',$v),$directives,true))$strict=false;}
                $add('X-Frame-Options',trim($h['x-frame-options'])===''?'OK':'STOP',trim($h['x-frame-options'])===''?'Brak konfliktu z frame-ancestors.':'Nagłówek może blokować osadzanie między subdomenami.');
                $add('CSP izolacja',$strict?'OK':'STOP',$strict?'Wymagane dyrektywy obecne; test renderowania nadal potrzebny.':'Wymagana konfiguracja .htaccess 2.2.0 z sandbox i ograniczeniem źródeł.');
                $add('Cache adresu demo',stripos($h['cache-control'],'no-store')!==false&&stripos($index[2]['cache-control']??'','no-store')!==false?'OK':'STOP','index.html: '.($h['cache-control']?:'brak').'; katalog /: '.($index[2]['cache-control']??'brak').'. Wymagany no-store.');
                $add('CORS zasobów',($css[2]['access-control-allow-origin']??'')==='*'&&strtolower($css[2]['access-control-allow-credentials']??'')!=='true'?'OK':'STOP','Wymagane Access-Control-Allow-Origin: * bez credentials dla zasobów sandbox.');
                $add('Nagłówki iframe','INFO','X-Frame-Options: '.($h['x-frame-options']?:'brak').'; CSP: '.($h['content-security-policy']?:'brak').'. Wymagany test w przeglądarce.');
                $add('Ciasteczka','INFO',empty($h['set-cookie'])?'Odpowiedź testowa nie ustawia ciasteczek. Zakres cookies WordPress wymaga osobnego sprawdzenia.':'Odpowiedź ustawia cookies; wartości nie są raportowane.');
            }
        } finally {
            $clean=true;
            if($hidden_created){if(is_file($hidden.'/index.html')&&!@unlink($hidden.'/index.html'))$clean=false;if(!@rmdir($hidden))$clean=false;}
            foreach(array_reverse($created) as $p) if(file_exists($p)&&!@unlink($p))$clean=false;
            if(is_dir($dir.'/listing')&&!@rmdir($dir.'/listing'))$clean=false;
            if(!@rmdir($dir))$clean=false;
            $add('Sprzątanie plików testowych',$clean?'OK':'STOP',$clean?'Usunięto katalog i pliki testowe.':'Usuń ręcznie katalog szablony/'.$id.' (wyłącznie pliki testowe).');
        }
        $required=['Katalog szablony','Zapis w szablony','Mapowanie subdomeny','Adres katalogowy /','Zasób probe.css','Zasób probe.js','Główna domena: index.html','Główna domena: probe.css','Główna domena: probe.js','Główna domena: probe.php','Blokada PHP','Blokada innych rozszerzeń','Katalogi prywatne','Listowanie katalogu','Indeksowanie','CSP izolacja','X-Frame-Options','Cache adresu demo','CORS zasobów','Sprzątanie plików testowych'];
        $states=[];foreach($rows as $row)$states[$row[0]]=$row[1];$ok=true;foreach($required as $name)if(($states[$name]??'')!=='OK')$ok=false;
        $add('Podsumowanie diagnostyki',$ok?'OK':'UWAGA',$ok?'Testy konfiguracji zakończone.':'Wykryto problemy konfiguracji. Raport nie blokuje działania wtyczki; napraw wskazane problemy.');
        $add('Izolacja i iframe','NIE TESTOWANO','Wymaga testu przeglądarkowego oraz konfiguracji serwera. Próby rozszerzeń nie zastępują testu wszystkich handlerów i zakresu cookies.');
        return $rows;
    }
}
