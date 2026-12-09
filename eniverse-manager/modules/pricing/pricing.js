/* Eniverse Manager — data-only pricing editor, no dependencies or code evaluation. */
(() => {
    'use strict';
    const configNode = document.getElementById('enm-price-config');
    if (!configNode) return;
    const config = JSON.parse(configNode.textContent);
    const data = config.data;
    const app = document.getElementById('enm-price-app');
    const message = document.getElementById('enm-price-message');
    const initial = JSON.stringify(data);
    const storage = { get: key => { try { return sessionStorage.getItem(key); } catch { return null; } }, set: (key,value) => { try { sessionStorage.setItem(key,value); } catch {} }, remove: key => { try { sessionStorage.removeItem(key); } catch {} } };
    const labels = {mini:'Abonament',start:'Start',one:'One Page',wiz:'Wizytówka',firm:'Strona firmowa'};
    const sections = {pakiety:'Pakiety',rozbudowa:'Rozbudowa',dodatki:'Dodatki',seo:'SEO',marketing:'Marketing',kontakt:'Kontakt',szkolenia:'Szkolenia',uslugiRoczne:'Hosting i opieka',jezyki:'Języki',ustawienia:'Rozliczenia',historia:'Kopie zapasowe'};
    const periods = [['','Jednorazowo'],['miesiecznie','Miesięcznie'],['rocznie','Rocznie']];
    const expansions = {dodatkowaSekcja:'Dodatkowe sekcje',dodatkowaPodstrona:'Dodatkowe podstrony',dodatkowyJezyk:'Dodatkowy język (starszy mechanizm)',dodatkowaRundaPoprawek:'Sesje poprawek'};
    const history = document.querySelector('.enm-pricing-history');
    const returnSection = storage.get('enm-pricing-section');
    storage.remove('enm-pricing-section');
    let active = Object.hasOwn(sections, returnSection) ? returnSection : 'pakiety';
    let busy = false, saved = false, fieldId = 0;
    const open = new Set();
    function el(tag, attrs = {}, ...children) {
        const node = document.createElement(tag);
        Object.entries(attrs).forEach(([key,value]) => {
            if (key === 'class') node.className = value;
            else if (key.startsWith('on')) node.addEventListener(key.slice(2), value);
            else if (key === 'text') node.textContent = value;
            else if (typeof value === 'boolean') { if (value) node.setAttribute(key, ''); }
            else if (value != null) node.setAttribute(key, value);
        });
        children.flat().filter(x => x != null).forEach(child => node.append(child));
        return node;
    }
    function button(text, fn, cls = 'button', attrs = {}) {
        return el('button', {type:'button', class:cls, onclick:fn, ...attrs}, text);
    }
    const note = text => el('p',{class:'description'},text);
    function alert(text, error = false) {
        message.hidden = false;
        message.className = 'notice inline ' + (error ? 'notice-error' : 'notice-success');
        message.replaceChildren(el('p',{},text));
        message.scrollIntoView({block:'nearest'});
    }
    function isDirty() { return JSON.stringify(data) !== initial; }
    function changed() {
        const dirty = isDirty();
        const status = document.getElementById('enm-price-status');
        if (status) {
            status.textContent = busy ? 'Trwa zapisywanie…' : dirty ? 'Niezapisane zmiany' : 'Brak niezapisanych zmian';
            status.classList.toggle('enm-price-dirty', dirty);
        }
        const save = document.getElementById('enm-price-save');
        if (save) save.disabled = !config.writable || busy || !dirty;
    }
    function field(label, control, hint) {
        const id='enm-price-field-'+(++fieldId);control.id=id;
        if(hint)control.setAttribute('aria-describedby',id+'-hint');
        return el('div',{class:'enm-price-field'},el('label',{for:id},label),control,hint?el('small',{id:id+'-hint'},hint):null);
    }
    function input(label, value, set, options = {}) {
        const {number=false, min=0, max, step='0.01', hint, readonly=false} = options;
        const control = el('input',{type:number?'number':'text', min:number?min:null,max:number?max:null,step:number?step:null,readonly});
        control.value = value ?? '';
        control.addEventListener('input',()=>{set(number?(control.value.trim()===''?null:Number(control.value)):control.value);changed();});
        return field(label,control,hint);
    }
    function textArea(label, value, set, hint) {
        const control = el('textarea',{rows:3});control.value=value??'';
        control.addEventListener('input',()=>{set(control.value);changed();});
        return field(label,control,hint);
    }
    function select(label, value, options, set, hint) {
        const control = el('select');
        options.forEach(([key,name])=>control.append(el('option',{value:key},name)));
        if (!options.some(([k])=>String(k)===String(value))) control.append(el('option',{value},String(value??'— wybierz —')+' (obecna wartość)'));
        control.value=value??'';
        control.addEventListener('change',()=>{set(control.value);changed();});
        return field(label,control,hint);
    }
    function checkbox(label,value,set,hint) {
        const control=el('input',{type:'checkbox'});control.checked=!!value;
        control.addEventListener('change',()=>{set(control.checked);changed();});
        return el('div',{class:'enm-price-check'},el('label',{},control,' '+label),hint?note(hint):null);
    }
    const grid = (...children) => el('div',{class:'enm-price-fields'},children);
    const number = (label,obj,key,opts={}) => input(label,obj[key],v=>obj[key]=v,{number:true,...opts});
    const string = (label,obj,key,opts={}) => input(label,obj[key],v=>obj[key]=v,opts);
    const period = (obj,key='okresOplaty',fallback='') => select('Okres opłaty',obj[key]??fallback,periods,v=>obj[key]=v);
    function rowCard(key,title,summary,content,actions=[]) {
        const detail=el('details',{class:'enm-card enm-price-row',open:open.has(key)});
        const titleNode=el('span',{class:'enm-price-row-name'},typeof title==='function'?title():title);
        const summaryNode=el('span',{class:'enm-price-row-summary'},typeof summary==='function'?summary():summary);
        const head=el('summary',{},titleNode,summaryNode);
        detail.addEventListener('input',()=>{if(typeof title==='function')titleNode.textContent=title();if(typeof summary==='function')summaryNode.textContent=summary();});
        detail.append(head,el('div',{class:'enm-price-row-body'},content,actions.length?el('div',{class:'enm-price-actions'},actions):null));
        detail.addEventListener('toggle',()=>{if(detail.open)open.add(key);else open.delete(key);});
        return detail;
    }
    const packageName = p => labels[p.id] || p.id;
    // Polish locale omits grouping for four-digit amounts by default. Group every three digits.
    const priceText = n => {
        if (!Number.isFinite(n)) return '—';
        const [whole, fraction] = n.toLocaleString('pl-PL', {useGrouping:false,maximumFractionDigits:2}).split(',');
        return whole.replace(/\B(?=(\d{3})+(?!\d))/g, '\u00a0') + (fraction === undefined ? '' : ',' + fraction) + ' zł netto';
    };
    const periodText = v => periods.find(p=>p[0]===v)?.[1] || v || 'Jednorazowo';
    function variantChoices(key) {
        const arr=data[key];const opts=arr.map(r=>[r.id,r.nazwa+' — '+priceText(r.cena)]);
        if(!arr.length||arr[0].cena!==0)opts.unshift(['__none','Brak w cenie']);
        return opts;
    }
    function move(list,i,direction) {
        const j=i+direction;if(j<0||j>=list.length)return;
        [list[i],list[j]]=[list[j],list[i]];render();
    }
    function removePackage(p) {
        if(data.pakiety.length===1){alert('Pozostaw przynajmniej jeden pakiet.',true);return;}
        if(!confirm('Usunąć pakiet '+packageName(p)+' z cennika? Zostanie ukryty w kalkulatorze po zapisaniu. Jego przypisania usług również zostaną usunięte.'))return;
        for(const key of ['dodatki','marketing','uslugiRoczne'])for(const row of data[key])for(const field of ['wPakietach','dostepneWPakietach'])if(Array.isArray(row[field]))row[field]=row[field].filter(id=>id!==p.id);
        data.pakiety=data.pakiety.filter(r=>r!==p);render();
    }
    function packagePanel() {
        const rows=data.pakiety.map(p=>{
            const recurring=p.id==='mini';let body=[];
            body.push(note('ID: '+p.id+' · Nazwa i układ boxa pozostają w HTML.'));
            if(recurring){
                const a=p.platnosc;
                body.push(el('h3',{},'Stawki Abonamentu'));
                for(const [key,name,fallback] of [['miesiecznie','Stawka miesięczna','miesiecznie'],['roczniePromocja','Stawka promocyjna','rocznie'],['rocznieRegularna','Stawka regularna','rocznie']]){
                    body.push(grid(number(name+' (zł)',a,key),select('Okres stawki',a.okresOplaty?.[key]??fallback,periods,v=>{a.okresOplaty??={};a.okresOplaty[key]=v;})));
                }
            }else body.push(grid(number('Cena bazowa (zł)',p,'cena'),period(p)));
            body.push(grid(number('Rundy poprawek w cenie',p,'revisions',{step:1}),select('Hosting bazowy',p.hosting,[['optional','Opcjonalny'],['year','W cenie na pierwszy rok'],['subscription','W okresie abonamentu']],v=>p.hosting=v)));
            body.push(grid(...[['seo','SEO w cenie','seo'],['kontakt','Kontakt w cenie','kontakt'],['szkolenie','Szkolenie w cenie','szkolenia']].map(([key,title,list])=>select(title,p[key],variantChoices(list),v=>p[key]=v))));
            body.push(note('Wariant bazowy określa zakres w cenie; dopłaty wynikają z istniejących zasad kalkulatora. Hosting może mieć jawne przypisania w sekcji Hosting i opieka.'));
            return rowCard('pakiety-'+p.id,packageName(p),()=>recurring?priceText(p.platnosc.roczniePromocja)+' · stawka promocyjna':priceText(p.cena),body,[button('Usuń pakiet',()=>removePackage(p),'button enm-price-danger')]);
        });
        return [note('Nowy pakiet pojawi się na stronie dopiero po ręcznym dodaniu boxa HTML z takim samym ID. Kolejność boxów również wynika z HTML.'),...rows,button('+ Dodaj pakiet',()=>{
            const id=prompt('Podaj unikalne ID pakietu zgodne z przyszłym boxem HTML (np. premium):');
            if(!id)return;
            if(!/^[A-Za-z][A-Za-z0-9_-]*$/.test(id)||data.pakiety.some(p=>p.id===id)||Object.prototype[id]!==undefined||id==='prototype'){alert('Nieprawidłowy lub zajęty identyfikator.',true);return;}
            const p={id,revisions:0,seo:variantChoices('seo')[0][0],kontakt:variantChoices('kontakt')[0][0],szkolenie:variantChoices('szkolenia')[0][0],hosting:id==='mini'?'subscription':'optional'};
            if(id==='mini'){p.platnosc={miesiecznie:69,roczniePromocja:590,rocznieRegularna:790,okresOplaty:{miesiecznie:'miesiecznie',roczniePromocja:'rocznie',rocznieRegularna:'rocznie'}};p.zaliczka={aktywna:true,tylkoPlatnoscRoczna:true,progKwotowy:1000,procent:50};}
            else {p.cena=0;p.okresOplaty='';}
            data.pakiety.push(p);open.add('pakiety-'+id);render();
        })];
    }
    function availability(row,key) {
        const included=p=>Array.isArray(row.wPakietach)?row.wPakietach.includes(p.id):key==='uslugiRoczne'&&row.id==='hosting'&&p.hosting!=='optional';
        const state=p=>included(p)?'included':!Array.isArray(row.dostepneWPakietach)||row.dostepneWPakietach.includes(p.id)?'paid':'none';
        const table=el('div',{class:'enm-price-availability'});
        for(const p of data.pakiety){
            table.append(select(packageName(p),state(p),[['paid','Opcjonalnie płatny'],['included','W cenie'],['none','Niedostępny']],v=>{
                const states=data.pakiety.map(other=>[other.id,other.id===p.id?v:state(other)]);
                row.wPakietach=states.filter(x=>x[1]==='included').map(x=>x[0]);
                const allowed=states.filter(x=>x[1]!=='none').map(x=>x[0]);
                if(allowed.length===states.length)delete row.dostepneWPakietach;else row.dostepneWPakietach=allowed;
                changed();
            }));
        }
        const extra=[note('Domyślnie usługa jest opcjonalnie płatna we wszystkich pakietach. Istniejące przypisania w cenie oraz jawne ograniczenia pozostają bez zmian.')];
        if(Array.isArray(row.dostepneWPakietach))extra.push(button('Udostępnij we wszystkich pakietach',()=>{delete row.dostepneWPakietach;render();}));
        if(key==='uslugiRoczne'&&row.id==='hosting')extra.push(note('Domyślnie hosting korzysta z ustawienia bazowego pakietu. Jawna edycja przypisań zastępuje tę regułę.'),button('Przywróć bazową regułę hostingu',()=>{delete row.wPakietach;delete row.dostepneWPakietach;render();}));
        return el('div',{class:'enm-price-assign'},el('h3',{},'Dostępność w pakietach'),table,...extra);
    }
    function serviceFields(row,key) {
        const fields=[string('Nazwa usługi',row,'nazwa'),grid(number('Cena netto (zł)',row,'cena'),period(row))];
        if(['seo','marketing','kontakt','uslugiRoczne'].includes(key)||Object.hasOwn(row,'opis'))fields.push(textArea('Opis',row.opis??'',v=>row.opis=v));
        if(['dodatki','marketing','uslugiRoczne'].includes(key))fields.push(availability(row,key));
        return fields;
    }
    function newId(name) {
        const all=new Set(['training','sections','pages','seo','contact','revisions','billing','hosting','care','languages','templateId','annual','prototype','constructor',...Object.getOwnPropertyNames(Object.prototype),...['dodatki','marketing','seo','kontakt','szkolenia','uslugiRoczne'].flatMap(k=>data[k].map(r=>r.id))]);
        let base=name.toLowerCase().replace(/ł/g,'l').normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/[^a-z0-9]+/g,'-').replace(/^-+|-+$/g,'');
        if(!/^[a-z]/.test(base))base='usluga-'+base;
        let id=base,n=2;while(all.has(id))id=base+'-'+n++;return id;
    }
    function servicesPanel(key) {
        const list=data[key];const variant=['seo','kontakt','szkolenia'].includes(key);
        return [variant?note('Kolejność określa stopnie rozszerzenia usługi. Warianty bazowe przypisujesz w zakładce Pakiety.'):null,...list.map((row,i)=>rowCard(key+'-'+row.id,()=>row.nazwa,()=>priceText(row.cena)+' · '+periodText(row.okresOplaty),[note('ID: '+row.id),...serviceFields(row,key)],[button('↑ Wyżej',()=>move(list,i,-1),'button',{disabled:i===0}),button('↓ Niżej',()=>move(list,i,1),'button',{disabled:i===list.length-1}),button('Usuń pozycję',()=>{
            const field=key==='szkolenia'?'szkolenie':key;
            if(variant&&data.pakiety.some(p=>p[field]===row.id)){alert('Ten wariant jest przypisany do pakietu. Najpierw zmień przypisanie w zakładce Pakiety.',true);return;}
            if(confirm('Usunąć usługę „'+row.nazwa+'”?')){list.splice(i,1);render();}
        },'button enm-price-danger') ])),button('+ Dodaj pozycję',()=>{
            const name=prompt('Nazwa nowej usługi:');if(!name?.trim())return;
            let id=newId(name);
            // Restore the two built-in annual service identifiers when explicitly requested.
            if(key==='uslugiRoczne'&&!list.some(r=>r.id==='hosting')&&confirm('Czy dodajesz wbudowaną usługę Hosting?'))id='hosting';
            else if(key==='uslugiRoczne'&&!list.some(r=>r.id==='care')&&confirm('Czy dodajesz wbudowaną usługę Opieka techniczna?'))id='care';
            // No availability restriction: a new standard service is paid in every package.
            list.push({id,nazwa:name.trim(),cena:0,okresOplaty:''});open.add(key+'-'+id);render();
        })];
    }
    function expansionPanel() {
        return [note('Rozbudowa ma stałe mechanizmy obliczeń. Nowe dowolne usługi dodawaj w sekcji Dodatki.'),...Object.entries(data.rozbudowa).map(([key,row])=>rowCard('rozbudowa-'+key,()=>row.nazwa,()=>priceText(row.cena),[note('Mechanizm: '+expansions[key]+(key==='dodatkowyJezyk'?' — parametr historyczny, nie jest używany do wyliczenia nowych wersji językowych.':' ')),...serviceFields(row,'rozbudowa')],[button('Usuń pozycję',()=>{if(confirm('Usunąć ten mechanizm z cennika?')){delete data.rozbudowa[key];render();}},'button enm-price-danger')])),...Object.keys(expansions).filter(k=>k!=='dodatkowyJezyk'&&!Object.hasOwn(data.rozbudowa,k)).map(k=>button('+ Przywróć: '+expansions[k],()=>{data.rozbudowa[k]={nazwa:expansions[k],cena:0,okresOplaty:''};open.add('rozbudowa-'+k);render();}))];
    }
    function languagesPanel() {
        const l=data.jezyki;
        return [el('section',{class:'enm-card enm-price-panel'},checkbox('Włącz dodatkowe wersje językowe',l.aktywne,v=>l.aktywne=v),el('h3',{},'Stawki procentowe od ceny bazowej pakietu'),...l.stawkiProcentowe.map((rate,i)=>el('div',{class:'enm-price-inline'},input(i===l.stawkiProcentowe.length-1?'Język '+(i+1)+' i kolejne (%)':'Język '+(i+1)+' (%)',rate,v=>l.stawkiProcentowe[i]=v,{number:true,max:100}),button('Usuń',()=>{if(confirm('Usunąć tę stawkę językową?')){l.stawkiProcentowe.splice(i,1);render();}},'button',{disabled:l.stawkiProcentowe.length===1}))),button('+ Dodaj stawkę',()=>{l.stawkiProcentowe.push(l.stawkiProcentowe.at(-1));render();}),note('Ostatnia stawka dotyczy wszystkich kolejnych języków. Zasady zaokrąglania pozostają w kalkulatorze.'),textArea('Lista języków (jeden w wierszu)',l.lista.join('\n'),v=>l.lista=v.split(/\r?\n/).map(x=>x.trim()).filter(Boolean)))];
    }
    function settlementPanel() {
        const u=data.ustawienia,p=data.pakiety.find(p=>p.id==='mini');
        const children=[el('section',{class:'enm-card enm-price-panel'},el('h2',{},'Ustawienia globalne'),grid(number('Okres Abonamentu (miesiące)',u,'okresAbonamentu',{min:1,max:120,step:1}),number('Zaliczka dla pozostałych pakietów (%)',u,'zaliczkaProcent',{max:100})),checkbox('Zaokrąglaj raty do pełnych kwot',u.zaokraglanieRat,v=>u.zaokraglanieRat=v),number('Próg zaokrąglania (zł)',u,'progZaokraglania',{max:1}))];
        if(p){
            const z=p.zaliczka??{aktywna:true,tylkoPlatnoscRoczna:true,progKwotowy:1000,procent:50};
            const update=(key,v)=>{p.zaliczka??=z;p.zaliczka[key]=v;};
            children.push(el('section',{class:'enm-card enm-price-panel'},el('h2',{},'Zaliczka Abonamentu'),checkbox('Włącz zaliczkę',z.aktywna,v=>update('aktywna',v)),grid(input('Próg wartości pakietu i dodatków (zł)',z.progKwotowy,v=>update('progKwotowy',v),{number:true}),input('Wysokość zaliczki (%)',z.procent,v=>update('procent',v),{number:true,max:100})),note('Zaliczka obowiązuje wyłącznie przy płatności rocznej. Raty miesięczne pozostają bez zaliczki.')));
        }
        return children;
    }
    function render() {
        if (!app || !data) return;
        if (active !== 'historia') history?.remove();
        const nav = el('nav', {class:'enm-price-tabs','aria-label':'Sekcje cennika'},
            Object.entries(sections).map(([key,label]) => button(label, () => {
                active = key;
                render();
                app.querySelector('[aria-current="page"]')?.focus({preventScroll:true});
            }, 'button' + (active === key ? ' enm-price-active' : ''), {'aria-current':active === key ? 'page' : null})));
        const savebar = el('div', {class:'enm-price-savebar'},
            el('span', {id:'enm-price-status',role:'status'}),
            button('Zapisz zmiany w cenniku', () => {
                if (confirm('Zapisać zmiany w aktywnym pricing.js? Zostaną zastosowane po ponownym załadowaniu kalkulatora.')) {
                    request('enm_pricing_save', {data:JSON.stringify(data)});
                }
            }, 'button button-primary', {id:'enm-price-save'}));
        let content;
        if (active === 'historia') content = history;
        else if (active === 'pakiety') content = packagePanel();
        else if (active === 'rozbudowa') content = expansionPanel();
        else if (active === 'jezyki') content = languagesPanel();
        else if (active === 'ustawienia') content = settlementPanel();
        else content = servicesPanel(active);
        // Move the existing history node, retaining restore handlers and server-rendered links.
        const panel = el('div', {class:'enm-price-list'}, content);
        app.replaceChildren(nav, savebar);
        if (active !== 'historia') app.append(el('h2', {class:'enm-price-title'}, sections[active]));
        app.append(panel);
        if (!config.writable) app.querySelectorAll('input,select,textarea,button:not(.enm-price-tabs button)').forEach(n => n.disabled = true);
        changed();
    }
    async function request(action,extra) {
        if(busy||!config.writable)return;
        busy=true;changed();if(app)app.inert=true;document.querySelectorAll('.enm-restore').forEach(b=>b.disabled=true);
        try{
            const body=new URLSearchParams({action,nonce:config.nonce,hash:config.hash,...extra});
            const res=await fetch(config.ajax,{method:'POST',credentials:'same-origin',body});
            const result=await res.json();
            if(!res.ok||!result.success)throw Error(result.data?.message||'Nie udało się wykonać operacji.');
            saved=true;storage.set('enm-pricing-message',result.data.message);
            storage.set('enm-pricing-section',active);location.reload();
        }catch(e){alert(e.message||'Nie można potwierdzić zapisu. Sprawdź aktualny plik przed ponowieniem.',true);}
        finally{busy=false;if(app)app.inert=false;changed();document.querySelectorAll('.enm-restore').forEach(b=>b.disabled=!config.writable);}
    }
    document.querySelectorAll('.enm-restore').forEach(b=>b.addEventListener('click',()=>{
        if(confirm('Przywrócić wybraną kopię? Bieżący plik zostanie zachowany w historii. Niezapisane zmiany edytora zostaną odrzucone.'))request('enm_pricing_restore',{id:b.dataset.id});
    }));
    if (data) {
        render();
        // Do not discard edits on navigation/reload; switching editor tabs retains them.
        window.addEventListener('beforeunload', event => {
            if (!saved && (isDirty() || busy)) { event.preventDefault(); event.returnValue = ''; }
        });
        // Keep focused controls clear of the sticky toolbar when navigating with a keyboard.
        app.addEventListener('focusin', event => {
            const bar = app.querySelector('.enm-price-savebar');
            if (!bar || !event.target.closest('.enm-price-list')) return;
            const bounds = event.target.getBoundingClientRect();
            const bottom = bar.getBoundingClientRect().bottom;
            if (bounds.top < bottom + 12) window.scrollBy(0, bounds.top - bottom - 12);
        });
    }
    const previousMessage=storage.get('enm-pricing-message');if(previousMessage){storage.remove('enm-pricing-message');alert(previousMessage);}
})();
