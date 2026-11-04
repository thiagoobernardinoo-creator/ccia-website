'use strict';
(() => {
  const config = window.CCIA_NOTAS;
  const engine = window.CCIA_FORMULA;
  if (!config || !engine) return;
  const fmt = value => Number(value).toLocaleString('pt-BR', {minimumFractionDigits:2, maximumFractionDigits:2});
  const decimal = text => {
    const value = String(text ?? '').trim().replace(',', '.');
    return value !== '' && /^(?:\d+\.?\d*|\.\d+)$/.test(value) ? Number(value) : NaN;
  };
  const newId = () => `n${Date.now().toString(36)}${Math.random().toString(36).slice(2, 9)}`;
  const blankRecord = () => ({mode:'formula',formula:'',grades:{},rows:[]});

  function mount(widget) {
    if (!widget || widget.dataset.notasReady === '1') return;
    widget.dataset.notasReady = '1';
    let saved;
    try {saved=JSON.parse(widget.dataset.notasRecord || '{}');} catch {saved=blankRecord();}
    if (Array.isArray(saved)) saved={mode:saved.length?'classic':'formula',formula:'',grades:{},rows:saved};
    if (!saved || typeof saved !== 'object') saved=blankRecord();
    const state={
      mode:saved.mode==='classic'?'classic':'formula',
      formula:typeof saved.formula==='string'?saved.formula:'',
      grades:saved.grades && !Array.isArray(saved.grades)?{...saved.grades}:{},
      rows:Array.isArray(saved.rows)?saved.rows.map(row=>({...row})):[],
    };
    let compiled=null, saving=false, mustResave=false, debounce=null, nextVersion=0;
    const shared={loaded:false,loading:false,data:null};
    const body=widget.querySelector('[data-notas-body]') || (()=>{
      widget.innerHTML='<summary><span class="ccia-notas-summary-title">Calculadora de notas</span><span class="ccia-notas-pill" data-notas-pill></span><span class="ccia-notas-summary-status" data-notas-summary></span></summary><div class="ccia-notas-body" data-notas-body></div>';
      return widget.querySelector('[data-notas-body]');
    })();
    const pill=widget.querySelector('[data-notas-pill]');
    const summary=widget.querySelector('[data-notas-summary]');
    const root=widget.closest('[data-sem-root]');
    const card=widget.closest('[data-sem-card]');
    function status(message, error=false) {
      const label=body.querySelector('[data-notas-feedback]');
      if (label) {label.textContent=message;label.classList.toggle('is-error',error);}
    }
    function updatePill() {
      if (state.mode==='classic') {
        const total=state.rows.length; pill.textContent=total?`${total} avaliação(ões)`:'Sem avaliações';
        return;
      }
      if (!compiled) {pill.textContent='Configurar';return;}
      const done=compiled.variables.filter(name=>state.grades[name] !== null && state.grades[name] !== undefined && state.grades[name] !== '').length;
      pill.textContent=`${done}/${compiled.variables.length} notas`;
    }
    async function post(payload) {
      if (!root || !card) throw new Error('Não foi possível encontrar a disciplina. Atualize a página.');
      const form=new URLSearchParams({action:'ccia_notas_salvar',nonce:config.nonce,
        period:root.dataset.period,course:root.dataset.course,kind:card.dataset.kind,id:card.dataset.id,...payload});
      const response=await fetch(config.url,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},body:form.toString()});
      const data=await response.json();
      if (!response.ok || !data.success) throw new Error(data?.data?.message || 'Não foi possível salvar.');
      widget.dataset.notasRecord=JSON.stringify(data.data.record);
      const picker=[...root.querySelectorAll('[data-sem-item]')].find(item=>item.dataset.kind===card.dataset.kind && item.dataset.id===card.dataset.id);
      if (picker) picker.dataset.notasRecord=widget.dataset.notasRecord;
      return data.data.record;
    }
    function safeCompile() {
      try {compiled=engine.compile(state.formula);} catch {compiled=null;}
      updatePill();
    }
    function completeStatus(value) {
      if (value>=6-1e-9) return {label:'Passou pela média', css:'passou'};
      if (value>=5-1e-9) return {label:'Faixa de PAC',css:'pac'};
      return {label:'Abaixo de 5,0',css:'abaixo'};
    }
    function addText(parent, tag, cls, content) {
      const element=document.createElement(tag); if(cls) element.className=cls; element.textContent=content;parent.append(element);return element;
    }
    function showResults(formulaResult) {
      const target=body.querySelector('[data-notas-results]');
      if (!target) return;
      target.replaceChildren();
      if (!compiled) return;
      const vars=compiled.variables;
      const finished=vars.filter(name=>state.grades[name] !== null && state.grades[name] !== undefined && state.grades[name] !== '');
      const pending=vars.filter(name=>!finished.includes(name));
      if (finished.length===0) {
        addText(target,'p','ccia-notas-muted','Preencha uma nota para acompanhar seu resultado.');return;
      }
      if (!pending.length) {
        try {
          const final=engine.evaluate(compiled,state.grades);
          if (final===null) throw new Error('Uma condição não foi atendida. Confira a fórmula.');
          const badge=completeStatus(final);
          const wrap=addText(target,'div',`ccia-notas-final ccia-notas-final-${badge.css}`,'');
          const left=document.createElement('div');
          addText(left,'small','','Nota final simulada');addText(left,'strong','',fmt(final));wrap.append(left);
          addText(wrap,'span','ccia-notas-result-badge',badge.label);
          addText(target,'p','ccia-notas-footnote','Resultado estimado; frequência e regras da disciplina continuam obrigatórias.');
        } catch (err) {addText(target,'p','ccia-notas-error',err.message);}
        return;
      }
      const head=addText(target,'div','ccia-notas-progress','');
      addText(head,'strong','',`${finished.length} de ${vars.length} notas registradas`);
      addText(head,'span','','Em andamento');
      const targets=addText(target,'div','ccia-notas-targets-compact','');
      for (const threshold of [5,6]) {
        const row=addText(targets,'div','ccia-notas-target-row','');
        addText(row,'span','',threshold===5?'Referência PAC · 5,0':'Média direta · 6,0');
        let requirement;
        try {requirement=engine.required(compiled,state.grades,threshold);}
        catch {requirement={error:true};}
        let label='';
        if (requirement?.error) label='Confira a fórmula';
        else if (requirement?.note===null) label='Não alcança na simulação';
        else label=`${fmt(requirement.note)} em cada pendente`;
        addText(row,'strong','',label);
      }
      addText(target,'p','ccia-notas-footnote','Estimativa considerando a mesma nota em todas as avaliações pendentes; fórmulas condicionais podem mudar o resultado.');
      const simulate=addText(target,'div','ccia-notas-simulate','');
      const label=addText(simulate,'label','','Simular mesma nota nas pendentes');
      const input=document.createElement('input');input.type='text';input.inputMode='decimal';input.placeholder='Ex.: 7,0';input.setAttribute('aria-label','Nota hipotética nas avaliações pendentes');label.append(input);
      const simResult=addText(simulate,'strong','ccia-notas-sim-value','');
      input.addEventListener('input',()=>{
        const n=decimal(input.value);
        if (!input.value.trim()) {simResult.textContent='';return;}
        if (!Number.isFinite(n)||n<0||n>10) {simResult.textContent='Nota de 0 a 10';return;}
        const simulated={...state.grades};pending.forEach(name=>{simulated[name]=n;});
        try {const value=engine.evaluate(compiled,simulated);simResult.textContent=value===null?'Não calculável':`NF estimada: ${fmt(value)}`;}
        catch(err){simResult.textContent=err.message;}
      });
    }
    function buildGradeCards() {
      const mount=body.querySelector('[data-notas-grade-cards]');
      if (!mount || !compiled) return;
      mount.replaceChildren();
      for (const name of compiled.variables) {
        const label=addText(mount,'label','ccia-notas-grade-card','');
        addText(label,'span','ccia-notas-grade-name',name);
        const input=document.createElement('input');input.type='text';input.inputMode='decimal';input.placeholder='Nota 0–10';input.autocomplete='off';
        input.value=state.grades[name] === null || state.grades[name] === undefined ? '' : String(state.grades[name]).replace('.',',');
        input.setAttribute('aria-label',`Nota ${name}`);label.append(input);
        addText(label,'small','ccia-notas-grade-hint',input.value?'Registrada':'Pendente');
        input.addEventListener('input',()=>{
          const n=decimal(input.value);
          const hint=label.querySelector('small');
          if (input.value.trim()!=='' && (!Number.isFinite(n)||n<0||n>10)) {
            hint.textContent='Use nota de 0 a 10';label.classList.add('is-invalid');clearTimeout(debounce);return;
          }
          label.classList.remove('is-invalid');
          state.grades[name]=input.value.trim()===''?null:n;
          hint.textContent=input.value.trim()===''?'Pendente':'Registrada';
          updatePill(); showResults();
          nextVersion++;
          status('Salvando automaticamente...');
          clearTimeout(debounce);debounce=setTimeout(()=>persistGrades(),950);
        });
        input.addEventListener('blur',()=>{if(debounce){clearTimeout(debounce);debounce=null;persistGrades();}});
      }
      showResults();
    }
    async function persistGrades() {
      if (state.mode!=='formula' || !compiled || !state.formula) return;
      if (saving) {mustResave=true;return;}
      const version=nextVersion;
      saving=true; summary.textContent='Salvando...';
      try {
        await post({mode:'formula',formula:state.formula,grades:JSON.stringify(state.grades)});
        status('Notas salvas automaticamente.');summary.textContent='';
      } catch (err) {status(err.message,true);summary.textContent='Não salvo';}
      finally {
        saving=false;
        if(mustResave || version!==nextVersion){mustResave=false;persistGrades();}
      }
    }
    async function submitFormula() {
      const textarea=body.querySelector('[data-notas-formula-input]');
      const formula=textarea.value.trim();let next;
      try {next=engine.compile(formula);}
      catch(err){status(err.message,true);textarea.focus();return;}
      const nextGrades={};
      for(const name of next.variables) {
        let value=state.grades[name];
        if(value===undefined){
          const legacy=state.rows.find(row=>String(row.name).trim().toUpperCase()===name && row.grade!==null);
          value=legacy ? legacy.grade : null;
        }
        nextGrades[name]=value===undefined?null:value;
      }
      const btn=body.querySelector('[data-notas-formula-save]');btn.disabled=true;
      status('Salvando fórmula...');
      try {
        await post({mode:'formula',formula,grades:JSON.stringify(nextGrades)});
        state.formula=formula;state.grades=nextGrades;compiled=next;
        render();
        status('Fórmula salva. Preencha as notas nos cartões.');
      } catch(err){status(err.message,true);btn.disabled=false;}
    }
    async function sharedRequest(action,extra={}) {
      if (!root || !card) throw new Error('Não encontramos os dados da disciplina.');
      const params=new URLSearchParams({action,nonce:config.nonce,
        period:root.dataset.period,course:root.dataset.course,
        kind:card.dataset.kind,id:card.dataset.id,...extra});
      const response=await fetch(config.url,{method:'POST',credentials:'same-origin',
        headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},body:params.toString()});
      const result=await response.json();
      if (!response.ok || !result.success) throw new Error(result?.data?.message || 'Não foi possível concluir.');
      return result.data;
    }
    async function fetchShared() {
      if (shared.loading || shared.loaded || state.mode!=='formula') return;
      shared.loading=true; drawShared();
      try {shared.data=await sharedRequest('ccia_formula_consultar');shared.loaded=true;}
      catch(err){shared.data={failed:err.message};}
      finally{shared.loading=false;drawShared();}
    }
    function drawShared() {
      const panel=body.querySelector('[data-notas-community]');
      if (!panel) return;
      panel.replaceChildren();
      addText(panel,'strong','ccia-notas-share-heading','Fórmula da comunidade');
      if (shared.loading) {addText(panel,'p','ccia-notas-muted','Consultando a biblioteca do CCIA...');return;}
      if (!shared.loaded) {
        if(shared.data?.failed){addText(panel,'p','ccia-notas-muted',shared.data.failed);return;}
        addText(panel,'p','ccia-notas-muted','Abra a calculadora para consultar a fórmula compartilhada.');return;
      }
      const data=shared.data;
      if (!data?.available) {
        addText(panel,'p','ccia-notas-muted','Ainda não há fórmula publicada para esta disciplina. Você pode sugerir a primeira.');
      } else {
        addText(panel,'p','ccia-notas-share-meta',`Versão ${data.version || 1} · referência: ${data.period || 'período não informado'}${data.professor?' · '+data.professor:''}`);
        addText(panel,'p','ccia-notas-muted','Modelo compartilhado revisado pelo CCIA. Suas notas são privadas e nunca são enviadas com a sugestão.');
        addText(panel,'pre','ccia-notas-share-formula',data.formula || '');
        const row=addText(panel,'div','ccia-notas-share-actions','');
        const use=addText(row,'button','ccia-notas-primary','Usar fórmula compartilhada');use.type='button';
        use.addEventListener('click',async()=>{
          let next;
          try {next=engine.compile(data.formula);} catch(err){status('A fórmula publicada apresentou erro: '+err.message,true);return;}
          if(state.formula!==data.formula && (state.formula || Object.values(state.grades).some(v=>v!==null && v!==''))) {
            if(!window.confirm('Aplicar o modelo compartilhado? Sua fórmula particular será substituída nesta disciplina; as notas com os mesmos nomes serão preservadas.'))return;
          }
          const keep={};for(const name of next.variables)keep[name]=state.grades[name]===undefined?null:state.grades[name];
          use.disabled=true;status('Aplicando o modelo...');
          try {await post({mode:'formula',formula:data.formula,grades:JSON.stringify(keep)});
            state.formula=data.formula;state.grades=keep;compiled=next;render();status('Fórmula compartilhada aplicada. Preencha suas notas.');}
          catch(err){status(err.message,true);use.disabled=false;}
        });
        const reportBtn=addText(row,'button','ccia-notas-mode-btn','Reportar erro');reportBtn.type='button';
        const reportForm=document.createElement('form');reportForm.className='ccia-notas-report';reportForm.hidden=true;
        const field=document.createElement('textarea');field.placeholder='Descreva o que está incorreto ou desatualizado (mínimo 8 caracteres)';
        field.maxLength=1000;field.rows=3;field.required=true;reportForm.append(field);
        const send=addText(reportForm,'button','ccia-notas-primary','Enviar relato');send.type='submit';panel.append(reportForm);
        reportBtn.addEventListener('click',()=>{reportForm.hidden=!reportForm.hidden;if(!reportForm.hidden)field.focus();});
        reportForm.addEventListener('submit',async(event)=>{event.preventDefault();send.disabled=true;
          try{const res=await sharedRequest('ccia_formula_reportar',{reason:field.value});status(res.message);reportForm.hidden=true;}
          catch(err){status(err.message,true);}finally{send.disabled=false;}
        });
      }
      const row=addText(panel,'div','ccia-notas-share-actions','');
      const btn=addText(row,'button','ccia-notas-mode-btn',data?.available?'Sugerir atualização (+15 BitSão se validada)':'Compartilhar minha fórmula (+15 BitSão se validada)');btn.type='button';
      btn.addEventListener('click',async()=>{
        if (!state.formula) {status('Primeiro informe e salve sua fórmula particular.',true);return;}
        try{engine.compile(state.formula);}catch(err){status('Revise sua fórmula antes de enviar: '+err.message,true);return;}
        if(data?.available && data.formula===state.formula){status('Você já está usando a fórmula publicada. Faça uma alteração real antes de sugerir atualização.',true);return;}
        if(!window.confirm('Enviar APENAS a expressão da fórmula para revisão do CCIA? Suas notas não serão compartilhadas.'))return;
        btn.disabled=true;
        try{const res=await sharedRequest('ccia_formula_sugerir',{formula:state.formula});status(res.message);}
        catch(err){status(err.message,true);}finally{btn.disabled=false;}
      });
    }
    function formulaUI() {
      body.innerHTML=`<div class="ccia-notas-topline"><p>Uma fórmula, cartões para cada nota.</p><button type="button" class="ccia-notas-mode-btn" data-notas-change>Usar pesos simples</button></div>
        <section class="ccia-notas-community" data-notas-community aria-label="Fórmula compartilhada pelo CCIA"></section>
        <details class="ccia-notas-editor" data-notas-editor ${state.formula?'':'open'}>
        <summary>${state.formula?'Editar fórmula da disciplina':'+ Informar fórmula da disciplina'}</summary>
        <div class="ccia-notas-editor-body"><label>Fórmula de avaliação<textarea data-notas-formula-input rows="5" spellcheck="false" placeholder="P = (P1 + P2) / 2&#10;T = (FI1 * 0.6 + FI2 * 0.4) * 0.6 + 0.4FF&#10;NF = 0.7 * P + 0.3 * T se P >= 5,5&#10;NF = 0.9 * P + 0.1 * T se P &lt; 5,5"></textarea></label>
        <p>Aceita +, −, ×, ÷, parênteses, vírgula decimal e condições “se”. A nota final deve ser NF, MF ou a última variável definida.</p>
        <button type="button" class="ccia-notas-primary" data-notas-formula-save>Gerar cartões e salvar</button></div></details>
        <div class="ccia-notas-grade-cards" data-notas-grade-cards></div>
        <p class="ccia-notas-feedback" data-notas-feedback role="status" aria-live="polite"></p>
        <div class="ccia-notas-results" data-notas-results></div>`;
      body.querySelector('[data-notas-formula-input]').value=state.formula;
      body.querySelector('[data-notas-formula-save]').addEventListener('click',submitFormula);
      body.querySelector('[data-notas-change]').addEventListener('click',()=>{
        if(state.formula && !window.confirm('Mudar para pesos simples? Sua fórmula continuará guardada para quando voltar.')) return;
        state.mode='classic';render();
      });
      drawShared();
      if (widget.open) void fetchShared();
      if (compiled) buildGradeCards();
      if (!compiled && state.formula) status('Confira a fórmula cadastrada e salve novamente.',true);
    }
    function classicEval(rows) {
      const total=rows.reduce((sum,row)=>sum+row.weight,0);
      if(!total)return null;
      const done=rows.filter(row=>row.grade!==null);
      const earned=done.reduce((sum,row)=>sum+row.grade*row.weight,0);
      const pending=total-done.reduce((sum,row)=>sum+row.weight,0);
      return {mean:earned/total,earned,total,pending,done:done.length,count:rows.length};
    }
    function legacyRow(rec) {
      const el=document.createElement('div');el.className='ccia-notas-row';el.dataset.notasId=rec.id||newId();
      el.innerHTML='<label class="ccia-notas-name">Avaliação<input data-notas-name type="text" maxlength="80" placeholder="P1, Trabalho..."></label><label class="ccia-notas-weight">Peso<input data-notas-weight inputmode="decimal" type="text"></label><label class="ccia-notas-grade">Nota<input data-notas-grade inputmode="decimal" type="text" placeholder="Pendente"></label><button type="button" data-notas-remove title="Remover">×</button>';
      el.querySelector('[data-notas-name]').value=rec.name||'';
      el.querySelector('[data-notas-weight]').value=rec.weight??'';
      el.querySelector('[data-notas-grade]').value=rec.grade??'';
      return el;
    }
    function readClassicRows() {
      const rows=[];
      for (const el of body.querySelectorAll('.ccia-notas-row')) {
        const name=el.querySelector('[data-notas-name]').value.trim();
        const weight=decimal(el.querySelector('[data-notas-weight]').value);
        const raw=el.querySelector('[data-notas-grade]').value.trim();
        const grade=raw===''?null:decimal(raw);
        if (!name || name.length>80 || !Number.isFinite(weight) || weight<=0 || weight>1000 || (grade!==null && (!Number.isFinite(grade)||grade<0||grade>10))) throw new Error('Informe nome, peso positivo e notas entre 0 e 10 (ou deixe a nota vazia).');
        rows.push({id:el.dataset.notasId,name,weight,grade});
      }
      if(rows.length>30)throw new Error('Máximo de 30 avaliações.');
      return rows;
    }
    function updateClassic() {
      const results=body.querySelector('[data-notas-results]');results.replaceChildren();
      let rows;
      try {rows=readClassicRows();}
      catch {addText(results,'p','ccia-notas-muted','Preencha as avaliações para calcular.');return;}
      if(!rows.length) {addText(results,'p','ccia-notas-muted','Adicione sua primeira avaliação.');return;}
      const c=classicEval(rows);
      if(c.pending<1e-10) {
        const badge=completeStatus(c.mean);
        const wrap=addText(results,'div',`ccia-notas-final ccia-notas-final-${badge.css}`,'');
        const side=addText(wrap,'div','','');addText(side,'small','','Média final simulada');addText(side,'strong','',fmt(c.mean));addText(wrap,'span','ccia-notas-result-badge',badge.label);
        return;
      }
      const head=addText(results,'div','ccia-notas-progress','');addText(head,'strong','',`${c.done}/${c.count} notas registradas`);addText(head,'span','','Em andamento');
      const div=addText(results,'div','ccia-notas-targets-compact','');
      for(const threshold of [5,6]){
        const required=(threshold*c.total-c.earned)/c.pending;
        const row=addText(div,'div','ccia-notas-target-row','');
        addText(row,'span','',threshold===5?'Referência PAC · 5,0':'Média direta · 6,0');
        addText(row,'strong','',required<=0?'Meta já assegurada':required>10?'Não alcançável':`${fmt(Math.ceil((required-1e-9)*100)/100)} nas restantes`);
      }
      addText(results,'p','ccia-notas-footnote','Estimativa considerando a mesma nota em todas as avaliações pendentes.');
    }
    function classicUI() {
      body.innerHTML=`<div class="ccia-notas-topline"><p>Média ponderada simples.</p><button type="button" class="ccia-notas-mode-btn" data-notas-change>Usar fórmula da disciplina</button></div>
      <div class="ccia-notas-rows" data-notas-rows></div><div class="ccia-notas-controls"><button type="button" data-notas-add>+ Avaliação</button><button type="button" class="ccia-notas-primary" data-notas-save>Salvar notas</button></div>
      <p class="ccia-notas-feedback" data-notas-feedback role="status" aria-live="polite"></p><div class="ccia-notas-results" data-notas-results></div>`;
      const rows=body.querySelector('[data-notas-rows]');state.rows.forEach(row=>rows.append(legacyRow(row)));
      body.querySelector('[data-notas-change]').addEventListener('click',()=>{state.mode='formula';render();});
      body.querySelector('[data-notas-add]').addEventListener('click',()=>{if(rows.children.length>=30)return;rows.append(legacyRow({id:newId(),name:'',weight:1,grade:null}));updateClassic();rows.lastElementChild.querySelector('input').focus();});
      rows.addEventListener('click',event=>{if(event.target.matches('[data-notas-remove]')){event.target.closest('.ccia-notas-row').remove();updateClassic();}});
      rows.addEventListener('input',()=>{status('Há alterações não salvas.');summary.textContent='Não salvo';updateClassic();});
      body.querySelector('[data-notas-save]').addEventListener('click',async()=>{
        let record;
        try {record=readClassicRows();}catch(err){status(err.message,true);return;}
        if(!record.length && state.rows.length && !window.confirm('Apagar todas as avaliações desta disciplina?')) return;
        const saveBtn=body.querySelector('[data-notas-save]');saveBtn.disabled=true;status('Salvando...');
        try {await post({mode:'classic',rows:JSON.stringify(record)});state.rows=record;status('Notas salvas na sua conta.');summary.textContent='';updatePill();}
        catch(err){status(err.message,true);}finally{saveBtn.disabled=false;}
      });
      updateClassic();
    }
    function render() {
      summary.textContent='';
      safeCompile();
      if(state.mode==='formula') formulaUI(); else classicUI();
      updatePill();
    }
    widget.addEventListener('toggle',()=>{if(widget.open && state.mode==='formula')void fetchShared();});
    render();
  }
  document.querySelectorAll('[data-notas-widget]').forEach(mount);
  document.addEventListener('ccia:notas-montado',event=>mount(event.detail?.widget));
})();
