'use strict';
(() => {
  const settings = window.CCIA_CALENDARIO;
  if (!settings) return;
  const weekdays = ['Dom','Seg','Ter','Qua','Qui','Sex','Sáb'];
  const pad = n => String(n).padStart(2, '0');
  const fmtDay = date => `${date.getFullYear()}-${pad(date.getMonth()+1)}-${pad(date.getDate())}`;
  const parseDay = value => { const [y,m,d] = String(value).split('-').map(Number); return new Date(y,m-1,d); };
  const longMonth = date => new Intl.DateTimeFormat('pt-BR',{month:'long',year:'numeric'}).format(date);
  const shortDay = date => new Intl.DateTimeFormat('pt-BR',{day:'2-digit',month:'short'}).format(date);
  const labelType = {prova:'Prova',trabalho:'Trabalho',atividade:'Atividade'};
  const el = (tag,className,text) => { const node=document.createElement(tag); if(className) node.className=className; if(text!==undefined) node.textContent=text; return node; };

  document.querySelectorAll('[data-cal-root]').forEach(root => {
    const period = root.dataset.period, course = root.dataset.course;
    const message = root.querySelector('[data-cal-message]');
    const form = root.querySelector('[data-cal-form]');
    const subjectsSelect = root.querySelector('[data-cal-subject]');
    const monthTitle = root.querySelector('[data-cal-month-label]');
    const days = root.querySelector('[data-cal-days]');
    const list = root.querySelector('[data-cal-event-list]');
    const listTitle = root.querySelector('[data-cal-list-title]');
    const filterButtons = [...root.querySelectorAll('[data-cal-filter]')];
    const dateInput = form.querySelector('input[name="date"]');
    const today = new Date();
    const pyear = Number(period.substring(0,4));
    const psemester = Number(period.slice(-1));
    const initMonth = Math.abs(today.getFullYear() - pyear) <= 1 ? today.getMonth() : (psemester === 1 ? 2 : 8);
    let currentMonth = new Date(Math.abs(today.getFullYear()-pyear) <= 1 ? today.getFullYear() : pyear, initMonth, 1);
    let selectedDay = null;
    let selectedFilter = 'all';
    let subjects = [];
    let events = [];
    let busy = false;

    function showMessage(text, error=false) { message.textContent = text; message.classList.toggle('is-error',error); }
    async function request(action, data={}) {
      const params = new URLSearchParams({action,nonce:settings.nonce,period,course,...data});
      const response = await fetch(settings.ajaxUrl, {method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},body:params.toString()});
      let result;
      try { result=await response.json(); } catch (_) { throw new Error('O servidor retornou uma resposta inesperada.'); }
      if (!response.ok || !result.success) throw new Error(result?.data?.message || 'Não foi possível completar a operação.');
      return result.data;
    }
    function selectedEvents() {
      return events.filter(event => (selectedFilter==='all'||event.scope===selectedFilter) && (!selectedDay || event.date===selectedDay) && event.date.substring(0,7)===`${currentMonth.getFullYear()}-${pad(currentMonth.getMonth()+1)}`);
    }
    function renderCalendar() {
      monthTitle.textContent = longMonth(currentMonth);
      days.replaceChildren();
      const start = (new Date(currentMonth.getFullYear(),currentMonth.getMonth(),1).getDay()+6)%7;
      const count = new Date(currentMonth.getFullYear(),currentMonth.getMonth()+1,0).getDate();
      const currentYearMonth = `${currentMonth.getFullYear()}-${pad(currentMonth.getMonth()+1)}`;
      for (let n=0;n<start;n++) days.append(el('span','ccia-cal-blank'));
      for (let n=1;n<=count;n++) {
        const date = `${currentYearMonth}-${pad(n)}`;
        const relevant = events.filter(event => event.date===date && (selectedFilter==='all' || event.scope===selectedFilter));
        const button = el('button','ccia-cal-day');
        button.type='button';
        button.dataset.date=date;
        button.setAttribute('aria-label',`${n} de ${longMonth(currentMonth)}; ${relevant.length} compromissos`);
        button.setAttribute('aria-pressed',String(selectedDay===date));
        if (date===fmtDay(today)) button.classList.add('is-today');
        if (selectedDay===date) button.classList.add('is-selected');
        const num=el('strong','',String(n)); button.append(num);
        if (relevant.length) {
          const dots=el('span','ccia-cal-dots');
          if (relevant.some(event=>event.scope==='comunidade')) dots.append(el('i','is-community'));
          if (relevant.some(event=>event.scope==='pessoal')) dots.append(el('i','is-personal'));
          button.append(dots);
        }
        days.append(button);
      }
      renderList();
    }
    function renderList() {
      const visible = selectedEvents();
      listTitle.textContent = selectedDay ? `Compromissos de ${shortDay(parseDay(selectedDay))}` : 'Datas do mês';
      list.replaceChildren();
      if (!subjects.length) {
        list.append(el('p','ccia-cal-empty','Adicione disciplinas em Meu Semestre para usar o calendário.'));
        return;
      }
      if (!visible.length) {
        list.append(el('p','ccia-cal-empty',selectedDay?'Nenhuma atividade neste dia.':'Nenhuma data cadastrada neste mês.'));
        return;
      }
      visible.forEach(event => {
        const article=el('article','ccia-cal-entry');
        const top=el('div','ccia-cal-entry-top');
        const when=el('span','ccia-cal-entry-date',shortDay(parseDay(event.date))+(event.time ? ` · ${event.time}` : ''));
        const scope=el('span','ccia-cal-badge '+(event.scope==='pessoal'?'is-private':'is-public'),event.scope==='pessoal'?'Pessoal':(event.pending?'Aguardando revisão':'Compartilhado'));
        top.append(when,scope);
        article.append(top,el('strong','ccia-cal-entry-title',event.title),el('div','ccia-cal-entry-course',`${event.discipline} · ${labelType[event.type]||event.type}`));
        if (event.notes) article.append(el('p','ccia-cal-entry-notes',event.notes));
        if (event.scope==='comunidade') {
          const tag = event.professor ? `Prof.: ${event.professor}` : (event.turma ? `Turma antiga: ${event.turma}` : '');
          if (tag) article.append(el('small','ccia-cal-entry-turma',tag));
        }
        if (event.canDelete) {
          const remove=el('button','ccia-cal-delete','Remover');
          remove.type='button'; remove.dataset.deleteId=String(event.id);
          article.append(remove);
        }
        list.append(article);
      });
    }
    function renderSelect() {
      const old=subjectsSelect.value;
      subjectsSelect.replaceChildren();
      subjects.forEach(subject => {
        const option=el('option','',subject.name+(subject.professor?` · Prof.: ${subject.professor}`:''));
        option.value=`${subject.kind}:${subject.id}`;
        subjectsSelect.append(option);
      });
      if (subjects.some(s=>`${s.kind}:${s.id}`===old)) subjectsSelect.value=old;
      root.querySelector('[data-cal-open-form]').disabled=subjects.length===0;
      if (!subjects.length) form.hidden=true;
    }
    async function load(){
      const data=await request('ccia_cal_feed');
      subjects=data.subjects||[];
      events=data.events||[];
      renderSelect(); renderCalendar();
    }

    root.querySelector('[data-cal-open-form]').addEventListener('click',()=>{
      form.hidden=false; dateInput.value=dateInput.value||fmtDay(today);
      form.scrollIntoView({behavior:'smooth',block:'nearest'});
    });
    root.querySelector('[data-cal-close-form]').addEventListener('click',()=>{form.hidden=true;});
    root.querySelector('[data-cal-prev]').addEventListener('click',()=>{currentMonth=new Date(currentMonth.getFullYear(),currentMonth.getMonth()-1,1);selectedDay=null;renderCalendar();});
    root.querySelector('[data-cal-next]').addEventListener('click',()=>{currentMonth=new Date(currentMonth.getFullYear(),currentMonth.getMonth()+1,1);selectedDay=null;renderCalendar();});
    root.querySelector('[data-cal-today]').addEventListener('click',()=>{currentMonth=new Date(today.getFullYear(),today.getMonth(),1);selectedDay=fmtDay(today);renderCalendar();});
    days.addEventListener('click',event=>{
      const button=event.target.closest('[data-date]'); if(!button) return;
      selectedDay=selectedDay===button.dataset.date ? null : button.dataset.date;
      renderCalendar();
    });
    filterButtons.forEach(button=>button.addEventListener('click',()=>{
      selectedFilter=button.dataset.calFilter;
      filterButtons.forEach(b=>b.classList.toggle('is-active',b===button));
      renderCalendar();
    }));
    form.addEventListener('submit',async event=>{
      event.preventDefault(); if(busy) return;
      const values=new FormData(form);
      const [kind,id]=String(subjectsSelect.value).split(':');
      if (!kind || !id) {showMessage('Selecione uma disciplina.',true);return;}
      const subject=subjects.find(s=>s.kind===kind&&s.id===id);
      if (values.get('scope')==='comunidade' && !subject?.professor) {
        showMessage('Escolha o professor da disciplina em Meu Semestre antes de compartilhar uma data.',true);
        return;
      }
      busy=true; const save=form.querySelector('[type="submit"]'); save.disabled=true; showMessage('Salvando data...');
      try {
        const result=await request('ccia_cal_criar',{
          kind,id,title:values.get('title'),type:values.get('type'),date:values.get('date'),
          time:values.get('time'),scope:values.get('scope'),notes:values.get('notes'),
        });
        const month=parseDay(values.get('date'));
        currentMonth=new Date(month.getFullYear(),month.getMonth(),1);
        selectedDay=null;
        form.reset(); form.hidden=true;
        await load(); showMessage(result.message);
      } catch(error) {showMessage(error.message,true);}
      finally {busy=false; save.disabled=false;}
    });
    list.addEventListener('click',async event=>{
      const button=event.target.closest('[data-delete-id]'); if(!button||busy) return;
      if (!window.confirm('Remover este compromisso do calendário?')) return;
      busy=true;button.disabled=true;showMessage('Removendo...');
      try { const result=await request('ccia_cal_apagar',{id:button.dataset.deleteId});await load();showMessage(result.message); }
      catch(error) {showMessage(error.message,true);button.disabled=false;}
      finally {busy=false;}
    });
    document.addEventListener('ccia:semestre-alterado',event=>{
      const data=event.detail||{};
      if(data.period!==period||data.course!==course) return;
      void load().then(()=>showMessage('Calendário atualizado após a alteração em Meu Semestre.')).catch(e=>showMessage(e.message,true));
    });
    document.addEventListener('ccia:graduacao-salva',()=>{ void load().catch(e=>showMessage(e.message,true)); });
    load().then(()=>showMessage('Datas atualizadas.')).catch(e=>showMessage(e.message,true));
  });
})();
