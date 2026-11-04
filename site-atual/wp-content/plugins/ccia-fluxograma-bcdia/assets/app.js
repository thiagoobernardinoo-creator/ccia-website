/* CCIA • Grade BCDIA V1. Sem backend, sem marcação de cursadas, sem modo constelação.
   Dados: data/bcdia.json, data/relacoes.json e data/optativas.json.
   Arquivo DEMONSTRACAO.html contém as mesmas fontes embutidas para abrir sem servidor. */
(() => {
  'use strict';
  const root = document.getElementById('ccia-bcdia');
  if (!root) return;
  const el = (id) => document.getElementById(id);
  const ui = {world:el('bcdia-world'), svg:el('bcdia-lines'), scroll:el('bcdia-scroller'), filters:el('bcdia-filters'), detail:el('bcdia-detail'), prev:el('bcdia-prev'), next:el('bcdia-next'), thumb:el('bcdia-scroll-thumb'), nav:el('bcdia-current-profiles'), editor:el('bcdia-editor'), editorOpen:el('bcdia-open-editor'), editorClose:el('bcdia-close-editor'), from:el('bcdia-link-from'), to:el('bcdia-link-to'), type:el('bcdia-link-type'), list:el('bcdia-link-list'), counter:el('bcdia-link-count'), editorMessage:el('bcdia-editor-message'), optDialog:el('bcdia-optativa-dialog'), optTabs:el('bcdia-opt-tabs'), optContent:el('bcdia-opt-content'), optClose:el('bcdia-close-optativas'), optOpen:el('bcdia-open-optativas'), optSearch:el('bcdia-opt-search'), optCount:el('bcdia-opt-count')};
  const SVG = 'http://www.w3.org/2000/svg';
  const colors = {f:'--bcc-fund',m:'--bcc-mat',s:'--bcc-soc',n:'--bcc-nat',t:'--bcc-tec',o:'--bcc-neu'};
  const state = {courses:[],profiles:[],axes:[],options:null,links:[],cards:new Map(),byId:new Map(),parents:new Map(),children:new Map(),edges:[],filter:'all',selected:null,hovered:null,raf:0,optTab:'formacao_tecnologica',previousFocus:null,reduceMotion:matchMedia('(prefers-reduced-motion: reduce)')};
  const make = (tag,className,text) => {const n=document.createElement(tag);if(className)n.className=className;if(text!==undefined)n.textContent=text;return n;};
  const svgEl = (tag,attributes) => {const n=document.createElementNS(SVG,tag);for(const [name,val] of Object.entries(attributes))n.setAttribute(name,String(val));return n;};
  const color = (id) => `var(${colors[id]||'--bcc-neu'})`;
  function traversal(id, adjacency) {
    const seen=new Set();const queue=[id];
    for(let i=0;i<queue.length;i++)for(const next of adjacency.get(queue[i])||[])if(next!==id&&!seen.has(next)){seen.add(next);queue.push(next);}
    return seen;
  }
  function rebuildAdjacency(){
    state.parents=new Map(state.courses.map(c=>[c.id,new Set()]));
    state.children=new Map(state.courses.map(c=>[c.id,new Set()]));
    for(const link of state.links){
      if(link.tipo==='correquisito')continue; // Não converte correquisitos em cadeias de pré-requisito.
      state.parents.get(link.para).add(link.de);
      state.children.get(link.de).add(link.para);
    }
  }
  function focusInfo(){
    const id=state.hovered||state.selected;
    if(!id)return null;
    const parents=traversal(id,state.parents),children=traversal(id,state.children);
    return {id,parents,children,related:new Set([id,...parents,...children]),before:new Set([id,...parents]),after:new Set([id,...children])};
  }
  function formatLabel(link) {return `${state.byId.get(link.de)?.nome||link.de} → ${state.byId.get(link.para)?.nome||link.para}`;}
  function validate(model,links){
    if(!model || !Array.isArray(model.disciplinas) || !Array.isArray(model.perfis) || !Array.isArray(model.eixos) || !Array.isArray(links))throw Error('Arquivos de dados incompletos.');
    const ids=new Set(model.disciplinas.map(c=>c.id));
    if(ids.size!==model.disciplinas.length)throw Error('IDs duplicados entre disciplinas.');
    for(const edge of links)if(!ids.has(edge.de)||!ids.has(edge.para)||edge.de===edge.para)throw Error('Conexão com ID inexistente: '+JSON.stringify(edge));
  }
  function buildFilters(){
    ui.filters.replaceChildren();
    [{id:'all',curto:'Todas'},...state.axes].forEach(axis=>{
      const btn=make('button','bcc-filter');btn.type='button';btn.dataset.axis=axis.id;btn.setAttribute('aria-pressed',String(axis.id==='all'));
      if(axis.id!=='all'){const dot=make('span','bcc-dot');dot.style.setProperty('--filter-color',color(axis.id));dot.setAttribute('aria-hidden','true');btn.append(dot);}
      btn.append(document.createTextNode(axis.curto||axis.nome));
      btn.addEventListener('click',()=>{state.filter=axis.id;ui.filters.querySelectorAll('button').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.axis===axis.id)));updateFocus();});
      ui.filters.append(btn);
    });
  }
  function buildGrade(){
    state.cards.clear();ui.world.querySelectorAll('.bcc-col').forEach(n=>n.remove());ui.world.style.setProperty('--bcc-profiles',String(state.profiles.length));
    for(const p of state.profiles){
      const col=make('section','bcc-col');col.dataset.profile=String(p.numero);col.setAttribute('aria-label','Perfil '+p.numero);
      const head=make('div','bcc-col-header');head.append(make('h3','',`Perfil ${p.numero}`));col.append(head);
      const stack=make('div','bcc-course-stack');
      for(const c of state.courses.filter(x=>x.perfil===p.numero)){
        const card=make('div','bcc-course');card.dataset.course=c.id;card.dataset.eixo=c.eixo;card.dataset.optativa=String(Boolean(c.optativa));
        const btn=make('button','bcc-course-btn');btn.type='button';btn.dataset.select=c.id;btn.setAttribute('aria-pressed','false');btn.setAttribute('aria-label',`Explorar ${c.nome}, perfil ${c.perfil}`);
        btn.append(make('span','bcc-course-name',c.nome));
        if(c.optativa){const text=c.nome.toLowerCase().includes('extensão')?'extensão':c.nome.toLowerCase().includes('complementares')?'atividade':'optativa';btn.append(make('span','bcc-opt-label',text));}
        btn.addEventListener('click',()=>{
          // Blocos de Formação Tecnológica/Complementar abrem o catálogo correspondente
          // diretamente, sem selecionar o card nem exigir clique no painel lateral.
          const optativaFormacao=c.optativa && /optativa/i.test(c.nome);
          if(optativaFormacao){
            state.selected=null;
            state.hovered=null;
            renderDetails();
            updateFocus();
            openOptativas(/complementar/i.test(c.nome)?'formacao_complementar':'formacao_tecnologica');
            return;
          }
          state.selected=state.selected===c.id?null:c.id;
          state.hovered=null;renderDetails();updateFocus();
        });
        btn.addEventListener('focus',()=>{state.hovered=c.id;updateFocus();});
        btn.addEventListener('blur',()=>{if(state.hovered===c.id){state.hovered=null;updateFocus();}});
        card.addEventListener('pointerenter',e=>{if(e.pointerType==='mouse'||e.pointerType==='pen'){state.hovered=c.id;updateFocus();}});
        card.addEventListener('pointerleave',()=>{if(state.hovered===c.id){state.hovered=null;updateFocus();}});
        card.append(btn);stack.append(card);state.cards.set(c.id,card);
      }
      col.append(stack);ui.world.append(col);
    }
    requestRedraw();
  }
  function makePath(rFrom,rTo,worldRect,link){
    const left=worldRect.left,top=worldRect.top;
    if(link.tipo==='correquisito' && state.byId.get(link.de).perfil===state.byId.get(link.para).perfil){
      const fromAbove=rFrom.top<rTo.top;const a=fromAbove?rFrom:rTo,b=fromAbove?rTo:rFrom;
      const x=a.right-left+11,y1=a.top-top+a.height*.5,y2=b.top-top+b.height*.5;
      return `M ${(x-11).toFixed(1)} ${y1.toFixed(1)} C ${(x+4).toFixed(1)} ${y1.toFixed(1)}, ${(x+4).toFixed(1)} ${y2.toFixed(1)}, ${(x-11).toFixed(1)} ${y2.toFixed(1)}`;
    }
    const x1=rFrom.right-left, y1=rFrom.top-top+rFrom.height*.5, x2=rTo.left-left, y2=rTo.top-top+rTo.height*.5;
    const m=Math.max(20,(x2-x1)*.46);
    return `M ${x1.toFixed(1)} ${y1.toFixed(1)} C ${(x1+m).toFixed(1)} ${y1.toFixed(1)}, ${(x2-m).toFixed(1)} ${y2.toFixed(1)}, ${x2.toFixed(1)} ${y2.toFixed(1)}`;
  }
  function drawLines(){
    if(!state.courses.length)return;
    const rect=ui.world.getBoundingClientRect();
    const w=ui.world.scrollWidth,h=ui.world.scrollHeight;
    ui.svg.setAttribute('viewBox',`0 0 ${w} ${h}`);ui.svg.setAttribute('width',w);ui.svg.setAttribute('height',h);
    const fragment=document.createDocumentFragment();state.edges=[];
    state.links.forEach((link,i)=>{
      const a=state.cards.get(link.de)?.getBoundingClientRect(),b=state.cards.get(link.para)?.getBoundingClientRect();
      if(!a||!b)return;
      const pathD=makePath(a,b,rect,link);
      const line=svgEl('path',{d:pathD,class:`bcc-edge${link.tipo==='correquisito'?' is-correquisite':link.tipo==='alternativo'?' is-alternative':''}`});
      const particle=svgEl('circle',{r:'2.5',class:'bcc-particle',fill:color(state.byId.get(link.de).eixo)});
      particle.style.color=color(state.byId.get(link.de).eixo);
      const move=svgEl('animateMotion',{path:pathD,dur:`${2.25+(i%3)*.26}s`,begin:`-${(i*.37)%2}s`,repeatCount:'indefinite',calcMode:'linear'});
      particle.append(move);
      fragment.append(line,particle);state.edges.push({link,line,particle});
    });
    ui.svg.replaceChildren(fragment);updateFocus();
  }
  function requestRedraw(){cancelAnimationFrame(state.raf);state.raf=requestAnimationFrame(drawLines);}
  function updateFocus(){
    const focus=focusInfo();
    for(const [id,card] of state.cards){
      const c=state.byId.get(id);
      const fadeByAxis=state.filter!=='all'&&c.eixo!==state.filter;
      const fadeByFocus=focus&&!focus.related.has(id);
      card.classList.toggle('is-faded',Boolean(fadeByAxis||fadeByFocus));
      card.classList.toggle('is-selected',state.selected===id);
      card.querySelector('button').setAttribute('aria-pressed',String(state.selected===id));
    }
    for(const {link,line,particle} of state.edges){
      const highlighted=focus && link.tipo!=='correquisito' && (focus.before.has(link.de)&&focus.before.has(link.para)||focus.after.has(link.de)&&focus.after.has(link.para));
      const mutedByFilter=state.filter!=='all'&&(state.byId.get(link.de).eixo!==state.filter&&state.byId.get(link.para).eixo!==state.filter);
      line.classList.toggle('is-focused',Boolean(highlighted));
      line.classList.toggle('is-faded',Boolean((focus&&!highlighted)||(!focus&&mutedByFilter)));
      if(highlighted)line.style.stroke=color(state.byId.get(link.de).eixo);else line.style.stroke='';
      particle.classList.toggle('is-visible',Boolean(highlighted&&!state.reduceMotion.matches));
    }
  }
  function pillList(where,ids){
    const wrap=make('div','bcc-detail-pills');
    if(!ids.length){wrap.append(make('span','bcc-detail-nothing',where==='requires'?'Nenhum vínculo com outra disciplina':'Nenhuma disciplina ligada diretamente'));return wrap;}
    ids.forEach(id=>{const course=state.byId.get(id);if(!course)return;const btn=make('button','bcc-detail-pill',course.nome);btn.type='button';btn.style.borderLeftColor=color(course.eixo);btn.addEventListener('click',()=>{state.selected=id;state.hovered=null;renderDetails();updateFocus();state.cards.get(id)?.scrollIntoView({block:'nearest',inline:'nearest',behavior:state.reduceMotion.matches?'instant':'smooth'});});wrap.append(btn);});
    return wrap;
  }
  function renderDetails(){
    ui.detail.replaceChildren();
    if(!state.selected){ui.detail.append(make('p','bcc-empty','Selecione uma disciplina para descobrir o que ela exige e o que libera. As conexões relevantes aparecem destacadas na grade.'));return;}
    const c=state.byId.get(state.selected);
    const h=make('h2','bcc-detail-title',c.nome), meta=make('p','bcc-detail-meta',`Perfil ${c.perfil} · ${state.axes.find(a=>a.id===c.eixo)?.nome||''}`);
    ui.detail.append(h,meta);
    ui.detail.append(make('p','bcc-kind',`${c.natureza || 'Obrigatória'} · ${c.creditos || '?'} crédito(s) · ${c.horas || '?'}h`));
    const condition=make('section','bcc-detail-section');
    condition.append(make('h3','','Condição completa no PPC'),make('p','bcc-requirement',c.requisito_texto || 'Nenhum'));
    ui.detail.append(condition);
    const demands=state.links.filter(r=>r.para===c.id && r.tipo!=='correquisito').map(r=>r.de);
    const unlocks=state.links.filter(r=>r.de===c.id && r.tipo!=='correquisito').map(r=>r.para);
    const co=state.links.filter(r=>r.tipo==='correquisito' && (r.de===c.id || r.para===c.id)).map(r=>r.de===c.id?r.para:r.de);
    for(const [title,items,key] of [['Exige',demands,'requires'],['Libera',unlocks,'unlocks']]){
      const section=make('section','bcc-detail-section');section.append(make('h3','',title),pillList(key,items));ui.detail.append(section);
    }
    if(co.length){const section=make('section','bcc-detail-section');section.append(make('h3','','Correquisito · PPC BCDIA 2026'),pillList('unlocks',co));ui.detail.append(section);}
  }
  function updateNavigation(){
    const max=ui.scroll.scrollWidth-ui.scroll.clientWidth;
    ui.prev.disabled=ui.scroll.scrollLeft<4;ui.next.disabled=max-ui.scroll.scrollLeft<4;
    const ratio=max>0?ui.scroll.clientWidth/ui.scroll.scrollWidth:1;
    ui.thumb.style.width=`${Math.min(100,ratio*100)}%`;
    ui.thumb.style.transform=`translateX(${max>0?(ui.scroll.scrollLeft/max)*(1-ratio)*100/ratio:0}%)`;
    const cols=[...ui.world.querySelectorAll('.bcc-col')];
    const start=Math.max(1,cols.findIndex(c=>c.offsetLeft+c.offsetWidth>ui.scroll.scrollLeft+5)+1);
    const end=Math.max(start,cols.filter(c=>c.offsetLeft<ui.scroll.scrollLeft+ui.scroll.clientWidth-5).length);
    ui.nav.textContent=`Perfis ${start}–${end||start} de ${state.profiles.length}`;
  }
  function scrollByColumn(direction){ui.scroll.scrollBy({left:direction*222,behavior:state.reduceMotion.matches?'instant':'smooth'});}
  function createEditor(){
    const fill=(select)=>{select.replaceChildren();state.courses.forEach(c=>{const opt=make('option','',`P${c.perfil} · ${c.nome}`);opt.value=c.id;select.append(opt);});};
    fill(ui.from);fill(ui.to);ui.from.value='ip';ui.to.value='ed';
    renderLinksList();
  }
  function renderLinksList(){
    ui.list.replaceChildren();
    state.links.forEach((r,index)=>{
      const row=make('div','bcc-link-row');const label=make('span','',formatLabel(r));label.append(make('small','',`${r.tipo==='correquisito'?'Correquisito':'Pré-requisito'} · ${r.confirmada?'confirmada':'pendente de revisão'}`));
      const actions=make('div','bcc-link-actions');
      const ok=make('button','bcc-confirm-link',r.confirmada?'✓ Confirmada':'Confirmar');ok.type='button';ok.setAttribute('aria-pressed',String(Boolean(r.confirmada)));ok.setAttribute('aria-label',(r.confirmada?'Desmarcar confirmação: ':'Confirmar: ')+formatLabel(r));
      ok.addEventListener('click',()=>{state.links[index].confirmada=!Boolean(state.links[index].confirmada);renderLinksList();ui.editorMessage.textContent='Status atualizado na prévia. Exporte o JSON para salvar.';});
      const del=make('button','bcc-remove-link', '×');del.type='button';del.title='Remover ligação';del.setAttribute('aria-label','Remover '+formatLabel(r));
      del.addEventListener('click',()=>{state.links.splice(index,1);refreshLinks();ui.editorMessage.textContent='Ligação removida na prévia. Exporte o JSON para salvar a alteração.';});
      actions.append(ok,del);row.append(label,actions);ui.list.append(row);
    });
    ui.counter.textContent=`${state.links.length} ligações · ${state.links.filter(x=>!x.confirmada).length} pendentes`;
  }
  function refreshLinks(){rebuildAdjacency();renderLinksList();requestRedraw();renderDetails();}
  function addLink(){
    const de=ui.from.value,para=ui.to.value,tipo=ui.type.value;
    if(!de||!para||de===para){ui.editorMessage.textContent='Escolha duas disciplinas diferentes.';return;}
    if(state.links.some(r=>r.de===de&&r.para===para)){ui.editorMessage.textContent='Esta ligação já existe na lista.';return;}
    // Não deixa adicionar pré-requisito que gera ciclo com os vínculos existentes.
    if(tipo==='pre-requisito'&&traversal(para,state.children).has(de)){ui.editorMessage.textContent='Este pré-requisito criaria um ciclo. Confira as disciplinas escolhidas.';return;}
    state.links.push({de,para,tipo,confirmada:false});refreshLinks();ui.editorMessage.textContent='Ligação adicionada na prévia. Exporte o JSON para salvar.';
  }
  function exportLinks(){
    const json=JSON.stringify({aviso:'Relações revisadas manualmente para o CCIA; verificar com a matriz curricular oficial antes da publicação.',relacoes:state.links},null,2);
    const url=URL.createObjectURL(new Blob([json],{type:'application/json;charset=utf-8'}));
    const a=make('a');a.href=url;a.download='relacoes.json';document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),1500);
    ui.editorMessage.textContent='Arquivo exportado. Substitua data/relacoes.json no projeto para guardar as correções.';
  }
  function renderOptativas(){
    ui.optTabs.querySelectorAll('button').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.opt===state.optTab)));
    ui.optContent.replaceChildren();
    const original=state.options?.[state.optTab]||[];
    const query=(ui.optSearch.value||'').trim().toLocaleLowerCase('pt-BR');
    const list=original.filter(item=>{
      const x=typeof item==='string'?{nome:item}:item;
      return [x.nome,x.nucleo,x.pre_requisitos,x.departamento,String(x.perfil_referencia||'')].join(' ').toLocaleLowerCase('pt-BR').includes(query);
    });
    ui.optCount.textContent=`${list.length} de ${original.length} opções do PPC BCDIA`;
    if(!list.length){ui.optContent.append(make('p','bcc-opt-empty',original.length?'Nenhuma optativa corresponde à busca.':'Nenhuma optativa cadastrada.'));return;}
    for(const item of list){
      const x=typeof item==='string'?{nome:item}:item;
      const row=make('article','bcc-opt-item');
      row.append(make('strong','bcc-opt-name',x.nome));
      const summary=[];
      if(x.natureza)summary.push(x.natureza);if(x.nucleo)summary.push(x.nucleo);
      if(x.creditos!=null)summary.push(`${x.creditos} créditos`);if(x.horas!=null)summary.push(`${x.horas}h`);
      if(x.perfil_referencia)summary.push(`a partir do perfil ${x.perfil_referencia}*`);
      if(summary.length)row.append(make('small','bcc-opt-meta',summary.join(' · ')));
      if(x.pre_requisitos)row.append(make('div','bcc-opt-req',x.pre_requisitos.toLocaleLowerCase('pt-BR')==='nenhum'?'Sem pré-requisito no PPC BCDIA de 2026':`Exige: ${x.pre_requisitos}`));
      ui.optContent.append(row);
    }
  }
  function openOptativas(tab){
    state.optTab=tab||state.optTab;state.previousFocus=document.activeElement;ui.optSearch.value='';ui.optDialog.hidden=false;renderOptativas();ui.optDialog.querySelector('.bcc-dialog-panel').focus();
  }
  function closeOptativas(){ui.optDialog.hidden=true;state.previousFocus?.focus?.();}
  function bind(){
    ui.scroll.addEventListener('scroll',updateNavigation,{passive:true});
    ui.prev.addEventListener('click',()=>scrollByColumn(-1));ui.next.addEventListener('click',()=>scrollByColumn(1));
    ui.editorOpen.addEventListener('click',()=>{ui.editor.hidden=!ui.editor.hidden;ui.editorOpen.setAttribute('aria-expanded',String(!ui.editor.hidden));if(!ui.editor.hidden)ui.editor.scrollIntoView({block:'start',behavior:'smooth'});});
    ui.editorClose.addEventListener('click',()=>{ui.editor.hidden=true;ui.editorOpen.setAttribute('aria-expanded','false');ui.editorOpen.focus();});
    el('bcdia-link-add').addEventListener('click',addLink);el('bcdia-link-export').addEventListener('click',exportLinks);
    ui.optOpen.addEventListener('click',()=>openOptativas('formacao_tecnologica'));
    ui.optClose.addEventListener('click',closeOptativas);el('bcdia-dialog-backdrop').addEventListener('click',closeOptativas);
    ui.optTabs.querySelectorAll('button').forEach(btn=>btn.addEventListener('click',()=>{state.optTab=btn.dataset.opt;renderOptativas();}));
    ui.optSearch.addEventListener('input',renderOptativas);
    ui.optDialog.addEventListener('keydown',e=>{
      if(e.key==='Escape'){closeOptativas();return;}
      if(e.key==='Tab'){const items=[...ui.optDialog.querySelectorAll('button:not([disabled])')];const first=items[0],last=items[items.length-1];if(e.shiftKey&&document.activeElement===first){e.preventDefault();last.focus();}else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus();}}
    });
    addEventListener('resize',()=>{requestRedraw();updateNavigation();});
    addEventListener('ccia:bcdia-mounted',()=>{requestAnimationFrame(()=>{requestRedraw();updateNavigation();});});
    if(document.fonts?.ready)document.fonts.ready.then(requestRedraw);
    if('ResizeObserver' in window)new ResizeObserver(requestRedraw).observe(ui.world);
  }
  async function load(){
    if(window.CCIA_BCDIA_INLINE_DATA)return window.CCIA_BCDIA_INLINE_DATA;
    const urls=['data/bcdia.json','data/relacoes.json','data/optativas.json'];
    const res=await Promise.all(urls.map(u=>fetch(u)));
    if(res.some(r=>!r.ok))throw Error('Não foi possível ler data/*.json. Abra pelo servidor local ou use DEMONSTRACAO.html.');
    return {curriculum:await res[0].json(),relations:await res[1].json(),options:await res[2].json()};
  }
  async function init(){
    try {
      const data=await load();validate(data.curriculum,data.relations.relacoes);
      state.courses=data.curriculum.disciplinas;state.axes=data.curriculum.eixos;state.profiles=data.curriculum.perfis;
      state.links=data.relations.relacoes.map(r=>({...r}));state.options=data.options;
      state.byId=new Map(state.courses.map(c=>[c.id,c]));
      rebuildAdjacency();buildFilters();buildGrade();renderDetails();createEditor();bind();requestAnimationFrame(()=>{requestRedraw();updateNavigation();});
    } catch(err){console.error(err);ui.world.replaceChildren(make('p','bcc-data-note',`Não foi possível iniciar: ${err.message}`));}
  }
  init();
})();
