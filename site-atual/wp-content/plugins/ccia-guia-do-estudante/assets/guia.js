(function(){'use strict';
const root=document.getElementById('ccia-guia');if(!root)return;
const SETTINGS=window.CCIA_GUIA||{};
const $=(id)=>document.getElementById(id);
const fmt=(n,max=2)=>new Intl.NumberFormat('pt-BR',{minimumFractionDigits:0,maximumFractionDigits:max}).format(n);
const read=(id)=>{const s=$(id).value.trim().replace(',','.');return s===''?null:Number(s);};
const esc=(s)=>String(s??'').replace(/[&<>"']/g,(c)=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const number=(x)=> x===''||x===null||x===undefined?null:(Number.isFinite(Number(x))?Number(x):null);
const indexCalc=(base,rows)=>{
 let ci=number(base.ci)||0,score=number(base.score)||0,cd=number(base.cd)||0,cs=number(base.cs)||0;
 if([ci,score,cd,cs].some((x)=>x<0))return {error:'Os totais do histórico não podem ser negativos.'};
 let missing=0;
 for (const row of rows){
   const c=number(row.credits),status=row.status;
   if(c===null||c<=0||c>40)continue;
   ci+=c;
   if(status==='desistente')cd+=c;
   else if(status==='suspensa')cs+=c;
   else if(status==='cursada'){
     const grade=number(row.grade);
     if(grade===null||grade<0||grade>10)missing++;
     else score+=grade*c;
   }
 }
 if(ci<=0)return {error:'Preencha os créditos inscritos ou adicione uma disciplina.'};
 if(cd+cs>ci+1e-8)return {error:'Créditos desistentes/suspensos não podem superar os inscritos.'};
 if(missing)return {error:`Informe as notas de ${missing} disciplina${missing>1?'s':''} para calcular.`,ci,missing};
 if(score > ci*10 + 0.00001)return {error:'A soma de notas ponderadas supera o máximo possível para os créditos inscritos.'};
 return {id: (score/ci)*(2-(2*cd+cs)/ci)*1000,ci,score,cd,cs};
};
let course=SETTINGS.preferred==='bcdia'?'bcdia':'bcc', path='estagio';
let saved=(SETTINGS.saved && typeof SETTINGS.saved==='object')?SETTINGS.saved:{};
let state={base:{score:'',ci:'',cd:'',cs:''},rows:[]};
if(saved.base&&typeof saved.base==='object')for(const key of ['score','ci','cd','cs'])state.base[key]=saved.base[key]??'';
if(Array.isArray(saved.rows))state.rows=saved.rows.slice(0,160).map(r=>({name:String(r.name||''),credits:r.credits??4,grade:r.grade??'',status:r.status||'cursada',key:r.key||''}));
for(const key of ['score','ci','cd','cs'])$(('cg-'+key)).value=state.base[key];
const rowContainer=$('cg-rows');
function syncBase(){for(const key of ['score','ci','cd','cs'])state.base[key]=$(('cg-'+key)).value.trim();}
function renderResult(){
 syncBase();const x=indexCalc(state.base,state.rows);
 $('cg-id-result').textContent=x.error?'—':fmt(x.id,2);
 $('cg-total-ci').textContent=x.ci?fmt(x.ci):'—';
 $('cg-id-status').textContent=x.error||'Simulação calculada com os dados informados. Compare com o resultado oficial no SIGA.';
 $('cg-id-status').classList.toggle('cg-error',Boolean(x.error));
}
function renderRows(){
 rowContainer.innerHTML='';
 if(!state.rows.length)rowContainer.innerHTML='<p class="cg-note">Nenhuma disciplina lançada. Use “+ Disciplina” ou importe apenas registros que ainda não estejam nos totais históricos.</p>';
 state.rows.forEach((r,i)=>{
  const item=document.createElement('div');item.className='cg-course-row';
  item.innerHTML='<label>Disciplina <input type="text" data-f="name" maxlength="140" value="'+esc(r.name)+'" placeholder="Nome (opcional)"></label>'+
   '<label>Créditos <input type="number" data-f="credits" min="0.5" max="40" step="0.5" value="'+esc(r.credits)+'"></label>'+
   '<label>Situação <select data-f="status"><option value="cursada" '+(r.status==='cursada'?'selected':'')+'>Cursada / nota</option><option value="desistente" '+(r.status==='desistente'?'selected':'')+'>Desistente</option><option value="suspensa" '+(r.status==='suspensa'?'selected':'')+'>Suspensa/cancelada</option></select></label>'+
   '<label>Nota (0 a 10) <input type="number" data-f="grade" min="0" max="10" step="0.01" inputmode="decimal" '+(r.status==='cursada'?'':'disabled')+' value="'+esc(r.grade)+'" placeholder="Nota final"></label>'+
   '<button class="cg-remove" type="button" aria-label="Remover disciplina">×</button>';
  item.querySelectorAll('[data-f]').forEach(input=>input.addEventListener('input',()=>{const f=input.dataset.f;state.rows[i][f]=input.value; if(f==='status')renderRows();else renderResult();}));
  item.querySelector('.cg-remove').addEventListener('click',()=>{state.rows.splice(i,1);renderRows();});
  rowContainer.appendChild(item);
 });
 renderResult();
}
$('cg-add-row').addEventListener('click',()=>{if(state.rows.length>=160){$('cg-import-note').textContent='Limite de 160 disciplinas por cenário.';return;}state.rows.push({name:'',credits:4,grade:'',status:'cursada',key:''});renderRows();const last=rowContainer.lastElementChild;last?.querySelector('input[data-f="name"]')?.focus();});
$('cg-reset').addEventListener('click',()=>{if(!window.confirm('Limpar os dados da simulação nesta tela? Os cenários salvos continuarão na conta até que você clique em Salvar cenário.'))return;state={base:{score:'',ci:'',cd:'',cs:''},rows:[]};for(const k of ['score','ci','cd','cs'])$('cg-'+k).value='';renderRows();$('cg-save-status').textContent='Cenário limpo nesta tela.';});
for(const key of ['score','ci','cd','cs'])$('cg-'+key).addEventListener('input',renderResult);
$('cg-import').addEventListener('click',()=>{
 const imported=Array.isArray(SETTINGS.importCourses)?SETTINGS.importCourses.filter(x=>x.course===course):[];
 if(!imported.length){$('cg-import-note').textContent='Nenhuma disciplina marcada foi encontrada para este curso na Minha Graduação.';return;}
 if(!window.confirm('Importar disciplinas da Minha Graduação sem notas? Se os mesmos créditos já estiverem nos totais do seu histórico, haverá contagem dupla. Continue somente se vai preencher o histórico por disciplinas.'))return;
 let count=0;const found=new Set(state.rows.map(x=>x.key).filter(Boolean));
 for(const item of imported){const key=String(course+'|'+item.id);if(found.has(key)||state.rows.length>=160)continue;state.rows.push({name:item.name,credits:item.credits,grade:'',status:'cursada',key});found.add(key);count++;}
 renderRows();$('cg-import-note').textContent=`${count} disciplina(s) importada(s). As notas não ficam salvas na Minha Graduação; preencha-as para uma estimativa válida.`;
});
$('cg-save').addEventListener('click',async()=>{
 const button=$('cg-save'); if(!SETTINGS.canSave){$('cg-save-status').textContent='É necessário entrar com uma conta verificada.';return;}
 syncBase();button.disabled=true;$('cg-save-status').textContent='Salvando…';
 try{const data=new URLSearchParams();data.set('action','ccia_guia_salvar_cenarios');data.set('nonce',SETTINGS.nonce);data.set('payload',JSON.stringify(state));
 const res=await fetch(SETTINGS.ajax,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},body:data.toString()});const result=await res.json();if(!res.ok||!result.success)throw new Error(result?.data?.message||'Falha ao salvar.');$('cg-save-status').textContent='Cenário salvo na sua conta.';
 }catch(err){$('cg-save-status').textContent='Não foi possível salvar: '+err.message;}finally{button.disabled=false;}
});

// O PPC de cada matriz é a fonte destas combinações; não substituir por recomendações genéricas.
const paths={
 bcc:{hours:3255,required:1950,seminar:'Seminários de Computação (15 h, obrigatório)',offer:{
   estagio:[['Estágio Supervisionado 1','180 h'],['Estágio Supervisionado 2','180 h']],
   pesquisa:[['Iniciação à Pesquisa','180 h'],['Projeto de Pesquisa','180 h']],
   misto:[['Opção A: Iniciação à Pesquisa','180 h'],['+ Estágio Supervisionado 2','180 h'],['OU Opção B: Estágio Supervisionado 1','180 h'],['+ Projeto de Pesquisa','180 h']]
 },detail:'PPC BCC 2017: Estágio 1/2 e Projeto de Pesquisa exigem 130 créditos (1.950 h). A Iniciação à Pesquisa requer carta de aceite do orientador; Projeto de Pesquisa também. Estágio 2 ou Projeto de Pesquisa tem correquisito com Seminários.'},
 bcdia:{hours:3317,required:1950,seminar:'Seminários de Integração Mercado e Academia (15 h, obrigatório)',offer:{
   estagio:[['Estágio Supervisionado ou Práticas Profissionais 1','180 h'],['Estágio Supervisionado ou Práticas Profissionais 2','180 h']],
   pesquisa:[['Iniciação à Pesquisa','180 h'],['Projeto de Pesquisa','180 h']],
   misto:[['Opção A: Iniciação à Pesquisa','180 h'],['+ Estágio/Práticas Profissionais 2','180 h'],['OU Opção B: Estágio/Práticas Profissionais 1','180 h'],['+ Projeto de Pesquisa','180 h']]
 },detail:'PPC BCDIA janeiro/2026: estágio, práticas profissionais e Projeto de Pesquisa exigem 130 créditos (1.950 h). A Iniciação à Pesquisa exige carta de aceite do orientador; Projeto de Pesquisa também. Consulte os correquisitos de Seminários.'}
};
function renderPath(){
 const d=paths[course],variants=d.offer[path];
 const hours=number($('cg-completed-hours').value);
 let check='';if(hours!==null){check=hours>=d.required?'<p class="cg-eligible">A carga informada alcança 1.950 h. Isso não confirma elegibilidade: é necessário verificar quais atividades contam para o requisito e os demais pré-requisitos.</p>':'<p class="cg-warning">Faltariam aproximadamente '+fmt(d.required-hours)+' h para atingir o requisito geral de 1.950 h. Verifique o cômputo correto com a coordenação.</p>';}
 const rows=variants.map(([label,hours])=>'<div class="cg-path-step"><strong>'+esc(label)+'</strong><span>'+esc(hours)+'</span></div>').join('');
 $('cg-trilha-result').innerHTML='<div class="cg-trilha-info"><small>'+(course==='bcc'?'BCC · PPC 2017':'BCDIA · PPC janeiro/2026')+'</small><h3>'+({estagio:'Percurso profissional',pesquisa:'Percurso acadêmico',misto:'Percurso misto'}[path])+'</h3><p>São 360 horas de atividades escolhidas, mais 15 horas de Seminários no percurso de conclusão (375 h no total).</p>'+check+'<p class="cg-note">'+esc(d.detail)+'</p></div><div class="cg-path-steps">'+rows+'<div class="cg-path-seminar"><strong>+ '+esc(d.seminar)+'</strong></div></div>';
}
function selectCourse(v){course=v;document.querySelectorAll('[data-cg-course-btn]').forEach(el=>{const active=el.dataset.cgCourseBtn===course;el.classList.toggle('is-active',active);el.setAttribute('aria-pressed',active?'true':'false');});filterArticles();renderPath();}
document.querySelectorAll('[data-cg-course-btn]').forEach(el=>el.addEventListener('click',()=>selectCourse(el.dataset.cgCourseBtn)));
document.querySelectorAll('[data-cg-path]').forEach(el=>el.addEventListener('click',()=>{path=el.dataset.cgPath;document.querySelectorAll('[data-cg-path]').forEach(b=>{b.classList.toggle('is-active',b===el);b.setAttribute('aria-pressed',b===el?'true':'false');});renderPath();}));
$('cg-completed-hours').addEventListener('input',renderPath);
function filterArticles(){const q=$('cg-search').value.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().trim();let shown=0;document.querySelectorAll('.cg-article').forEach(el=>{const cv=el.dataset.cgCourse;const hay=el.dataset.cgSearch.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();let ok=(cv==='ambos'||cv===course)&&(!q||hay.includes(q));el.hidden=!ok;if(ok)shown++;});$('cg-noresults').hidden=shown!==0;}
$('cg-search').addEventListener('input',filterArticles);
document.querySelectorAll('[data-cg-focus]').forEach(el=>el.addEventListener('click',()=>{const id=el.getAttribute('href')?.slice(1);if(id)document.getElementById(id)?.classList.add('cg-focus-flash');setTimeout(()=>document.getElementById(id)?.classList.remove('cg-focus-flash'),1500);}));
renderRows();selectCourse(course);
})();
