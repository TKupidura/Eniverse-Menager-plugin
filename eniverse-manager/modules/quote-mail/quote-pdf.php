<?php
if (!defined('ABSPATH')) exit;

/* A4 PDF, no HTML execution, fonts or remote asset downloads. */
function eniverse_quote_pdf_model($encoded) {
    if (!is_string($encoded) || strlen($encoded)>60000 || $encoded==='') return null;
    $raw=base64_decode($encoded,true);
    if ($raw===false) return null;
    $m=json_decode($raw,true,32);
    if (!is_array($m) || ($m['v']??null)!==1 || !in_array($m['billing']??'',array('project','annual','monthly'),true)) return null;
    foreach (array('package','hero','heroNote','depositNote') as $k)
        if (!isset($m[$k]) || !is_string($m[$k]) || strlen($m[$k])>2000) return null;
    if (strlen($m['package'])>100 || strlen($m['hero'])>250 || strlen($m['heroNote'])>500) return null;
    foreach (array('config','project','cyc','payments','highlights') as $k) {
        if (!isset($m[$k]) || !is_array($m[$k]) || count($m[$k])>150) return null;
        foreach ($m[$k] as $r) {
            if (!is_array($r) || !isset($r[0],$r[1]) || !is_string($r[0]) || !is_string($r[1]) || strlen($r[0])>2000 || strlen($r[1])>2000) return null;
            if (isset($r[2]) && (!is_string($r[2]) || strlen($r[2])>2000)) return null;
        }
    }
    if (!isset($m['included']) || !is_array($m['included']) || count($m['included'])>150) return null;
    foreach ($m['included'] as $s) if (!is_string($s) || strlen($s)>2000) return null;
    return $m;
}
class Eniverse_Quote_PDF {
    private $pages=array(), $s='', $y=0, $date='', $valid_until='';
    private $special=array('Ą'=>'Aogonek','ą'=>'aogonek','Ć'=>'Cacute','ć'=>'cacute','Ę'=>'Eogonek','ę'=>'eogonek','Ł'=>'Lslash','ł'=>'lslash','Ń'=>'Nacute','ń'=>'nacute','Ó'=>'Oacute','ó'=>'oacute','Ś'=>'Sacute','ś'=>'sacute','Ź'=>'Zacute','ź'=>'zacute','Ż'=>'Zdotaccent','ż'=>'zdotaccent','–'=>'endash','—'=>'emdash','×'=>'multiply','„'=>'quotedblbase','”'=>'quotedblright','“'=>'quotedblleft','’'=>'quoteright','…'=>'ellipsis','•'=>'bullet','é'=>'eacute','ü'=>'udieresis','ö'=>'odieresis','ä'=>'adieresis','ß'=>'germandbls','á'=>'aacute','č'=>'ccaron','ř'=>'rcaron','š'=>'scaron','ž'=>'zcaron');
    private $codes=array(), $unicode=array();
    public function __construct($date='', $valid_until='') {
        $this->date=is_string($date)&&preg_match('/^\d{2}\.\d{2}\.\d{4}$/D',$date)?$date:'';
        $this->valid_until=is_string($valid_until)&&preg_match('/^\d{2}\.\d{2}\.\d{4}$/D',$valid_until)?$valid_until:'';
        $i=128;
        foreach ($this->special as $ch=>$glyph) { $this->codes[$ch]=$i; $this->unicode[$i]=$ch; $i++; }
        $this->page();
    }
    private function clean($s) {
        return trim(preg_replace('/\s+/u',' ',(string)$s)??'');
    }
    private function hex($s) {
        $out='';
        foreach (preg_split('//u',$this->clean($s),-1,PREG_SPLIT_NO_EMPTY)?:array() as $ch) {
            if (isset($this->codes[$ch])) $out.=chr($this->codes[$ch]);
            elseif (strlen($ch)===1 && ord($ch)>=32 && ord($ch)<=126) $out.=$ch;
            else { $ascii=function_exists('iconv')?@iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$ch):false; $out.=is_string($ascii)&&$ascii!==''?preg_replace('/[^\x20-\x7e]/','?',$ascii):'?'; }
        }
        return strtoupper(bin2hex($out));
    }
    private function width($s,$size,$bold=false) {
        static $regular=null,$heavy=null;
        if ($regular===null) {
            $regular=explode(',','278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584');
            $heavy=explode(',','278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584');
        }
        $map=array('Ą'=>'A','ą'=>'a','Ć'=>'C','ć'=>'c','Ę'=>'E','ę'=>'e','Ł'=>'L','ł'=>'l','Ń'=>'N','ń'=>'n','Ó'=>'O','ó'=>'o','Ś'=>'S','ś'=>'s','Ź'=>'Z','ź'=>'z','Ż'=>'Z','ż'=>'z','×'=>'+','—'=>'MM','–'=>'M','•'=>'o','„'=>'"','”'=>'"','“'=>'"','’'=>"'",'…'=>'...');
        $s=strtr($s,$map);$sum=0;$widths=$bold?$heavy:$regular;
        foreach (preg_split('//u',trim($s),-1,PREG_SPLIT_NO_EMPTY)?:array() as $ch) $sum+=strlen($ch)===1?($widths[ord($ch)-32]??650):650;
        return $sum*$size/1000;
    }
    private function wrap($s,$size,$max) {
        $lines=array();$line='';
        foreach (explode(' ',$this->clean($s)) as $word) {
            if ($word==='') continue;
            $candidate=$line===''?$word:$line.' '.$word;
            if ($this->width($candidate,$size,true)<=$max) {$line=$candidate;continue;}
            if ($line!=='') {$lines[]=$line;$line='';}
            foreach (preg_split('//u',$word,-1,PREG_SPLIT_NO_EMPTY)?:array() as $ch) {
                if ($line!=='' && $this->width($line.$ch,$size,true)>$max) {$lines[]=$line;$line='';}
                $line.=$ch;
            }
        }
        if ($line!=='' || !$lines) $lines[]=$line;
        return $lines;
    }
    private function txt($x,$y,$s,$size=10,$bold=false,$color='0.06 0.07 0.08') {
        $this->s.=sprintf("BT /F%d %.2F Tf %s rg 1 0 0 1 %.2F %.2F Tm <%s> Tj ET\n",$bold?2:1,$size,$color,$x,841.89-$y,$this->hex($s));
    }
    private function rect($x,$y,$w,$h,$c) {$this->s.=sprintf("%s rg %.2F %.2F %.2F %.2F re f\n",$c,$x,841.89-$y-$h,$w,$h);}
    // All layout coordinates below use the top of the next content block.
    private function page() {
        if ($this->s!=='') $this->pages[]=$this->s;
        $this->s='';$this->y=88;
        $this->txt(40,47,'eniverse',25,true);
        $this->txt(40+$this->width('eniverse',25,true),47,'.',25,true,'0.867 0.024 0.161');
        $label='WYCENA PROJEKTU';
        $this->txt(555-$this->width($label,10,true),34,$label,10,true);
        if ($this->date!=='') {$label='Data wygenerowania: '.$this->date;$this->txt(555-$this->width($label,9.5),48,$label,9.5,false,'0.30 0.35 0.39');}
        if ($this->valid_until!=='') {$label='Oferta ważna do: '.$this->valid_until;$this->txt(555-$this->width($label,9.5,true),62,$label,9.5,true,'0.867 0.024 0.161');}
        $this->rect(40,72,515,2,'0.867 0.024 0.161');
    }
    private function room($h) {if ($this->y+$h>790 && $this->y>88) $this->page();}
    public function serviceSection() {} // natural page breaks, rather than a fixed threshold
    public function title($s,$keep=24) {
        $this->room(34+$keep);
        $this->y+=11;$this->txt(40,$this->y+14,$s,14,true);
        $this->y+=23;
    }
    public function paragraph($s,$size=10,$color='0.30 0.35 0.39') {
        $leading=$size+5;
        foreach ($this->wrap($s,$size,510) as $line) {
            $this->room($leading+2);$this->txt(40,$this->y+$size,$line,$size,false,$color);$this->y+=$leading;
        }
        $this->y+=5;
    }
    public function contact($contact) {
        $name=$this->wrap($contact['name']??'',12,238);
        $right=array();
        foreach (array('email','phone') as $key) if (!empty($contact[$key]))
            $right=array_merge($right,$this->wrap($contact[$key],10,232));
        $h=29+max(count($name)*16,count($right)*14)+10;
        if ($h>640) {
            $this->title('Oferta przygotowana dla');
            foreach (array('name','email','phone') as $key) if (!empty($contact[$key])) $this->paragraph($contact[$key]);
            return;
        }
        $this->room($h);
        $top=$this->y;
        $this->rect(40,$top,515,$h,'0.96 0.97 0.98');
        $this->txt(53,$top+17,'OFERTA PRZYGOTOWANA DLA',9,true,'0.30 0.35 0.39');
        $yy=$top+29;
        foreach ($name as $line) {$this->txt(53,$yy+11,$line,12,true);$yy+=16;}
        $yy=$top+29;
        foreach ($right as $line) {$this->txt(307,$yy+10,$line,10,false,'0.20 0.24 0.28');$yy+=14;}
        $this->y=$top+$h+16;
    }
    public function hero($m) {
        $package=$this->wrap($m['package'],18,485);$price=$this->wrap($m['hero'],22,485);$note=$this->wrap($m['heroNote'],10.5,485);
        $h=29+count($package)*23+count($price)*28+count($note)*15+12;
        $this->room(49+$h);
        $this->txt(40,$this->y+10,'TWOJA INDYWIDUALNA KONFIGURACJA',9.5,true,'0.867 0.024 0.161');
        $this->txt(40,$this->y+35,'Projekt strony internetowej',22,true);
        $this->y+=49;
        $top=$this->y;
        $this->rect(40,$top,515,$h,'0.95 0.96 0.97');
        $this->txt(54,$top+18,'WYBRANY PAKIET',9,true,'0.30 0.35 0.39');
        $yy=$top+29;
        foreach ($package as $l) {$this->txt(54,$yy+18,$l,18,true);$yy+=23;}
        foreach ($price as $l) {$this->txt(54,$yy+22,$l,22,true,'0.867 0.024 0.161');$yy+=28;}
        foreach ($note as $l) {$this->txt(54,$yy+10.5,$l,10.5);$yy+=15;}
        $this->y=$top+$h+4;
    }
    private function configPair($pair) {
        $cells=array();$h=0;
        foreach ($pair as $r) {
            $label=$this->wrap($r[0],9.5,100);$value=$this->wrap($r[1],9.5,133);
            $cells[]=array($label,$value);$h=max($h,max(count($label),count($value))*13+10);
        }
        return array($cells,$h);
    }
    public function configGrid($rows) {
        foreach (array_chunk($rows,2) as $pair) {
            list($cells,$h)=$this->configPair($pair);
            if ($h>500) {foreach ($pair as $r) $this->paragraph($r[0].': '.$r[1]);continue;}
            $this->room($h);
            foreach ($cells as $i=>$c) {
                $x=40+$i*265;$yy=$this->y+13;
                foreach ($c[0] as $l) {$this->txt($x,$yy,$l,9.5,false,'0.30 0.35 0.39');$yy+=13;}
                $yy=$this->y+13;
                foreach ($c[1] as $l) {$this->txt($x+250-$this->width($l,9.5,true),$yy,$l,9.5,true);$yy+=13;}
                $this->rect($x,$this->y+$h,250,0.5,'0.88 0.90 0.92');
            }
            $this->y+=$h;
        }
        $this->y+=4;
    }
    public function configSection($title,$rows) {
        $first=array_slice($rows,0,2);list(,$h)=$this->configPair($first);
        $this->title($title,$h<=500?$h:35);$this->configGrid($rows);
    }
    private function columnPair($pair) {
        $cells=array();$h=0;
        foreach ($pair as $item) {$lines=$this->wrap($item,9.5,230);$cells[]=$lines;$h=max($h,count($lines)*13+6);}
        return array($cells,$h);
    }
    public function columns($items) {
        foreach (array_chunk($items,2) as $pair) {
            list($cells,$h)=$this->columnPair($pair);
            if ($h>500) {foreach ($pair as $item) $this->paragraph('• '.$item,9.5);continue;}
            $this->room($h);
            foreach ($cells as $i=>$lines) {
                $x=40+$i*265;$yy=$this->y+12;
                $this->txt($x,$yy,'•',9.5,true,'0.867 0.024 0.161');
                foreach ($lines as $l) {$this->txt($x+11,$yy,$l,9.5);$yy+=13;}
            }
            $this->y+=$h;
        }
        $this->y+=6;
    }
    public function scopeSection($title,$items) {
        $height=0;foreach (array_chunk($items,2) as $pair) {list(,$h)=$this->columnPair($pair);$height+=$h;}
        // Keep the entire scope together when it fits on one page.
        $this->title($title,$height<=650?$height:min(55,$height));$this->columns($items);
    }
    public function stage($label,$rows=array()) {
        $h=$this->stageHeight($rows);
        $first=$this->firstRowsHeight($rows);
        $this->room($h<=702?$h:29+$first);
        $this->y+=7;$this->rect(40,$this->y,515,22,'0.95 0.96 0.97');
        $this->txt(49,$this->y+15,$label,9.5,true,'0.30 0.35 0.39');$this->y+=22;
    }
    private function rowParts($r) {
        $total=($r[3]??'')==='total';$size=$total?12:10.5;
        $left=$this->wrap($r[0],$size,295);$right=$this->wrap($r[1],$size,185);
        $note=empty($r[2])?array():$this->wrap($r[2],9.5,185);
        $leading=$size+4;
        $h=max(count($left)*$leading,count($right)*$leading+count($note)*13)+9;
        return array($total,$size,$left,$right,$note,$leading,$h);
    }
    private function rowHeight($r) {return $this->rowParts($r)[6];}
    private function firstRowsHeight($rows) {
        $rows=array_values($rows);
        if (!$rows) return 24;
        $h=$this->rowHeight($rows[0]);
        if (isset($rows[1]) && ($rows[1][3]??'')==='total') $h+=$this->rowHeight($rows[1]);
        return $h<=500?$h:35;
    }
    private function stageHeight($rows) {
        $h=34;
        foreach ($rows as $r) $h+=$this->rowHeight($r);
        return $h;
    }
    public function paymentsSection($stages,$note) {
        $noteHeight=$note!==''?count($this->wrap($note,10,510))*15+5:0;
        $height=$noteHeight;$first=0;
        foreach ($stages as $rows) if ($rows) {
            $height+=$this->stageHeight($rows);
            if (!$first) $first=29+$this->firstRowsHeight($rows);
        }
        $this->title('Harmonogram płatności',$height<=668?$height:min(668,$noteHeight+$first));
        if ($note!=='') $this->paragraph($note);
        foreach ($stages as $title=>$rows) if ($rows) {$this->stage($title,$rows);$this->rows($rows);}
    }
    public function priceSection($title,$rows) {
        $keep=$this->firstRowsHeight($rows);
        $this->title($title,$keep);$this->rows($rows);
    }
    public function rows($rows) {
        $rows=array_values($rows);
        foreach ($rows as $i=>$r) {
            list($total,$size,$left,$right,$note,$leading,$h)=$this->rowParts($r);
            if ($h>500) {$this->paragraph($r[0].': '.$r[1].(empty($r[2])?'':' ('.$r[2].')'));continue;}
            $next=$rows[$i+1]??null;
            $keep=$next && ($next[3]??'')==='total'?$h+$this->rowHeight($next):$h;
            $this->room($keep<=690?$keep:$h);
            if ($total) $this->rect(40,$this->y,515,$h,'0.94 0.95 0.96');
            $yy=$this->y+$size+4;
            foreach ($left as $l) {$this->txt(48,$yy,$l,$size,$total);$yy+=$leading;}
            $yy=$this->y+$size+4;
            foreach ($right as $l) {$this->txt(548-$this->width($l,$size,true),$yy,$l,$size,true,$total?'0.867 0.024 0.161':'0.06 0.07 0.08');$yy+=$leading;}
            foreach ($note as $l) {$this->txt(548-$this->width($l,9.5),$yy,$l,9.5,false,'0.30 0.35 0.39');$yy+=13;}
            $this->y+=$h;
            if (!$total) $this->rect(40,$this->y,515,0.5,'0.88 0.90 0.92');
        }
        $this->y+=5;
    }
    public function notes($items) {
        $h=12;
        foreach ($items as $item) $h+=count($this->wrap($item,9.5,488))*14+3;
        $this->room($h+8);$this->y+=8;$top=$this->y;
        $this->rect(40,$top,515,$h,'0.96 0.97 0.98');
        $yy=$top+15;
        foreach ($items as $item) {
            foreach ($this->wrap($item,9.5,488) as $line) {$this->txt(53,$yy,$line,9.5,false,'0.30 0.35 0.39');$yy+=14;}
            $yy+=3;
        }
        $this->y=$top+$h;
    }
    public function finish() {
        $this->pages[]=$this->s;
        $objects=array(1=>'<< /Type /Catalog /Pages 2 0 R >>');
        $diff='128 '.implode(' ',array_map(function($v){return '/'.$v;},array_values($this->special)));
        $map=" /CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n/CMapName /EniverseUnicode def\n/CMapType 2 def\n1 begincodespacerange\n<00> <FF>\nendcodespacerange\n1 beginbfrange\n<20> <7E> <0020>\nendbfrange\n";
        $pairs=array();foreach ($this->unicode as $code=>$ch) {
            if (function_exists('iconv')) $pairs[]=sprintf('<%02X> <%s>',$code,strtoupper(bin2hex(iconv('UTF-8','UTF-16BE',$ch))));
        }
        if ($pairs) $map.=count($pairs)." beginbfchar\n".implode("\n",$pairs)."\nendbfchar\n";
        $map.="endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend";
        $objects[3]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding << /Type /Encoding /BaseEncoding /WinAnsiEncoding /Differences ['.$diff.'] >> /ToUnicode 5 0 R >>';
        $objects[4]=str_replace('/Helvetica ','/Helvetica-Bold ',$objects[3]);
        $objects[5]='<< /Length '.strlen($map)." >>\nstream\n".$map."\nendstream";
        $kids=array();$count=count($this->pages);
        foreach ($this->pages as $i=>$content) {
            $page=6+$i*2;$stream=$page+1;$kids[]=$page.' 0 R';
            $this->s='';$this->rect(40,805,515,1,'0.867 0.024 0.161');$this->txt(40,821,'Eniverse - eniverse.pl',9);$label=($i+1).' / '.$count;$this->txt(555-$this->width($label,9),821,$label,9,false,'0.30 0.35 0.39');
            $content.=$this->s;
            $objects[$page]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.$stream.' 0 R >>';
            $objects[$stream]='<< /Length '.strlen($content)." >>\nstream\n".$content."\nendstream";
        }
        $objects[2]='<< /Type /Pages /Count '.$count.' /Kids ['.implode(' ',$kids).'] >>';ksort($objects);
        $out="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offsets=array(0);
        foreach ($objects as $n=>$obj) {$offsets[$n]=strlen($out);$out.=$n." 0 obj\n".$obj."\nendobj\n";}
        $xref=strlen($out);$out.="xref\n0 ".count($offsets)."\n0000000000 65535 f \n";
        foreach (array_slice($offsets,1) as $off) $out.=sprintf("%010d 00000 n \n",$off);
        return $out."trailer\n<< /Size ".count($offsets)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }
}
function eniverse_quote_pdf_generate($m) {
    // Never use client-provided dates for the validity period.
    $now=new DateTimeImmutable('now',new DateTimeZone('Europe/Warsaw'));
    $p=new Eniverse_Quote_PDF($m['quote_date']??$now->format('d.m.Y'),$m['valid_until']??$now->modify('+30 days')->format('d.m.Y'));
    if (!empty($m['quote_contact']) && is_array($m['quote_contact'])) {
        $p->contact($m['quote_contact']);
    }
    $p->hero($m);
    $p->configSection('01. Wybrana konfiguracja',$m['config']);
    $p->priceSection('02. Szczegółowa wycena',$m['project']);
    if ($m['cyc']) {$p->priceSection('03. Wybrane usługi',$m['cyc']);$p->paragraph('Usługi rozliczane od uruchomienia strony.');}
     $stages=array('ROZPOCZĘCIE PROJEKTU'=>array(),'URUCHOMIENIE STRONY'=>array(),'KOLEJNE PŁATNOŚCI'=>array());
    foreach ($m['payments'] as $r) {
        $label=$r[0];
        $key=strpos($label,'Rozpoczęcie projektu')===0?'ROZPOCZĘCIE PROJEKTU':((strpos($label,'Kolejne ')===0||strpos($label,'Płatność za pakiet — okres ')===0||strpos($label,'Łączna opłata miesięczna podczas')===0)?'KOLEJNE PŁATNOŚCI':'URUCHOMIENIE STRONY');
        $stages[$key][]=$r;
    }
    $p->paymentsSection($stages,$m['depositNote']);
    $p->scopeSection('Zakres w cenie pakietu',$m['included']);
    $p->notes(array('Wszystkie ceny są kwotami netto. Należy doliczyć 23% VAT.','Niniejsza oferta jest ważna przez 30 dni od daty jej wygenerowania.','Dokument stanowi wstępną wycenę i nie jest zobowiązaniem do zakupu.'));
    return $p->finish();
}
function eniverse_quote_pdf_filename($m) {
    $slug=sanitize_title($m['package']);return 'Eniverse-Wycena-'.($slug?:'strony').'.pdf';
}
add_action('rest_api_init',function(){
    register_rest_route('eniverse/v1','/quote-pdf',array(
        array('methods'=>'GET','permission_callback'=>'__return_true','callback'=>function(){
            $response=new WP_REST_Response(array('lead_pdf'=>true,'separate_pdf_form'=>true,'styled_pdf_form'=>true),200);
            $response->header('Cache-Control','no-store');return $response;
        }),
        array('methods'=>'POST','permission_callback'=>'__return_true','callback'=>function(){
            return new WP_Error('eniverse_pdf_contact_required','Aby otrzymać wycenę PDF, uzupełnij formularz kontaktowy kalkulatora.',array('status'=>410));
        })
    ));
});
