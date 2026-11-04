(() => {
  'use strict';
  const area = document.querySelector('.ccia-progresso');
  if (!area) return;
  const container = area.querySelector('[data-ccia-course]');
  if (!container) return;
  const course = container.dataset.cciaCourse;
  const settings = window.CCIA_PROG_SETTINGS || {};
  const rows = [...area.querySelectorAll('[data-ccia-item]')];
  const globalStatus = area.querySelector('[data-ccia-sync-status]');
  const retryButton = area.querySelector('[data-ccia-retry]');
  const pending = new Map(); // Uma entrada por disciplina, sempre com a marcação mais recente.
  const saved = new Map(rows.map(row => [`${row.dataset.kind}:${row.dataset.id}`, row.dataset.status || '']));
  let sending = false;
  let stopped = false;
  let errorText = '';

  const normalize = value => String(value || '').normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('pt-BR').trim();

  const refreshButtons = row => {
    row.querySelectorAll('[data-ccia-state]').forEach(button => {
      button.setAttribute('aria-pressed', String(button.dataset.cciaState === row.dataset.status));
    });
  };

  const recalc = () => {
    const sums = { fixed: 0, tecnologica: 0, complementar: 0, geral: 0, total: 0 };
    rows.forEach(row => {
      refreshButtons(row);
      if (row.dataset.status !== 'aprovada') return;
      if (row.dataset.kind === 'fixed') { sums.fixed++; return; }
      const type = row.dataset.group;
      const value = type === 'geral' ? Number(row.dataset.hours || 0) : Number(row.dataset.credits || 0);
      if (Object.hasOwn(sums, type)) sums[type] += value;
      sums.total += value;
    });
    area.querySelectorAll('[data-ccia-meter]').forEach(meter => {
      const key = meter.dataset.cciaMeter;
      const value = sums[key] || 0;
      const target = Number(meter.dataset.target || 0);
      const valueNode = meter.querySelector('[data-ccia-value]');
      const bar = meter.querySelector('[data-ccia-bar]');
      const track = meter.querySelector('[role="progressbar"]');
      if (valueNode) valueNode.textContent = String(value);
      if (bar) bar.style.width = `${target > 0 ? Math.min(100, value * 100 / target) : 0}%`;
      if (track) track.setAttribute('aria-valuenow', String(Math.min(value, target)));
    });
  };

  const filterUpdates = [];
  area.querySelectorAll('[data-ccia-section]').forEach(section => {
    const search = section.querySelector('[data-ccia-search]');
    const status = section.querySelector('[data-ccia-status]');
    const group = section.querySelector('[data-ccia-group]');
    const clear = section.querySelector('[data-ccia-clear]');
    const showAll = section.querySelector('[data-ccia-show-all]');
    let expandedList = false;
    const count = section.querySelector('[data-ccia-count]');
    const empty = section.querySelector('[data-ccia-noresults]');
    const items = [...section.querySelectorAll('[data-ccia-item]')];
    if (!search || !status || !clear) return;
    const prepared = items.map(row => ({ row, text: normalize(row.querySelector('.ccia-prog-item-copy strong')?.textContent) }));
    const apply = () => {
      const words = normalize(search.value).split(/\s+/).filter(Boolean);
      const hasFilter = words.length > 0 || status.value !== 'all' || (group && group.value !== 'all');
      const shouldList = Boolean(hasFilter || expandedList);
      let visible = 0;
      prepared.forEach(({row, text}) => {
        const current = row.dataset.status || '';
        const matchName = words.every(word => text.includes(word));
        const matchStatus = status.value === 'all' || (status.value === 'not-started' ? !current : current === status.value);
        const matchGroup = !group || group.value === 'all' || row.dataset.group === group.value;
        row.hidden = !(shouldList && matchName && matchStatus && matchGroup);
        if (!row.hidden) visible++;
      });
      section.querySelectorAll('.ccia-prog-items h3').forEach(heading => {
        let sibling = heading.nextElementSibling;
        let any = false;
        while (sibling && sibling.tagName !== 'H3') {
          if (sibling.matches('[data-ccia-item]') && !sibling.hidden) any = true;
          sibling = sibling.nextElementSibling;
        }
        heading.hidden = !any;
      });
      if (count) count.textContent = !shouldList ? 'Digite um nome, selecione uma situação ou clique em Ver todas.' : `${visible} de ${items.length} ${section.dataset.cciaSection === 'options' ? 'optativas' : 'disciplinas'}`;
      if (empty) { empty.hidden = !shouldList || visible > 0; }
      clear.hidden = !(hasFilter || expandedList);
      if (showAll) showAll.hidden = expandedList;
    };
    search.addEventListener('input', apply);
    status.addEventListener('change', apply);
    group?.addEventListener('change', apply);
    showAll?.addEventListener('click', () => {
      expandedList = true;
      apply();
    });
    clear.addEventListener('click', () => {
      expandedList = false;
      search.value = '';
      status.value = 'all';
      if (group) group.value = 'all';
      apply();
      search.focus();
    });
    filterUpdates.push(apply);
    apply();
  });

  const updateGlobal = () => {
    if (!globalStatus) return;
    if (stopped) {
      globalStatus.textContent = `Não foi possível salvar. ${errorText || 'Verifique a conexão.'} Suas alterações ainda estão nesta página.`;
      globalStatus.dataset.sync = 'error';
    } else if (sending || pending.size) {
      globalStatus.textContent = 'Salvando alterações…';
      globalStatus.dataset.sync = 'saving';
    } else {
      globalStatus.textContent = 'Tudo salvo automaticamente.';
      globalStatus.dataset.sync = 'saved';
    }
    if (retryButton) retryButton.hidden = !stopped;
  };

  const setItemPending = (row, pendingState) => {
    row.classList.toggle('ccia-prog-pending', pendingState);
    const indicator = row.querySelector('[data-ccia-item-status]');
    if (indicator) indicator.textContent = pendingState ? 'Salvando…' : '✓ Salvo';
  };

  const keyFor = row => `${row.dataset.kind}:${row.dataset.id}`;
  const queueItem = row => {
    const key = keyFor(row);
    pending.set(key, {row, kind: row.dataset.kind, id: row.dataset.id, status: row.dataset.status || ''});
    setItemPending(row, true);
    updateGlobal();
    if (!stopped) void processQueue();
  };

  async function processQueue() {
    if (sending || stopped) return;
    if (!settings.ajaxUrl || !settings.nonce || typeof window.fetch !== 'function') {
      stopped = true;
      errorText = 'A configuração de salvamento não foi carregada.';
      updateGlobal();
      return;
    }
    const first = pending.entries().next();
    if (first.done) { updateGlobal(); return; }
    const [key, change] = first.value;
    pending.delete(key);
    sending = true;
    updateGlobal();
    try {
      const body = new URLSearchParams({
        action: 'ccia_atualizar_item_progresso',
        nonce: settings.nonce,
        curso: course,
        grupo: change.kind,
        id: change.id,
        situacao: change.status,
        semestre_periodo: document.querySelector('[data-sem-root]')?.dataset.period || '',
      });
      const response = await window.fetch(settings.ajaxUrl, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
        body: body.toString(),
      });
      const result = await response.json();
      if (!response.ok || !result?.success) {
        throw new Error(result?.data?.message || 'Erro no servidor.');
      }
      saved.set(key, change.status);
      if (!pending.has(key) && change.row.dataset.status === change.status) setItemPending(change.row, false);
      if (result.data?.semestreCleared !== false) {
        document.dispatchEvent(new CustomEvent('ccia:graduacao-salva', {
          detail: {course, kind: change.kind, id: change.id, status: change.status}
        }));
      }
    } catch (err) {
      // Mantém a marcação atual na tela e permite repetir, sem alegar que foi salva.
      if (!pending.has(key)) pending.set(key, {...change, status: change.row.dataset.status || ''});
      stopped = true;
      errorText = err?.message || 'Falha de conexão.';
    } finally {
      sending = false;
      updateGlobal();
      if (!stopped && pending.size) void processQueue();
    }
  }

  area.addEventListener('click', event => {
    const button = event.target.closest('[data-ccia-state]');
    if (!button || !area.contains(button)) return;
    const row = button.closest('[data-ccia-item]');
    if (!row) return;
    const next = row.dataset.status === button.dataset.cciaState ? '' : button.dataset.cciaState;
    row.dataset.status = next;
    recalc();
    filterUpdates.forEach(fn => fn());
    queueItem(row);
  });

  // Atualiza imediatamente o painel Minha Graduação após finalizar em Meu Semestre.
  document.addEventListener('ccia:semestre-finalizado', event => {
    const detail = event.detail || {};
    if (detail.course !== course) return;
    const row = rows.find(item => item.dataset.kind === detail.kind && item.dataset.id === detail.id);
    if (!row) return;
    const key = keyFor(row);
    if (pending.has(key)) return;
    row.dataset.status = detail.status;
    saved.set(key, detail.status);
    setItemPending(row, false);
    recalc();
    filterUpdates.forEach(fn => fn());
  });

  retryButton?.addEventListener('click', () => {
    stopped = false;
    errorText = '';
    updateGlobal();
    void processQueue();
  });

  // Evita sair da página enquanto houver gravações pendentes ou com erro.
  window.addEventListener('beforeunload', event => {
    if (!sending && !pending.size) return;
    event.preventDefault();
    event.returnValue = '';
  });

  recalc();
  updateGlobal();
})();
