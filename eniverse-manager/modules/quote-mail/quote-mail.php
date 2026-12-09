<?php
/** Eniverse Quote Mail 2.0.0 — preserved quote module. */
if (!defined('ABSPATH')) exit;
require_once __DIR__.'/quote-pdf.php';
require_once __DIR__.'/integration-api.php';

function eniverse_quote_mail_text($value) {
    return esc_html(is_scalar($value) ? (string) $value : '');
}
function eniverse_quote_mail_rows($rows, $mode = 'config') {
    $out = '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;font-size:14px;line-height:1.55">';
    if ($mode === 'price') $out .= '<tr><td style="padding:8px 10px;color:#59636d;font-size:12px;border-bottom:1px solid #dfe3e7">Wybrana pozycja</td><td align="right" style="padding:8px 10px;color:#59636d;font-size:12px;border-bottom:1px solid #dfe3e7">Cena netto</td></tr>';
    foreach (array_slice(is_array($rows) ? $rows : array(), 0, 200) as $row) {
        if (!is_array($row) || !isset($row[0], $row[1])) continue;
        $total = isset($row[3]) && $row[3] === 'total';
        $summary = $row[0] === 'Suma dodatków';
        $promo = $mode === 'price' && isset($row[2]) && strpos($row[2], 'Cena promocyjna; regularna ') === 0;
        $style = $total ? 'background-color:#f0f2f4;' : 'border-bottom:1px solid #e6e9ec;';
        $label = $total ? 'font-weight:bold;color:#101112;' : ($mode === 'price' && !$summary ? 'font-weight:normal;color:#101112;' : 'font-weight:normal;color:#59636d;');
        $size = $total ? 'font-size:20px;' : 'font-size:14px;';
        $out .= '<tr><td valign="middle" width="55%" style="padding:'.($total?'15px':'10px').' 10px;'.$style.$label.'">'.eniverse_quote_mail_text($row[0]).'</td>';
        $out .= '<td align="right" valign="middle" style="padding:'.($total?'15px':'10px').' 10px;'.$style.'">';
        if ($promo) $out .= '<span style="color:#59636d;font-size:13px;text-decoration:line-through">'.eniverse_quote_mail_text(substr($row[2],strlen('Cena promocyjna; regularna '))).'</span><br>';
        $out .= '<strong style="'.$size.'color:'.(($promo || $total || $summary)?'#DD0629':'#101112').';font-weight:bold">'.eniverse_quote_mail_text($row[1]).'</strong>';
        if (!empty($row[2])) $out .= '<br><span style="font-size:12px;color:#59636d;font-weight:normal">'.($promo?'Cena promocyjna':eniverse_quote_mail_text($row[2])).'</span>';
        $out .= '</td></tr>';
    }
    return $out.'</table>';
}
function eniverse_quote_mail_payment_block($title, $rows, $accent = false) {
    if (!$rows) return '';
    $out = '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:separate;margin:0 0 12px"><tr><td bgcolor="#f5f6f7" style="background-color:#f5f6f7;padding:18px;border:1px solid #e6e9ec;border-radius:8px"><div style="font-size:11px;color:#59636d;font-weight:bold;letter-spacing:.5px;margin-bottom:8px">'.esc_html($title).'</div>';
    $out .= '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;font-size:14px;line-height:1.5">';
    foreach ($rows as $row) {
        $total = isset($row[3]) && $row[3] === 'total';
        if ($total) {
            $out .= '<tr><td colspan="2" style="padding:12px 0 0;border-top:1px solid #dce1e5"><div style="font-size:14px;font-weight:normal;color:#101112">'.eniverse_quote_mail_text($row[0]).'</div><div style="font-size:26px;line-height:1.3;font-weight:bold;color:'.($accent?'#DD0629':'#101112').'">'.eniverse_quote_mail_text($row[1]).'</div></td></tr>';
        } else {
            $out .= '<tr><td valign="top" style="padding:6px 12px 6px 0;color:#59636d;font-weight:normal">'.eniverse_quote_mail_text($row[0]).'</td><td align="right" valign="top" style="padding:6px 0;color:#101112;font-weight:bold">'.eniverse_quote_mail_text($row[1]).'</td></tr>';
        }
    }
    return $out.'</table></td></tr></table>';
}
function eniverse_quote_mail_payments($rows) {
    $deposit = $launch = $later = array();
    foreach ($rows as $row) {
        $label = $row[0];
        if (strpos($label,'Rozpoczęcie projektu') === 0) $deposit[] = $row;
        elseif (strpos($label,'Kolejne ') === 0 || strpos($label,'Płatność za pakiet — okres ') === 0 || strpos($label,'Łączna opłata miesięczna podczas') === 0) $later[] = $row;
        else $launch[] = $row;
    }
    $index = 1;
    $out = '';
    if ($deposit) $out .= eniverse_quote_mail_payment_block(sprintf('%02d / ROZPOCZĘCIE PROJEKTU',$index++),$deposit,true);
    if ($launch) $out .= eniverse_quote_mail_payment_block(sprintf('%02d / URUCHOMIENIE STRONY',$index++),$launch,true);
    if ($later) $out .= eniverse_quote_mail_payment_block(sprintf('%02d / KOLEJNE PŁATNOŚCI',$index),$later,true);
    return $out;
}
function eniverse_quote_mail_cards($rows) {
    $out = '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:separate;border-spacing:6px;margin:0 -6px">';
    foreach (array_chunk(array_slice($rows,0,20), 2) as $pair) {
        $out .= '<tr>';
        foreach ($pair as $row) {
            $out .= '<td width="50%" valign="top" style="background-color:#f5f6f7;padding:14px"><div style="font-size:12px;color:#59636d">'.eniverse_quote_mail_text($row[0]).'</div><div style="font-size:21px;font-weight:bold;color:'.($row[0]==='Pakiet'||$row[0]==='Okres umowy'?'#101112':'#DD0629').'">'.eniverse_quote_mail_text($row[1]).'</div></td>';
        }
        if (count($pair)===1) $out .= '<td width="50%"></td>';
        $out .= '</tr>';
    }
    return $out.'</table>';
}
function eniverse_quote_mail_section($title, $rows, $mode = 'config') {
    if (!is_array($rows) || !$rows) return '';
    return '<h2 style="font-size:20px;line-height:1.3;margin:30px 0 12px;color:#101112">'.esc_html($title).'</h2>'.eniverse_quote_mail_rows($rows,$mode);
}
function eniverse_quote_mail_list($items) {
    $out = '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;font-size:14px;line-height:1.55">';
    foreach (array_slice(is_array($items) ? $items : array(), 0, 200) as $item) {
        if (is_scalar($item) && (string)$item !== '') $out .= '<tr><td valign="top" width="22" style="padding:4px 6px 4px 0;color:#DD0629;font-weight:bold">&#10003;</td><td valign="top" style="padding:4px 0;color:#101112">'.eniverse_quote_mail_text($item).'</td></tr>';
    }
    return $out.'</table>';
}
function eniverse_quote_mail_render($model, $posted, $agency, $pdf_lead = false) {
    $package = eniverse_quote_mail_text($model['package']);
    $subscription = !empty($model['subscription']);
    $body = '<div style="background-color:#f5f6f7;padding:12px 0"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:800px;margin:0 auto;background-color:#ffffff;font-family:Arial,Helvetica,sans-serif;color:#101112;font-size:15px;line-height:1.55"><tr><td style="padding:24px">';
    $body .= '<div style="font-size:28px;font-weight:bold;letter-spacing:-1px">eniverse<span style="color:#DD0629">.</span></div><div style="border-top:3px solid #DD0629;margin:12px 0 22px"></div>';
    $body .= '<div style="color:#DD0629;font-size:11px;font-weight:bold;letter-spacing:1px">'.($agency?($pdf_lead?'NOWY LEAD – PDF':'NOWE ZAPYTANIE'):'TWOJA INDYWIDUALNA KONFIGURACJA').'</div>';
    $heading = $agency ? ($pdf_lead?'Pobranie wyceny PDF':'Zapytanie o stronę internetową') : ($subscription && $model['billing']==='monthly' ? 'Twoja strona internetowa bez dużej inwestycji na start.' : ($subscription?'Twoja strona internetowa w atrakcyjnej cenie.':'Twój projekt zaczyna się tutaj.'));
    $body .= '<h1 style="font-size:25px;line-height:1.25;margin:10px 0 20px">'.esc_html($heading).'</h1>';
    if ($agency) {
        $body .= eniverse_quote_mail_cards($model['highlights']);
        $contact = array(array($pdf_lead?'Imię i nazwisko':'Imię i nazwisko / Firma',$posted['client_name']??''),array('Adres e-mail',$posted['client_email']??''));
        if (!empty($posted['client_phone'])) $contact[] = array('Telefon',$posted['client_phone']);
        if (!$pdf_lead) {
            $contact[] = array('Posiada stronę internetową',$posted['has_site']??'');
            if (!empty($posted['existing_site_url'])) $contact[] = array('Adres obecnej strony',$posted['existing_site_url']);
        }
        $body .= eniverse_quote_mail_section('01. Dane klienta',$contact);
    } else {
        $body .= $pdf_lead?'<p>Dzień dobry,</p><p>Dziękujemy za zainteresowanie naszą ofertą. W załączniku przesyłamy indywidualną wycenę przygotowaną za pomocą kalkulatora Eniverse.</p>':'<p>Dzień dobry,</p><p>Dziękujemy za zainteresowanie usługami Eniverse i skorzystanie z naszego kalkulatora. Poniżej znajdziesz podsumowanie Twojej konfiguracji, szczegółową wycenę oraz harmonogram płatności.</p>';
        $body .= '<div style="background-color:#f5f6f7;padding:20px;margin:20px 0"><div style="font-size:11px;color:#59636d;font-weight:bold">TWÓJ WYBRANY PAKIET</div><div style="font-size:24px;font-weight:bold">'.$package.'</div><div style="font-size:30px;color:#DD0629;font-weight:bold;margin:10px 0">'.eniverse_quote_mail_text($model['hero']).'</div><div>'.eniverse_quote_mail_text($model['heroNote']).'</div>';
        if ($subscription) {
            foreach ($model['config'] as $row) {
                if ($row[0]==='Okres umowy') $body .= '<div style="margin-top:8px;font-size:13px;color:#59636d">Umowa na '.eniverse_quote_mail_text($row[1]).'</div>';
            }
            foreach ($model['highlights'] as $row) {
                if (is_array($row) && isset($row[0],$row[1]) && in_array($row[0],$model['billing']==='annual'?array('Usługi miesięczne','Usługi roczne'):array('Rata pakietu i dodatków','Usługi miesięczne','Usługi roczne'),true)) $body .= '<div style="margin-top:10px"><strong>'.eniverse_quote_mail_text($row[1]).'</strong> — '.eniverse_quote_mail_text($row[0]).($row[0]==='Rata pakietu i dodatków'?'':' od uruchomienia').'.</div>';
            }
        }
        $body .= '</div>';
    }
    $body .= eniverse_quote_mail_section($agency?'02. Wybrana konfiguracja':'Twój wybrany zakres',$model['config']);
    $body .= eniverse_quote_mail_section($agency?'03. Wycena pakietu i dodatków':'Twoja wycena',$model['project'],'price');
    if (!empty($model['cyc'])) {
        $body .= eniverse_quote_mail_section($agency?'04. Wybrane usługi cykliczne i uruchomienie':'Twoje dodatkowe usługi',$model['cyc'],'price');
        $body .= '<p style="font-size:13px;color:#59636d">Za dodatkowe usługi płacisz dopiero od momentu uruchomienia strony internetowej.</p>';
    }
    $body .= '<h2 style="font-size:20px;margin:30px 0 12px">'.($agency?'Harmonogram płatności':'Jak wygląda rozliczenie?').'</h2>';
    if (!empty($model['depositNote'])) $body .= '<p style="border-left:3px solid #DD0629;padding-left:12px">'.eniverse_quote_mail_text($model['depositNote']).'</p>';
    $body .= eniverse_quote_mail_payments($model['payments']);
    if (!empty($model['included'])) $body .= '<h2 style="font-size:20px;margin:30px 0 12px">'.($agency?'Pozostały zakres w cenie pakietu':'Co zawiera Twój pakiet?').'</h2>'.eniverse_quote_mail_list($model['included']);
    $body .= '<p style="font-size:12px;color:#59636d;border-top:1px solid #e6e9ec;padding-top:12px">Wszystkie podane ceny są kwotami netto. Należy doliczyć 23% VAT.</p>';
    if ($pdf_lead) $body .= '<p style="font-size:13px;border-left:3px solid #DD0629;padding-left:12px">Oferta jest ważna przez 30 dni od daty wygenerowania, do <strong>'.eniverse_quote_mail_text($model['valid_until']??'').'</strong>.</p>';
    if ($pdf_lead && !$agency) {
        $body .= '<p>W przypadku dodatkowych pytań pozostajemy do Twojej dyspozycji.</p><p>Pozdrawiamy,<br><strong>Zespół Eniverse</strong></p>';
    } elseif (!$agency) {
        $body .= '<h2 style="font-size:20px;margin:30px 0 12px">Co dalej?</h2><p>Skontaktujemy się z Tobą, aby omówić szczegóły projektu, doprecyzować zakres realizacji i odpowiedzieć na Twoje pytania.</p><p>Przesłana konfiguracja jest wstępną wyceną i nie stanowi zobowiązania do zakupu.</p><p><a href="https://eniverse.pl/" style="display:inline-block;background-color:#101112;color:#ffffff;padding:12px 20px;text-decoration:none;font-weight:bold">Poznaj bliżej Eniverse</a></p><p>Pozdrawiamy,<br><strong>Zespół Eniverse</strong></p>';
    }
    $body .= '<p style="border-top:1px solid #e6e9ec;padding-top:12px;color:#59636d;font-size:12px">Eniverse — Agencja interaktywna<br>eniverse.pl<br>'.($agency?'Wiadomość wygenerowana automatycznie przez kalkulator.':'').'</p></td></tr></table></div>';
    return $body;
}
/* PDF Lead client: short branded message. The entire quote stays in the attachment. */
function eniverse_quote_pdf_client_message($model) {
    $body = '<div style="background-color:#f5f6f7;padding:12px 0"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:800px;margin:0 auto;background-color:#ffffff;font-family:Arial,Helvetica,sans-serif;color:#101112;font-size:15px;line-height:1.55"><tr><td style="padding:24px">';
    $body .= '<div style="font-size:28px;font-weight:bold;letter-spacing:-1px">eniverse<span style="color:#DD0629">.</span></div><div style="border-top:3px solid #DD0629;margin:12px 0 22px"></div>';
    $body .= '<h1 style="font-size:25px;line-height:1.25;margin:10px 0 20px">Twoja indywidualna wycena</h1>';
    $body .= '<p>Dzień dobry,</p><p>Dziękujemy za zainteresowanie naszą ofertą.</p>';
    $body .= '<p>W załączniku przesyłamy indywidualną wycenę strony internetowej, przygotowaną na podstawie wybranych przez Państwa opcji w kalkulatorze Eniverse.</p>';
    $body .= '<p>Oferta jest ważna przez 30 dni od daty jej wygenerowania'.(!empty($model['valid_until'])?' (do <strong>'.eniverse_quote_mail_text($model['valid_until']).'</strong>)':'').'.</p>';
    $body .= '<p>W przypadku dodatkowych pytań pozostajemy do Państwa dyspozycji.</p><p>Pozdrawiamy,<br><strong>Zespół Eniverse</strong><br><a href="https://eniverse.pl/" style="color:#DD0629">www.eniverse.pl</a></p>';
    $body .= '<p style="border-top:1px solid #e6e9ec;padding-top:12px;color:#59636d;font-size:12px">Eniverse — Agencja interaktywna<br>eniverse.pl</p></td></tr></table></div>';
    return $body;
}
/* PDF Lead agency: contact notification only; the detailed offer is attached. */
function eniverse_quote_pdf_agency_message($posted) {
    $name=eniverse_quote_mail_text($posted['client_name']??'');
    $email=eniverse_quote_mail_text($posted['client_email']??'');
    $phone=eniverse_quote_mail_text($posted['client_phone']??'');
    $body = '<div style="background-color:#f5f6f7;padding:12px 0"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:800px;margin:0 auto;background-color:#ffffff;font-family:Arial,Helvetica,sans-serif;color:#101112;font-size:15px;line-height:1.55"><tr><td style="padding:24px">';
    $body .= '<div style="font-size:28px;font-weight:bold;letter-spacing:-1px">eniverse<span style="color:#DD0629">.</span></div><div style="border-top:3px solid #DD0629;margin:12px 0 22px"></div>';
    $body .= '<div style="color:#DD0629;font-size:11px;font-weight:bold;letter-spacing:1px">NOWY LEAD – PDF</div><h1 style="font-size:25px;line-height:1.25;margin:10px 0 20px">Nowa wycena PDF</h1>';
    $body .= '<p>Klient <strong>'.$name.'</strong> wygenerował wycenę za pomocą kalkulatora Eniverse i skorzystał z opcji otrzymania pliku PDF.</p>';
    $body .= '<div style="background-color:#f5f6f7;padding:16px 20px;margin:18px 0"><div style="font-size:12px;color:#59636d;font-weight:bold;margin-bottom:8px">DANE KONTAKTOWE KLIENTA</div><strong>'.$name.'</strong><br>E-mail: '.$email.'<br>Telefon: '.$phone.'</div>';
    $body .= '<p>Pełna wycena wraz z konfiguracją znajduje się w załączonym pliku PDF.</p>';
    $body .= '<p style="border-top:1px solid #e6e9ec;padding-top:12px;color:#59636d;font-size:12px">Eniverse — Agencja interaktywna<br>eniverse.pl<br>Wiadomość wygenerowana automatycznie przez kalkulator.</p></td></tr></table></div>';
    return $body;
}
function eniverse_quote_mail_components($components, $form, $mail = null) {
    $body = isset($components['body']) ? $components['body'] : '';
    // Sprawdź zapisany szablon zamiast danych przesłanych przez klienta.
    if (!is_object($mail) || !method_exists($mail,'name') || !is_object($form) || !method_exists($form,'prop')) return $components;
    $name = $mail->name();
    if (!in_array($name,array('mail','mail_2','eniverse_quote_copy'),true)) return $components;
    $template = $form->prop($name==='eniverse_quote_copy'?'mail_2':$name);
    if (!is_array($template) || empty($template['use_html'])) return $components;
    $template_body = (string)($template['body']??'');
    $mode=eniverse_quote_form_mode($form);
    if ($mode==='pdf') {
        if (!in_array($name,array('mail','mail_2'),true) || empty($GLOBALS['eniverse_quote_pdf_model']) || empty($GLOBALS['eniverse_quote_pdf_file']) || !is_readable($GLOBALS['eniverse_quote_pdf_file'])) return $components;
        $model=$GLOBALS['eniverse_quote_pdf_model'];
        if (!class_exists('WPCF7_Submission')) return $components;
        $submission=WPCF7_Submission::get_instance();
        if (!$submission) return $components;
        $components['body']=$name==='mail'
            ? eniverse_quote_pdf_agency_message($submission->get_posted_data())
            : eniverse_quote_pdf_client_message($model);
        $components['attachments']=array_values(array_unique(array_merge((array)($components['attachments']??array()),array($GLOBALS['eniverse_quote_pdf_file']))));
        return $components;
    }
    if ($mode!=='inquiry') return $components;
    $agency = $name==='mail' && strpos($template_body,'ENIVERSE_QUOTE_AGENCY_V1') !== false;
    $client = in_array($name,array('mail_2','eniverse_quote_copy'),true) && strpos($template_body,'ENIVERSE_QUOTE_CLIENT_V1') !== false;
    if (!$agency && !$client) return $components;
    // Jedynie szablony z jawnym znacznikiem; bez zmian odbiorcy, nagłówków i ochrony CF7.
    $components['body'] = str_replace(array('ENIVERSE_QUOTE_AGENCY_V1','ENIVERSE_QUOTE_CLIENT_V1'),'', $body);
    if (!class_exists('WPCF7_Submission')) return $components;
    $submission = WPCF7_Submission::get_instance();
    if (!$submission) return $components;
    $posted = $submission->get_posted_data();
    $encoded = $posted['quote_layout'] ?? '';
    if (!is_string($encoded) || strlen($encoded)>60000 || $encoded==='') return $components;
    $decoded = base64_decode($encoded,true);
    if ($decoded===false) return $components;
    $model = json_decode($decoded,true,32);
    if (!is_array($model) || ($model['v']??null)!==1) return $components;
    foreach (array('package','billing','hero','heroNote','depositNote') as $key) if (!isset($model[$key]) || !is_string($model[$key])) return $components;
    foreach (array('config','project','cyc','payments','included','highlights') as $key) if (!isset($model[$key]) || !is_array($model[$key])) return $components;
    if (!in_array($model['billing'],array('project','annual','monthly'),true)) return $components;
    foreach (array('config','project','cyc','payments','highlights') as $key) {
        foreach ($model[$key] as $row) {
            if (!is_array($row) || !isset($row[0],$row[1]) || !is_string($row[0]) || !is_string($row[1])) return $components;
            if (isset($row[2]) && !is_string($row[2])) return $components;
        }
    }
    $components['body'] = eniverse_quote_mail_render($model,$posted,$agency);
    if (!empty($GLOBALS['eniverse_quote_pdf_file']) && is_readable($GLOBALS['eniverse_quote_pdf_file'])) {
        $components['attachments'] = array_values(array_unique(array_merge((array)$components['attachments'],array($GLOBALS['eniverse_quote_pdf_file']))));
    }
    return $components;
}
add_filter('wpcf7_mail_components','eniverse_quote_mail_components',20,3);

