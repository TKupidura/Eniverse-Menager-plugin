<?php
if (!defined('ABSPATH')) exit;
require_once __DIR__ . '/static-diagnostics.php';

/** Read-only, administrator-only environment checks. No installation or remote code. */
final class ETM_Diagnostics {
    public static function init() {
        add_action('admin_menu', [__CLASS__, 'menu']);
    }
    public static function menu() {
        add_submenu_page('admin.php', 'Diagnostyka Eniverse', 'Diagnostyka', 'manage_options', 'etm-diagnostics', [__CLASS__, 'page']);
    }
    private static function available($name) {
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        return function_exists($name) && is_callable($name) && !in_array($name, $disabled, true);
    }
    private static function run($args) {
        // Fixed arguments only. No shell and no request-controlled command.
        if (!self::available('proc_open')) return [false, 'proc_open niedostępne', false];
        $proc = null; $pipes = [];
        try {
            $proc = @proc_open($args, [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, null, null, ['bypass_shell'=>true]);
            if (!is_resource($proc)) return [false, 'Nie można uruchomić procesu', false];
            fclose($pipes[0]); unset($pipes[0]);
            stream_set_blocking($pipes[1], false); stream_set_blocking($pipes[2], false);
            $out = ''; $deadline = microtime(true)+2; $exit = -1; $timed = false;
            do {
                foreach ([1,2] as $i) { $chunk = fread($pipes[$i], 4096); if (is_string($chunk)) $out = substr($out.$chunk, 0, 4096); }
                $status = proc_get_status($proc);
                if (!$status['running']) { $exit = $status['exitcode']; break; }
                if (microtime(true)>=$deadline) { $timed=true; @proc_terminate($proc, 9); break; }
                usleep(20000);
            } while (true);
            foreach ([1,2] as $i) { $chunk = fread($pipes[$i], 4096); if (is_string($chunk)) $out = substr($out.$chunk, 0, 4096); }
            // Only expose a short version number, not paths or raw system errors.
            preg_match('/\b[vV]?\d+\.\d+(?:\.\d+){0,2}\b/', $out, $match);
            return [$exit===0 && !$timed, $timed?'Przekroczono limit czasu':($exit===0?($match[0]??'Polecenie działa'):'Nie uruchomiono polecenia'), $timed];
        } catch (Throwable $e) { return [false, 'Uruchomienie zablokowane lub niedostępne', false]; }
        finally {
            foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
            if (is_resource($proc)) { @proc_terminate($proc); @proc_close($proc); }
        }
    }
    private static function checks() {
        $rows=[];
        $add=static function($name,$state,$detail) use (&$rows){$rows[]=[$name,$state,$detail];};
        $add('PHP',version_compare(PHP_VERSION,'7.4','>=')?'OK':'BRAK',PHP_VERSION);
        foreach (['exec','shell_exec','proc_open'] as $fn) $add($fn.'()',self::available($fn)?'OK':'BRAK',self::available($fn)?'Funkcja dostępna; nie oznacza zgody na uruchamianie przeglądarki.':'Funkcja wyłączona lub niedostępna.');
        if (self::available('proc_open')) {
            $node=self::run(['node','--version']);
            $add('Node.js',$node[0]?'OK':'NIEPOTWIERDZONE',$node[1]);
            $browser=null;
            foreach (['chromium','chromium-browser','google-chrome','google-chrome-stable'] as $bin) {
                $result=self::run([$bin,'--version']);
                if ($result[0]) { $browser=$bin.' '.$result[1]; break; }
                if ($result[2]) break;
            }
            $add('Chromium / Chrome',$browser?'OK':'NIEPOTWIERDZONE',$browser?:'Nie znaleziono działającego polecenia w PATH PHP.');
            $add('Playwright / renderowanie','NIE TESTOWANO','Sam numer wersji przeglądarki nie potwierdza działania sandboxa ani screenshotów.');
        } else {
            foreach (['Node.js','Chromium / Chrome','Playwright / renderowanie'] as $name) $add($name,'NIE TESTOWANO','Brak dostępnego proc_open; możliwa osobna weryfikacja przez SSH.');
        }
        $add('GD',extension_loaded('gd')?'OK':'BRAK',extension_loaded('gd')?'Rozszerzenie załadowane.':'Rozszerzenie niedostępne.');
        $add('Imagick',class_exists('Imagick')?'OK':'BRAK',class_exists('Imagick')?'Klasa dostępna.':'Klasa niedostępna.');
        $gdwebp=function_exists('imagewebp') && function_exists('imagetypes') && defined('IMG_WEBP') && (imagetypes() & IMG_WEBP);
        $imwebp=false;
        if (class_exists('Imagick')) { try {$imwebp=(bool) Imagick::queryFormats('WEBP');}catch(Throwable $e){} }
        $add('WebP',($gdwebp||$imwebp)?'OK':'NIEPOTWIERDZONE','GD: '.($gdwebp?'tak':'nie').'; Imagick: '.($imwebp?'tak':'nie').'. Obsługa formatu, nie test kodowania.');
        $add('ZipArchive',class_exists('ZipArchive')?'OK':'BRAK',class_exists('ZipArchive')?'Dostępne.':'Niedostępne.');
        $u=wp_upload_dir(null,false,true); $w=false;
        if (empty($u['error']) && is_dir($u['basedir'])) {
            $file=trailingslashit($u['basedir']).'etm-diagnostic-'.wp_generate_uuid4().'.txt';
            $fp=@fopen($file,'xb');
            if ($fp) { $w=fwrite($fp,'ETM')===3; fclose($fp); $w=@unlink($file)&&$w; }
        }
        $add('Zapis w uploads',$w?'OK':'NIEPOTWIERDZONE',$w?'Utworzono i usunięto plik testowy.':'Nie udało się potwierdzić zapisu i usunięcia pliku testowego.');
        $add('Limity PHP','INFO','memory_limit: '.ini_get('memory_limit').'; max_execution_time: '.ini_get('max_execution_time').' s; upload_max_filesize: '.ini_get('upload_max_filesize').'; post_max_size: '.ini_get('post_max_size'));
        // Explicit administrator action; no personal data or template URLs sent.
        $response=wp_safe_remote_get('https://api.wordpress.org/core/version-check/1.7/', ['timeout'=>5,'redirection'=>0,'limit_response_size'=>1024,'user-agent'=>'Eniverse-Diagnostics/1.2.2','headers'=>['Accept'=>'application/json']]);
        $code=is_wp_error($response)?0:wp_remote_retrieve_response_code($response);
        $add('Połączenie HTTPS wychodzące',($code>=200&&$code<300)?'OK':'NIEPOTWIERDZONE',$code?'api.wordpress.org: HTTP '.$code:'Brak odpowiedzi testowej. Nie testowano konkretnego API screenshotów.');
        return $rows;
    }
    public static function page() {
        if (!current_user_can('manage_options')) wp_die('Brak uprawnień.');
        $rows=[];
        if (isset($_POST['etm_diagnostic_run'])) {
            check_admin_referer('etm_diagnostic_run');
            $rows=self::checks();
        } elseif (isset($_POST['etm_static_diagnostic_run'])) {
            check_admin_referer('etm_static_diagnostic_run');
            $rows=ETM_Static_Diagnostics::checks();
        }
        echo '<div class="wrap"><h1>Eniverse — Diagnostyka</h1><p>Sprawdź środowisko PHP przed wdrożeniem automatycznych miniatur. Test nie zmienia szablonów ani ustawień. Uruchamia krótkie polecenia wersji i jedno połączenie HTTPS do api.wordpress.org.</p><form method="post">';
        wp_nonce_field('etm_diagnostic_run');
        submit_button('Przeprowadź diagnostykę serwera','primary','etm_diagnostic_run');
        echo '</form><h2>Diagnostyka subdomeny szablony.eniverse.pl</h2><p>Test zapisuje tymczasowe pliki HTML, CSS, JS i nieszkodliwe znaczniki, sprawdza ich dostępność przez HTTPS i usuwa je. Diagnostyka jest opcjonalnym narzędziem serwisowym. Wynik nie blokuje importu ani edycji. Błędy bezpieczeństwa należy naprawić przed udostępnianiem demo. Nie zmienia .htaccess, ustawień ani istniejących projektów. Uruchom tylko jeśli subdomena jest już podłączona.</p><form method="post">';
        wp_nonce_field('etm_static_diagnostic_run');
        submit_button('Sprawdź subdomenę i katalog szablony','secondary','etm_static_diagnostic_run');
        echo '</form>';
        if ($rows) {
            echo '<table class="widefat striped" style="max-width:1000px"><thead><tr><th>Test</th><th>Status</th><th>Szczegóły</th></tr></thead><tbody>';
            $report=['Eniverse Diagnostics 2.2.0'];
            foreach ($rows as $row) {
                echo '<tr><td>'.esc_html($row[0]).'</td><td><strong>'.esc_html($row[1]).'</strong></td><td>'.esc_html($row[2]).'</td></tr>';
                $report[]=implode(' | ',$row);
            }
            echo '</tbody></table><h2>Raport do skopiowania</h2><textarea readonly rows="16" class="large-text code" style="max-width:1000px">'.esc_textarea(implode("\n",$report)).'</textarea><p>Wyniki dotyczą środowiska PHP obsługującego WordPress, niekoniecznie sesji SSH. Nie wykonano zrzutu ekranu ani testu pełnego uruchomienia przeglądarki.</p>';
        }
        echo '</div>';
    }
}
