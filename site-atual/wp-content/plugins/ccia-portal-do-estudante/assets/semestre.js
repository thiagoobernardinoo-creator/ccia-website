'use strict';
(() => {
  const config = window.CCIA_SEMESTRE;
  if (!config) return;
  const normalize = value => String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

  document.querySelectorAll('[data-sem-root]').forEach(root => {
    const picker = root.querySelector('[data-sem-picker]');
    const list = root.querySelector('[data-sem-list]');
    const cards = root.querySelector('[data-sem-cards]');
    const search = root.querySelector('[data-sem-search]');
    const status = root.querySelector('[data-sem-status]');
    const total = root.querySelector('[data-sem-total]');
    const zero = root.querySelector('[data-sem-zero]');
    const filters = [...root.querySelectorAll('[data-sem-filter]')];
    const items = [...list.querySelectorAll('[data-sem-item]')];
    const active = new Set();
    const profDialog = root.querySelector('[data-sem-prof-dialog]');
    const profForm = root.querySelector('[data-sem-prof-form]');
    const profInput = profForm.querySelector('input[name="professor"]');
    const profMessage = root.querySelector('[data-sem-prof-msg]');
    const profSuggestions = root.querySelector('[data-sem-prof-suggestions]');
    const profChoices = root.querySelector('[data-sem-prof-choices]');
    const profDifferent = root.querySelector('[data-sem-prof-different]');
    let pendingProfessor = null;
    let knownProfessors = [];
    let chooseDifferent = false;
    let confirmedProfessorKey = "";
    const profKey = value => normalize(value).replace(/^(?:professora?|profa?)\.?\s+/, '').replace(/[^a-z0-9]+/g, ' ').trim();
    function editDistance(a, b) {
      if (a === b) return 0;
      if (!a.length) return b.length;
      if (!b.length) return a.length;
      let prev = Array.from({length:b.length+1}, (_, i) => i);
      for (let i=1;i<=a.length;i++) {
        const next = [i];
        for (let j=1;j<=b.length;j++) next[j] = Math.min(next[j-1]+1,prev[j]+1,prev[j-1]+(a[i-1]===b[j-1]?0:1));
        prev=next;
      }
      return prev[b.length];
    }
    function similarNames(value) {
      const valueKey = profKey(value);
      if (valueKey.length < 2) return [];
      return knownProfessors.map(name => {
        const key = profKey(name);
        if (!key || key === valueKey) return null;
        const token = valueKey.split(' ')[0], knownToken = key.split(' ')[0];
        const isPartial = (key.startsWith(valueKey + ' ') || valueKey.startsWith(key + ' '));
        const distance = editDistance(valueKey, key);
        const firstDistance = editDistance(token, knownToken);
        const similar = isPartial || (distance <= (Math.max(valueKey.length,key.length) <= 5 ? 1 : 2))
          || (firstDistance <= 1 && token.length >= 3 && knownToken.length >= 3);
        return similar ? {name, score:isPartial?0:distance<=2?1:2} : null;
      }).filter(Boolean).sort((a,b)=>a.score-b.score || a.name.localeCompare(b.name,'pt-BR')).slice(0,5);
    }
    function showProfessorSuggestions() {
      const matches=similarNames(profInput.value.trim());
      profChoices.replaceChildren();
      profSuggestions.hidden = !matches.length;
      profDifferent.hidden = !matches.length;
      if (!matches.length) return matches;
      matches.forEach(({name})=>{
        const button=document.createElement('button');
        button.type='button'; button.className='ccia-sem-prof-choice';
        button.textContent=name;
        button.addEventListener('click',()=>{
          profInput.value=name; chooseDifferent=false; confirmedProfessorKey=profKey(name);
          profMessage.textContent='Nome existente selecionado. Agora é só salvar.';
          showProfessorSuggestions();
        });
        profChoices.append(button);
      });
      return matches;
    }
    profInput.addEventListener('input',()=>{
      chooseDifferent=false; confirmedProfessorKey="";
      profMessage.textContent='';
      showProfessorSuggestions();
    });
    profDifferent.addEventListener('click',()=>{
      chooseDifferent=true;
      profMessage.textContent='Nome diferente confirmado. Você pode salvar.';
    });
    function openProfessor(item, mode) {
      pendingProfessor = {item, mode};
      profForm.querySelector('[data-sem-prof-subject]').textContent = item.dataset.name;
      profInput.value = item.dataset.professor || '';
      profMessage.textContent = '';
      knownProfessors = [];
      chooseDifferent = false; confirmedProfessorKey = "";
      profSuggestions.hidden = true;
      profDialog.showModal();
      profInput.focus();
      void request('ccia_semestre_sugestoes_prof', item, {}).then(result=>{
        if (!pendingProfessor || pendingProfessor.item !== item || !profDialog.open) return;
        knownProfessors = Array.isArray(result.professors) ? result.professors : [];
        showProfessorSuggestions();
      }).catch(()=>{ /* A falta de sugestões não impede um cadastro manual. */ });
    }
    profForm.querySelector('[data-sem-prof-cancel]').addEventListener('click', () => profDialog.close());
    profDialog.addEventListener('close', () => { pendingProfessor = null; });
    profForm.addEventListener('submit', async event => {
      event.preventDefault();
      if (!pendingProfessor) return;
      const {item, mode} = pendingProfessor;
      const professor = profInput.value.trim().replace(/\s+/g, ' ');
      if (professor.length < 2 || professor.length > 100) {
        profMessage.textContent = 'Informe o nome do professor (2 a 100 caracteres).'; return;
      }
      if (showProfessorSuggestions().length && !chooseDifferent && confirmedProfessorKey !== profKey(professor)) {
        profMessage.textContent = 'Há um professor com nome semelhante. Se for a mesma pessoa, escolha a sugestão; se for outro docente, confirme a opção abaixo.';
        return;
      }
      const save = profForm.querySelector('[data-sem-prof-submit]');
      save.disabled = true;
      profMessage.textContent = 'Salvando...';
      try {
        if (mode === 'add') await change(item, 'add', professor);
        else {
          const result = await request('ccia_semestre_professor', item, {professor});
          item.dataset.professor = result.professor;
          const card = [...cards.querySelectorAll('[data-sem-card]')].find(c => c.dataset.kind === item.dataset.kind && c.dataset.id === item.dataset.id);
          if (card) {
            card.querySelector('[data-sem-prof-label]').textContent = `Professor(a): ${result.professor}`;
            card.querySelector('[data-sem-edit-prof]').textContent = 'Alterar';
          }
          status.textContent = 'Professor(a) salvo(a). O calendário foi atualizado.';
          document.dispatchEvent(new CustomEvent('ccia:semestre-alterado', {detail:{period:root.dataset.period,course:root.dataset.course}}));
        }
        profDialog.close();
      } catch (error) { profMessage.textContent = error.message || 'Falha ao salvar.'; }
      finally { save.disabled = false; }
    });
    let currentFilter = 'all';
    const keyFor = item => `${item.dataset.kind}:${item.dataset.id}`;
    const findItem = (kind, id) => items.find(item => item.dataset.kind === kind && item.dataset.id === id);

    function updateCount() {
      const count = cards.querySelectorAll('[data-sem-card]').length;
      total.textContent = String(count);
      zero.hidden = count > 0;
    }

    function filter() {
      const words = normalize(search.value.trim()).split(/\s+/).filter(Boolean);
      let shown = 0;
      items.forEach(item => {
        const matchesName = words.every(word => normalize(item.dataset.name).includes(word));
        const matchesGroup = currentFilter === 'all' || item.dataset.kind === currentFilter;
        const visible = item.dataset.selected !== '1' && item.dataset.finished !== '1' && matchesName && matchesGroup;
        item.hidden = !visible;
        if (visible) shown++;
      });
      list.querySelectorAll('[data-sem-group]').forEach(group => {
        group.hidden = !group.querySelector('[data-sem-item]:not([hidden])');
      });
      root.querySelector('[data-sem-empty]').hidden = shown !== 0;
    }

    function setPickerSelected(item, selected, finished = false) {
      item.dataset.selected = selected ? '1' : '0';
      item.dataset.finished = finished ? '1' : '0';
      const button = item.querySelector('[data-sem-toggle]');
      button.disabled = selected || finished;
      item.querySelector('[data-sem-button-label]').textContent = finished ? 'Finalizada' : (selected ? 'Selecionada' : '+ Adicionar');
      filter();
    }

    function makeCard(item) {
      const card = document.createElement('article');
      card.className = 'ccia-sem-card';
      card.dataset.semCard = '';
      card.dataset.kind = item.dataset.kind;
      card.dataset.id = item.dataset.id;
      const head = document.createElement('div');
      head.className = 'ccia-sem-card-heading';
      const kicker = document.createElement('span');
      kicker.className = 'ccia-sem-card-kicker';
      kicker.textContent = 'Em andamento';
      const title = document.createElement('h3');
      title.textContent = item.dataset.name;
      const detail = document.createElement('p');
      detail.textContent = item.dataset.detail;
      const prof = document.createElement('div');
      prof.className = 'ccia-sem-prof';
      const profLabel = document.createElement('span');
      profLabel.dataset.semProfLabel = '';
      profLabel.textContent = `Professor(a): ${item.dataset.professor || 'não informado'}`;
      const profButton = document.createElement('button');
      profButton.type = 'button'; profButton.dataset.semEditProf = '';
      profButton.textContent = 'Alterar';
      prof.append(profLabel, profButton);
      head.append(kicker, title, detail, prof);
      const actions = document.createElement('div');
      actions.className = 'ccia-sem-card-actions';
      const buttons = [
        {text: '✓ Aprovada', attr: 'semFinish', value: 'aprovada', className: 'ccia-sem-approved'},
        {text: 'Reprovada', attr: 'semFinish', value: 'reprovada', className: 'ccia-sem-failed'},
        {text: 'Retirar', attr: 'semRemove', value: '', className: ''},
      ];
      buttons.forEach(spec => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = spec.className;
        button.textContent = spec.text;
        if (spec.attr === 'semFinish') button.dataset.semFinish = spec.value;
        else button.dataset.semRemove = '';
        actions.append(button);
      });
      const widget = document.createElement('details');
      widget.className = 'ccia-faltas';
      widget.dataset.faltasWidget = '';
      widget.dataset.faltasTotal = item.dataset.faltasTotal || '0';
      widget.dataset.faltasPerDay = item.dataset.faltasPerDay || '2';
      widget.dataset.faltasAbsent = item.dataset.faltasAbsent || '0';
      const gradeWidget = document.createElement('details');
      gradeWidget.className = 'ccia-notas';
      gradeWidget.dataset.notasWidget = '';
      gradeWidget.dataset.notasRecord = item.dataset.notasRecord || '[]';
      card.append(head, widget, gradeWidget, actions);
      return card;
    }

    async function request(action, item, extra) {
      const payload = new URLSearchParams({
        action, nonce: config.nonce,
        period: root.dataset.period, course: root.dataset.course,
        kind: item.dataset.kind, id: item.dataset.id, ...extra,
      });
      const response = await fetch(config.url, {
        method: 'POST', credentials: 'same-origin',
        headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'},
        body: payload.toString(),
      });
      const data = await response.json();
      if (!response.ok || !data.success) throw new Error(data?.data?.message || 'Não foi possível salvar.');
      return data.data;
    }

    function inFlight(item) { return active.has(keyFor(item)); }
    async function change(item, kind, professor = '') {
      if (!item || inFlight(item)) return;
      const key = keyFor(item);
      const isFinish = kind === 'aprovada' || kind === 'reprovada';
      if (isFinish && !window.confirm(`Marcar “${item.dataset.name}” como ${kind.toUpperCase()}?\n\nEla sairá de Meu Semestre e ficará registrada em Minha Graduação.`)) return;
      active.add(key);
      status.textContent = 'Salvando alteração...';
      const card = [...cards.querySelectorAll('[data-sem-card]')]
        .find(row => row.dataset.kind === item.dataset.kind && row.dataset.id === item.dataset.id);
      if (card) card.querySelectorAll('button').forEach(button => { button.disabled = true; });
      const pickerButton = item.querySelector('[data-sem-toggle]');
      if (pickerButton) pickerButton.disabled = true;
      try {
        if (isFinish) {
          await request('ccia_semestre_finalizar', item, {status: kind});
          card?.remove();
          setPickerSelected(item, false, true);
          status.textContent = `${item.dataset.name}: ${kind === 'aprovada' ? 'aprovada' : 'reprovada'}. Registro movido para Minha Graduação.`;
          document.dispatchEvent(new CustomEvent('ccia:semestre-finalizado', {
            detail: {course: root.dataset.course, kind: item.dataset.kind, id: item.dataset.id, status: kind}
          }));
        } else if (kind === 'remove') {
          await request('ccia_semestre_alterar', item, {selected: '0'});
          card?.remove();
          setPickerSelected(item, false);
          status.textContent = 'Disciplina retirada deste semestre. Histórico preservado.';
        } else if (kind === 'add') {
          const result = await request('ccia_semestre_alterar', item, {selected: '1', professor});
          item.dataset.professor = result.professor;
          const newCard = makeCard(item);
          cards.append(newCard);
          document.dispatchEvent(new CustomEvent('ccia:faltas-montado', {detail: {widget: newCard.querySelector('[data-faltas-widget]')}}));
          document.dispatchEvent(new CustomEvent('ccia:notas-montado', {detail: {widget: newCard.querySelector('[data-notas-widget]')}}));
          setPickerSelected(item, true);
          status.textContent = 'Disciplina adicionada. Alteração salva.';
        }
        updateCount();
        document.dispatchEvent(new CustomEvent('ccia:semestre-alterado', {
          detail: {period: root.dataset.period, course: root.dataset.course}
        }));
      } catch (error) {
        status.textContent = error.message || 'Falha ao salvar. Tente novamente.';
        filter();
        if (kind === 'add') throw error;
      } finally {
        active.delete(key);
        if (card?.isConnected) card.querySelectorAll('button').forEach(button => { button.disabled = false; });
        if (pickerButton && item.dataset.selected !== '1' && item.dataset.finished !== '1') pickerButton.disabled = false;
      }
    }

    picker.addEventListener('toggle', () => {
      if (picker.open) {
        filter();
        search.focus({preventScroll: true});
      }
    });
    search.addEventListener('input', filter);
    filters.forEach(button => button.addEventListener('click', () => {
      currentFilter = button.dataset.semFilter;
      filters.forEach(b => {
        b.classList.toggle('is-active', b === button);
        b.setAttribute('aria-pressed', String(b === button));
      });
      filter();
    }));
    list.addEventListener('click', event => {
      const button = event.target.closest('[data-sem-toggle]');
      if (!button || button.disabled) return;
      openProfessor(button.closest('[data-sem-item]'), 'add');
    });
    cards.addEventListener('click', event => {
      const profButton = event.target.closest('[data-sem-edit-prof]');
      if (profButton && !profButton.disabled) {
        const c = profButton.closest('[data-sem-card]');
        const item = findItem(c.dataset.kind, c.dataset.id);
        if (item) openProfessor(item, 'edit');
        return;
      }
      const button = event.target.closest('[data-sem-remove], [data-sem-finish]');
      if (!button || button.disabled) return;
      const card = button.closest('[data-sem-card]');
      const item = findItem(card.dataset.kind, card.dataset.id);
      if (!item) return;
      void change(item, button.hasAttribute('data-sem-remove') ? 'remove' : button.dataset.semFinish);
    });

    // Quando Minha Graduação é marcada na mesma página, removemos o cartão imediatamente.
    document.addEventListener('ccia:graduacao-salva', event => {
      const detail = event.detail || {};
      if (detail.course !== root.dataset.course || !['aprovada', 'reprovada'].includes(detail.status)) return;
      const item = findItem(detail.kind, detail.id);
      if (!item) return;
      const card = [...cards.querySelectorAll('[data-sem-card]')]
        .find(row => row.dataset.kind === detail.kind && row.dataset.id === detail.id);
      card?.remove();
      setPickerSelected(item, false, true);
      updateCount();
      status.textContent = 'Disciplina finalizada em Minha Graduação.';
    });

    updateCount();
    filter();
  });
})();
