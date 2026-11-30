(function () {
    'use strict';
    function init() {
        const form = document.getElementById('posts-filter');
        const dialog = document.getElementById('dci-at-bulk-move');
        const source = document.getElementById('dci-at-move-source');
        const trigger = document.getElementById('dci-at-move-trigger');
        if (!form || !dialog || !source || !trigger || !window.dciAtMove || !dialog.showModal) return;
        const el = id => document.getElementById('dci-at-move-' + id);
        const selectedPosts = () => Array.from(form.querySelectorAll('input[name="post[]"]:checked')).map(i => i.value);
        const paths = {"move":["M13.9 5.4l-.7.7 5.3 5.4H3v1h15.5l-5.3 5.4.7.7 6.6-6.6-6.6-6.6z"],"search":["M21.9 21.1L16 15.3c1.3-1.5 2-3.4 2-5.3 0-4.4-3.6-8-8-8s-8 3.6-8 8 3.6 8 8 8c1.9 0 3.8-.7 5.3-2l5.8 5.9.8-.8zM10 17c-3.9 0-7-3.1-7-7s3.1-7 7-7 7 3.1 7 7-3.1 7-7 7z"],"close":["M12.7 12l3.7 3.6-.8.8-3.6-3.7-3.6 3.7-.8-.8 3.7-3.6-3.7-3.6.8-.8 3.6 3.7 3.6-3.7.8.8-3.7 3.6z"],"check":["M9.6 16.9L4 11.4l.8-.7 4.8 4.8 8.5-8.4.7.7-9.2 9.1z"],"folder":["M20 6h-8l-2-2H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V8c0-1.1-.9-2-2-2zm1 12c.1.5-.3.9-.8 1H4c-.5.1-.9-.3-1-.8V6c-.1-.5.3-.9.8-1h5.8l1.7 1.7.3.3H20c.5-.1.9.3 1 .8V18zM4 8h16v1H4V8z"],"file":["M14.7 2H6.5C5.7 2 5 2.7 5 3.5v17c0 .8.7 1.5 1.5 1.5h11c.8 0 1.5-.7 1.5-1.5V6.3L14.7 2zm.3 1.7L17.3 6h-1.8c-.3 0-.5-.2-.5-.5V3.7zM17.5 21h-11c-.3 0-.5-.2-.5-.5v-17c0-.3.2-.5.5-.5H14v2.5c0 .8.7 1.5 1.5 1.5H18v13.5c0 .3-.2.5-.5.5zM8 9h8v1H8V9zm0 2h8v1H8v-1zm0 2h4v1H8v-1z"],"chevron":["M9.8 17.2l-.8-.7 4.9-4.9L9 6.7l.8-.7 5.6 5.6z"],"hidden":["M15 12c0-.7-.3-1.4-.7-1.9l.4-1.1c.8.8 1.3 1.9 1.3 3 0 2.2-1.7 3.9-3.9 4l.4-1.1c1.4-.2 2.5-1.4 2.5-2.9zM3.1 12C4.8 8.6 8.2 6.5 12 6.5h.4l.4-.9H12c-4.1 0-7.9 2.3-9.8 6L2 12l.2.5c1.3 2.5 3.5 4.4 6.1 5.3l.3-.9C6.2 16 4.2 14.3 3.1 12zm18.7-.5c-1.3-2.5-3.5-4.4-6.1-5.3l-.3.9c2.4.9 4.4 2.6 5.5 4.9a9.88 9.88 0 01-8.9 5.5h-.4l-.4.9h.8c4.1 0 7.9-2.3 9.8-6l.2-.4-.2-.5zM11.5 9.1l.4-1.1C9.7 8.1 8 9.8 8 12c0 1.1.5 2.2 1.3 3l.4-1.1c-.4-.5-.7-1.2-.7-1.9 0-1.5 1.1-2.7 2.5-2.9zm3.1-5.7L8.5 20.3l.9.3 6.1-16.9-.9-.3z"],"custom":["M12 7.5c-2.5 0-4.5 2-4.5 4.5s2 4.5 4.5 4.5 4.5-2 4.5-4.5-2-4.5-4.5-4.5zm0 8c-1.9 0-3.5-1.6-3.5-3.5s1.6-3.5 3.5-3.5 3.5 1.6 3.5 3.5-1.6 3.5-3.5 3.5zm9.8-1.6c.1-.6.2-1.3.2-1.9 0-.6-.1-1.3-.2-1.9l-2.1-.3c-.2-.6-.4-1.2-.7-1.7l1.3-1.7c-.7-1.1-1.6-2-2.7-2.7L15.9 5l-1.7-.7-.3-2.1L12 2l-1.9.2-.3 2.1-1.7.7-1.7-1.3c-1.1.7-2 1.6-2.7 2.7L5 8.1c-.3.5-.5 1.1-.7 1.7l-2.1.3c-.1.6-.2 1.3-.2 1.9 0 .6.1 1.3.2 1.9l2.1.3c.2.6.4 1.2.7 1.7l-1.3 1.7c.7 1.1 1.6 2 2.7 2.7L8.1 19l1.7.7.3 2.1 1.9.2 1.9-.2.3-2.1 1.7-.7 1.7 1.3c1.1-.7 2-1.6 2.7-2.7L19 15.9c.3-.5.5-1.1.7-1.7l2.1-.3zm-2.9-.7l-.2.7c-.1.5-.3 1-.6 1.5l-.3.6.4.5.8 1.1c-.4.5-.9 1-1.4 1.4l-1.1-.8-.5-.4-.6.3c-.5.3-1 .5-1.5.6l-.7.2v.7l-.2 1.3h-2l-.2-1.3v-.7l-.7-.2c-.5-.1-1-.3-1.5-.6l-.6-.3-.5.4-1.1.8c-.5-.4-1-.9-1.4-1.4l.8-1.1.4-.5-.3-.6c-.3-.5-.5-1-.6-1.5l-.2-.7h-.7L3.1 13c-.1-.3-.1-.7-.1-1 0-.3 0-.7.1-1l1.3-.2h.7l.2-.7c.1-.5.3-1 .6-1.5l.3-.6-.4-.5L5 6.4 6.4 5l1.1.8.5.4.6-.3c.5-.3 1-.5 1.5-.6l.7-.2v-.7l.2-1.3h2l.2 1.3v.7l.7.2c.5.1 1 .3 1.5.6l.6.3.5-.4 1.1-.8c.5.4 1 .9 1.4 1.4l-.8 1.1-.4.5.3.6c.3.5.5 1 .6 1.5l.2.7h.7l1.3.2c.1.3.1.7.1 1 0 .3 0 .7-.1 1l-1.3.2h-.7z"],"external":["M21 3v6h-1V4.7l-7.6 7.7-.8-.8L19.3 4H15V3h6zm-4 16.5c0 .3-.2.5-.5.5h-12c-.3 0-.5-.2-.5-.5v-12c0-.3.2-.5.5-.5H12V6H4.5C3.7 6 3 6.7 3 7.5v12c0 .8.7 1.5 1.5 1.5h12c.8 0 1.5-.7 1.5-1.5V12h-1v7.5z"]};
        function icon(name) {
            const ns = 'http://www.w3.org/2000/svg';
            const svg = document.createElementNS(ns,'svg');
            svg.setAttribute('viewBox','0 0 24 24'); svg.setAttribute('aria-hidden','true');
            svg.setAttribute('focusable','false'); svg.classList.add('dci-at-move-icon');
            (paths[name] || []).forEach(d => { const p = document.createElementNS(ns,'path'); p.setAttribute('d',d); svg.append(p); });
            return svg;
        }
        dialog.querySelectorAll('[data-icon]').forEach(n => n.append(icon(n.dataset.icon)));
        const nodes = [], stack = [];
        const norm = s => String(s).normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLocaleLowerCase('it');
        for (const o of source.options) {
            const level = Number(o.dataset.level) || 1;
            while (stack.length && stack[stack.length-1].level >= level) stack.pop();
            const parent = stack[stack.length-1] || null;
            const n = {id:o.value,name:o.textContent,path:o.dataset.path,level,parent,children:[],
                disabled:o.disabled,hidden:o.dataset.hidden==='1',custom:o.dataset.custom==='1',external:o.dataset.external==='1'};
            if(parent) parent.children.push(n);
            nodes.push(n); stack.push(n);
        }
        let target = null, ids = [], plan = null, expanded = new Set(), searchCollapsed = new Set();
        let phase = 1, busy = false, running = false, pollTimer = null, requestSerial = 0, opener = null;
        const labels = {ready:'Da spostare',moved:'Spostato',unchanged:'Già nella destinazione',skipped:'Non elaborato',missing_year:'Anno di riferimento mancante',changed:'Origini cambiate dopo il riepilogo',failed:'Errore: verifica necessaria'};
        function text(id,value){el(id).textContent=value;}
        function error(message){text('error',message||'');el('error').hidden=!message;}
        function setPhase(n) {
            phase=n;
            ['choose','review','progress'].forEach((name,i)=>{el(name).hidden=i+1!==n;});
            dialog.querySelectorAll('[data-step]').forEach(s=>{if(Number(s.dataset.step)===n)s.setAttribute('aria-current','step');else s.removeAttribute('aria-current');});
            el('back').hidden=n!==2; el('next').hidden=n!==1; el('apply').hidden=n!==2;
            el('cancel').hidden=n===3; el('finish').hidden=true;
            el('next').disabled=!target||busy; el('apply').disabled=true;
            dialog.querySelectorAll('[data-close]').forEach(b=>b.disabled=running);
        }
        function renderTree(focusId){
            const q=norm(el('search').value.trim());
            const matched=new Set(nodes.filter(n=>!q||norm(n.path).includes(q)).map(n=>n.id));
            const included=new Set(matched);
            for(const n of nodes)if(matched.has(n.id))for(let p=n.parent;p;p=p.parent)included.add(p.id);
            const isOpen=n=>q?!searchCollapsed.has(n.id):expanded.has(n.id);
            const frag=document.createDocumentFragment();
            for(const n of nodes){
                if(!included.has(n.id))continue;
                let visible=true;for(let p=n.parent;p;p=p.parent)if(!isOpen(p)){visible=false;break;}
                if(!visible)continue;
                const row=document.createElement('div');row.className='dci-at-move-row level-'+Math.min(n.level,5);
                row.style.setProperty('--indent',((n.level-1)*20)+'px');
                row.classList.toggle('is-hidden',n.hidden);row.classList.toggle('is-custom',n.custom);
                row.classList.toggle('is-unavailable',n.disabled);row.classList.toggle('is-selected',target===n.id);
                const branch=n.children.some(c=>included.has(c.id));
                const toggle=document.createElement(branch?'button':'span');toggle.className='dci-at-move-toggle';
                if(branch){toggle.type='button';toggle.dataset.toggle=n.id;toggle.setAttribute('aria-expanded',String(isOpen(n)));toggle.setAttribute('aria-label',(isOpen(n)?'Comprimi ':'Espandi ')+n.name);toggle.append(icon('chevron'));}
                const label=document.createElement('label');label.className='dci-at-move-category';
                const radio=document.createElement('input');radio.type='radio';radio.name='dci-at-move-destination-radio';radio.value=n.id;radio.checked=target===n.id;radio.disabled=n.disabled||!ids.length||ids.length>50;radio.setAttribute('aria-label',n.path+(n.disabled?', non disponibile':''));
                const name=document.createElement('span');name.textContent=n.name;
                label.append(radio,icon(n.children.length?'folder':'file'),name);
                const states=document.createElement('span');states.className='dci-at-move-states';
                for(const [flag,title] of [['hidden','Nascosta'],['custom','Personalizzata'],['external','Collegamento esterno']])if(n[flag]){
                    const state=document.createElement('span');state.title=title;state.className='state-'+flag;state.append(icon(flag));states.append(state);
                }
                if(n.disabled&&!n.hidden&&!n.custom&&!n.external){const state=document.createElement('small');state.textContent='Non disponibile';states.append(state);}
                row.append(toggle,label,states);frag.append(row);
            }
            if(!included.size){const p=document.createElement('p');p.textContent='Nessuna sezione trovata.';frag.append(p);}
            el('tree').replaceChildren(frag);
            if(focusId){const b=Array.from(el('tree').querySelectorAll('[data-toggle]')).find(x=>x.dataset.toggle===focusId);if(b)b.focus({preventScroll:true});}
        }
        el('tree').addEventListener('click',e=>{
            const b=e.target.closest('[data-toggle]');if(!b)return;
            const id=b.dataset.toggle, set=el('search').value.trim()?searchCollapsed:expanded;
            if(set.has(id))set.delete(id);else set.add(id);renderTree(id);
        });
        el('tree').addEventListener('change',e=>{
            const r=e.target;if(!r.matches('input[type="radio"]')||r.disabled)return;
            target=r.value;plan=null;error('');
            text('destination',nodes.find(n=>n.id===target).path);
            el('tree').querySelectorAll('.dci-at-move-row').forEach(row=>row.classList.toggle('is-selected',row.contains(r)));
            el('next').disabled=busy||!ids.length||ids.length>50;
        });
        el('search').addEventListener('input',()=>{searchCollapsed.clear();renderTree();});
        async function api(action,data){
            const body=new URLSearchParams(Object.assign({action:'dci_at_move_'+action,nonce:dciAtMove.nonce},data));
            const controller=action==='progress'&&typeof AbortController==='function'?new AbortController():null;
            const timeout=controller?setTimeout(()=>controller.abort(),5000):null;
            let res;try{res=await fetch(dciAtMove.url,{method:'POST',credentials:'same-origin',body,cache:'no-store',signal:controller?controller.signal:undefined});}finally{if(timeout)clearTimeout(timeout);}
            let json;try{json=await res.json();}catch(e){throw new Error('Risposta del server non verificabile.');}
            if(!json.success){const err=new Error(json.data&&json.data.message||'Operazione non disponibile.');err.server=true;throw err;}
            return json.data;
        }
        function cell(row,value){const td=document.createElement('td');td.textContent=value;row.append(td);return td;}
        function summary(container,pairs){container.replaceChildren();for(const [label,value] of pairs){const box=document.createElement('div');const a=document.createElement('span');a.textContent=label;const b=document.createElement('strong');b.textContent=value;box.append(a,b);container.append(box);}}
        function renderReview(){
            const ready=plan.rows.filter(r=>r.status==='ready');
            const origins=new Set(ready.flatMap(r=>r.origins));
            summary(el('review-summary'),[['Elementi selezionati',plan.rows.length],['Da spostare',ready.length],['Sezioni di origine',origins.size],['Destinazione',plan.destination]]);
            const frag=document.createDocumentFragment();
            plan.rows.forEach(r=>{const tr=document.createElement('tr');cell(tr,r.title+' (#'+r.id+')');cell(tr,r.origins.length?r.origins.join('\n'):r.status==='skipped'?'Non verificabile':'Nessuna sezione');cell(tr,(r.status==='ready'?plan.destination+'\n':'')+labels[r.status]);frag.append(tr);});
            el('review-rows').replaceChildren(frag);el('confirm').checked=false;el('confirm').disabled=!ready.length;setPhase(2);
            el('confirm').focus();
        }
        el('confirm').addEventListener('change',()=>{el('apply').disabled=!el('confirm').checked||busy||!plan;});
        el('back').addEventListener('click',()=>{if(busy)return;plan=null;error('');setPhase(1);el('search').focus();});
        el('next').addEventListener('click',async()=>{
            if(!target||busy||!ids.length||ids.length>50)return;
            busy=true;el('next').disabled=true;error('');
            const serial=++requestSerial;
            const destination=target;
            try{
                const data=await api('preview',{ids:ids.join(','),target:destination});
                if(serial!==requestSerial||!dialog.open||target!==destination)return;
                plan=data;renderReview();
            }catch(e){if(serial===requestSerial)error(e.message);}
            finally{if(serial===requestSerial){busy=false;el('next').disabled=!target;}}
        });
        function displayProgress(p){
            if(!p||!p.total)return;
            const percent=Math.round(100*p.processed/p.total);
            text('percent',percent+'%');el('bar').value=percent;
            text('progress-label',p.processed+' di '+p.total+' elementi elaborati');
            summary(el('progress-counts'),Object.entries(p.counts).map(([k,v])=>[labels[k]||k,v]));
            const frag=document.createDocumentFragment();
            for(const r of p.results){const tr=document.createElement('tr');const original=plan.rows.find(x=>x.id===r.id);cell(tr,original?original.title+' (#'+r.id+')':'#'+r.id);cell(tr,r.status==='moved'&&original?(original.origins.length?original.origins.join('\n'):'Nessuna sezione')+'\n→ '+plan.destination:'—');cell(tr,labels[r.status]||r.status);frag.append(tr);}
            el('result-rows').replaceChildren(frag);
        }
        function finish(p,message){
            if(!running)return;
            running=false;busy=false;clearTimeout(pollTimer);displayProgress(p);
            text('progress-title',p&&p.state==='done'?'Spostamento terminato':'Esito da verificare');
            el('spinner').hidden=true;el('finish').hidden=false;
            dialog.querySelectorAll('[data-close]').forEach(b=>b.disabled=false);
            if(message)error(message);
            if(p&&p.state==='done'&&p.counts.failed)error('Scritture interrotte dopo un errore. Verifica gli elementi indicati.');
            el('finish').focus();
        }
        function poll(token,deadline){
            if(!running)return;
            pollTimer=setTimeout(async()=>{
                if(!running)return;
                try{
                    const p=await api('progress',{token});
                    if(!running)return;
                    displayProgress(p);
                    if(p.state==='done'||p.state==='interrupted'){finish(p,p.message);return;}
                }catch(e){/* Un errore del polling non riavvia le scritture. */}
                if(!running)return;
                if(Date.now()>deadline){finish(null,'Impossibile verificare il completamento. Non ripetere lo spostamento prima di controllare l’elenco.');return;}
                poll(token,deadline);
            },1000);
        }
        el('apply').addEventListener('click',async()=>{
            if(busy||running||!plan||!el('confirm').checked)return;
            busy=true;running=true;error('');setPhase(3);
            el('spinner').hidden=false;text('progress-title','Spostamento in corso');text('percent','0%');el('bar').value=0;
            text('progress-label','Avvio operazione…');el('progress-counts').replaceChildren();el('result-rows').replaceChildren();
            const token=plan.token;poll(token,Date.now()+60000);
            try{
                const p=await api('execute',{token,confirm:'1'});
                finish(p,p.message);
            }catch(e){
                if(e.server){finish(null,e.message);}
                else if(running){text('progress-label','Connessione interrotta. Verifica dello stato in corso…');}
            }
        });
        el('finish').addEventListener('click',()=>window.location.reload());
        dialog.addEventListener('cancel',e=>{if(running)e.preventDefault();});
        dialog.querySelectorAll('[data-close]').forEach(b=>b.addEventListener('click',()=>{if(!running){if(phase===3)window.location.reload();else dialog.close();}}));
        dialog.addEventListener('close',()=>{
            requestSerial++;busy=false;clearTimeout(pollTimer);
            document.body.classList.remove('dci-at-move-open');
            if(phase===3){window.location.reload();return;}
            if(opener)opener.focus();
        });
        function open(button){
            if(dialog.open)return;
            ids=selectedPosts();opener=button;target=null;plan=null;busy=false;running=false;error('');
            expanded=new Set(nodes.filter(n=>n.level===1).map(n=>n.id));searchCollapsed.clear();
            el('search').value='';text('total',ids.length);text('destination','Nessuna sezione selezionata');
            setPhase(1);renderTree();dialog.showModal();document.body.classList.add('dci-at-move-open');
            if(!ids.length||ids.length>50){error('Seleziona da 1 a 50 elementi nella tabella prima di procedere.');el('tree').querySelectorAll('input').forEach(i=>i.disabled=true);}
            el('search').focus();
        }
        // Comando autonomo: nessuna modifica alle azioni massive native.
        function updateTrigger(){
            const count=selectedPosts().length;
            document.getElementById('dci-at-move-trigger-count').textContent=count;
            trigger.disabled=count===0||count>50;
            trigger.title=count===0?'Seleziona almeno un elemento':count>50?'Seleziona al massimo 50 elementi':'Sposta gli elementi selezionati';
            trigger.setAttribute('aria-label','Sposta in un’altra sezione ('+count+' elementi selezionati)'+(count>50?', massimo 50':''));
        }
        trigger.querySelector('.dci-at-move-trigger-icon').append(icon('move'));
        trigger.addEventListener('click',()=>open(trigger));
        form.addEventListener('change',e=>{
            if(e.target.matches('input[type="checkbox"]'))requestAnimationFrame(updateTrigger);
        });
        // WordPress può aggiornare i checkbox in blocco o tramite clic con Shift.
        form.addEventListener('click',e=>{
            if(e.target.closest('input[type="checkbox"],label'))requestAnimationFrame(updateTrigger);
        });
        window.addEventListener('pageshow',updateTrigger);
        updateTrigger();
        trigger.hidden=false;
        // Sposta la dialog fuori dal form della lista: le radio non devono essere inviate.
        document.body.append(dialog);
    }
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
}());