/* Only the configured Eniverse quote form, and only after CF7 validates it. */
function eniverse_quote_form_mode($form) {
    $mail=$form->prop('mail');$client=$form->prop('mail_2');
    if (!is_array($mail) || empty($mail['use_html']) || !is_array($client) || empty($client['active']) || empty($client['use_html'])) return '';
    $a=(string)($mail['body']??'');$b=(string)($client['body']??'');
    $inquiry=strpos($a,'ENIVERSE_QUOTE_AGENCY_V1')!==false && strpos($b,'ENIVERSE_QUOTE_CLIENT_V1')!==false;
    $pdf=strpos($a,'ENIVERSE_PDF_AGENCY_V1')!==false && strpos($b,'ENIVERSE_PDF_CLIENT_V1')!==false;
    if ($inquiry && !$pdf && strpos($a,'ENIVERSE_PDF_AGENCY_V1')===false && strpos($b,'ENIVERSE_PDF_CLIENT_V1')===false) return 'inquiry';
    if ($pdf && !$inquiry && strpos($a,'ENIVERSE_QUOTE_AGENCY_V1')===false && strpos($b,'ENIVERSE_QUOTE_CLIENT_V1')===false) return 'pdf';
    return '';
}
function eniverse_quote_is_form($form) {return eniverse_quote_form_mode($form)==='inquiry';}
function eniverse_quote_prepare_pdf($form,&$abort,$submission) {
    if ($abort) return;
    $mode=eniverse_quote_form_mode($form);
    if ($mode==='') {
        foreach (array('mail','mail_2') as $key) {
            $template=$form->prop($key);$body=is_array($template)?(string)($template['body']??''):'';
            foreach (array('ENIVERSE_QUOTE_AGENCY_V1','ENIVERSE_QUOTE_CLIENT_V1','ENIVERSE_PDF_AGENCY_V1','ENIVERSE_PDF_CLIENT_V1') as $marker)
                if (strpos($body,$marker)!==false) {$abort=true;return;}
        }
        return;
    }
    $posted=$submission->get_posted_data();
    $model=eniverse_quote_pdf_model($posted['quote_layout']??'');
    if (!$model || !function_exists('wpcf7_upload_tmp_dir')) {$abort=true;return;}
    $name=$posted['client_name']??'';$phone=$posted['client_phone']??'';$email=$posted['client_email']??'';
    if (!is_string($name)||!is_string($phone)||!is_string($email)) {$abort=true;return;}
    $name=trim(sanitize_text_field($name));$phone=trim(sanitize_text_field($phone));$email=trim($email);
    if ($mode==='pdf') {
        $digits=preg_replace('/[^0-9]/','',$phone);
        if ($name===''||strlen($name)>640||strlen($phone)>40||!preg_match('/^[+0-9 ()-]+$/D',$phone)||strlen($digits)<7||strlen($digits)>15||strlen($email)>254||!is_email($email)||!empty($posted['quote_copy_email'])) {$abort=true;return;}
        // Additional per-recipient duplicate/rate limit; CF7 validation and spam checks stay active.
        $limit='eni_pdf_'.hash_hmac('sha256',strtolower($email),wp_salt('nonce'));
        if (get_transient($limit)) {$abort=true;return;}
    }
    $now=new DateTimeImmutable('now',new DateTimeZone('Europe/Warsaw'));
    $model['quote_date']=$now->format('d.m.Y');
    $model['valid_until']=$now->modify('+30 days')->format('d.m.Y');
    $model['quote_contact']=array('name'=>$name,'phone'=>$phone,'email'=>$email);
    $GLOBALS['eniverse_quote_pdf_model']=$model;
    $dir=trailingslashit(wpcf7_upload_tmp_dir()).'eniverse-'.wp_generate_password(24,false,false);
    if (!wp_mkdir_p($dir)) {$abort=true;return;}
    $path=trailingslashit($dir).eniverse_quote_pdf_filename($model);
    register_shutdown_function(function()use($path,$dir){if(is_file($path))@unlink($path);if(is_dir($dir))@rmdir($dir);});
    $pdf=eniverse_quote_pdf_generate($model);
    if (@file_put_contents($path,$pdf,LOCK_EX)!==strlen($pdf)) {$abort=true;return;}
    $GLOBALS['eniverse_quote_pdf_file']=$path;
    if ($mode==='pdf') set_transient($limit,1,60);
}
add_action('wpcf7_before_send_mail','eniverse_quote_prepare_pdf',20,3);
function eniverse_quote_extra_recipient($mails,$form) {
    if (!eniverse_quote_is_form($form) || empty($mails['mail_2']) || empty($GLOBALS['eniverse_quote_pdf_file'])) return $mails;
    $submission=WPCF7_Submission::get_instance();if (!$submission) return $mails;
    $data=$submission->get_posted_data();
    $email=$data['quote_copy_email']??'';
    if (!is_string($email) || !is_email($email) || strcasecmp($email,(string)($data['client_email']??''))===0) return $mails;
    $copy=$mails['mail_2'];$copy['recipient']=$email;
    $mails['eniverse_quote_copy']=$copy;
    return $mails;
}
add_filter('wpcf7_additional_mail','eniverse_quote_extra_recipient',20,2);
