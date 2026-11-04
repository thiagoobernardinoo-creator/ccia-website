/* CCIA Portal do Estudante V0.4 — integração independente com os fluxogramas públicos.
   O clique original no bloco continua servindo para explorar pré-requisitos.
   As marcações só aparecem para usuários autorizados e são salvas pelo endpoint existente. */
(() => {
  'use strict';
  const cfg = window.CCIA_FLOW_SETTINGS;
  if (!cfg || !cfg.courses) return;

  const byCourse = {};
  const normalize = s => String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '')
    .toLocaleLowerCase('pt-BR').trim().replace(/\s+/g, ' ');
  for (const [course, raw] of Object.entries(cfg.courses)) {
    const byName = new Map();
    for (const item of raw.optionNames || []) byName.set(normalize(item.name), item.id);
    byCourse[course] = {
      fixed: {...(raw.fixed || {})}, options: {...(raw.options || {})}, byName
    };
  }
  const keys = ['bcc', 'bcdia'];
  const pending = new Map();
  let sending = false;
  let stopped = false;
  let errorText = '';
  let scheduled = false;

  function getItem(course, kind, id) {
    if (!byCourse[course] || !id) return null;
    return {course, kind, id, key: `${course}:${kind}:${id}`};
  }
  function fromCard(course, card) {
    const state = byCourse[course];
    if (!state || !card) return null;
    const id = card.dataset.course;
    if (card.dataset.optativa !== 'true') return getItem(course, 'fixed', id);
    // No BCC os blocos 'Optativa Formação ...' são vagas genéricas, não matérias individuais.
    // No BCDIA as optativas possuem nomes explícitos e são mapeadas pelo próprio catálogo.
    const name = card.querySelector('.bcc-course-name')?.textContent;
    const optionId = state.byName.get(normalize(name));
    return optionId ? getItem(course, 'options', optionId) : null;
  }
  function getStatus(item) {
    if (!item) return '';
    return byCourse[item.course]?.[item.kind]?.[item.id] || '';
  }
  function setText(node, value) { if (node && node.textContent !== value) node.textContent = value; }
  function setAttr(node, attr, value) { if (node && node.getAttribute(attr) !== value) node.setAttribute(attr, value); }
  function statusLabel(status) { return status === 'aprovada' ? '✓ Aprovada' : status === 'reprovada' ? '× Reprovada' : ''; }

  function renderBadges(root, course) {
    for (const card of root.querySelectorAll('.bcc-course[data-course]')) {
      const item = fromCard(course, card);
      if (!item) continue;
      const status = getStatus(item);
      let label = card.querySelector('.ccia-flow-badge');
      if (!label) {
        label = document.createElement('span');
        label.className = 'ccia-flow-badge';
        label.setAttribute('aria-hidden', 'true');
        // Uma indicação visual independente; não muda o comportamento do botão principal.
        card.append(label);
      }
      setText(label, statusLabel(status));
      if (label.hidden !== !status) label.hidden = !status;
      card.classList.toggle('ccia-flow-approved', status === 'aprovada');
      card.classList.toggle('ccia-flow-failed', status === 'reprovada');
      const primary = card.querySelector('.bcc-course-btn');
      if (primary) {
        const baseLabel = primary.dataset.cciaOriginalLabel || primary.getAttribute('aria-label') || '';
        if (!primary.dataset.cciaOriginalLabel) primary.dataset.cciaOriginalLabel = baseLabel;
        setAttr(primary, 'aria-label', baseLabel + (status ? ` — ${status}` : ''));
      }
    }
  }

  function buttons(item) {
    const wrap = document.createElement('div');
    wrap.className = 'ccia-flow-actions';
    wrap.dataset.cciaFlowId = item.id;
    wrap.dataset.cciaFlowCourse = item.course;
    wrap.dataset.cciaFlowKind = item.kind;
    for (const [status, text] of [['aprovada', 'Aprovada'], ['reprovada', 'Reprovada']]) {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'ccia-flow-action';
      button.dataset.cciaFlowSet = status;
      button.textContent = text;
      wrap.append(button);
    }
    return wrap;
  }

  function refreshActions(wrap, item) {
    const status = getStatus(item);
    for (const b of wrap.querySelectorAll('[data-ccia-flow-set]'))
      setAttr(b, 'aria-pressed', String(b.dataset.cciaFlowSet === status));
    const feedback = wrap.parentElement?.querySelector('.ccia-flow-feedback');
    const key = item.key;
    if (stopped && pending.has(key)) setText(feedback, 'Não salvo. Verifique a conexão e tente novamente.');
    else if (pending.has(key) || sending && inFlight === key) setText(feedback, 'Salvando…');
    else setText(feedback, status ? 'Salvo automaticamente.' : 'Sem marcação.');
  }

  function renderDetail(root, course) {
    const detail = root.querySelector('#' + (course === 'bcc' ? 'bcc-detail' : 'bcdia-detail'));
    if (!detail) return;
    const selected = root.querySelector('.bcc-course.is-selected');
    const item = fromCard(course, selected);
    if (!item || !detail.querySelector('.bcc-detail-title')) return;
    let block = detail.querySelector('.ccia-flow-personal');
    if (block && block.dataset.cciaFlowKey !== item.key) { block.remove(); block = null; }
    if (!block) {
      block = document.createElement('section');
      block.className = 'ccia-flow-personal';
      block.dataset.cciaFlowKey = item.key;
      const title = document.createElement('h3');
      title.textContent = 'Meu progresso';
      const note = document.createElement('p');
      note.className = 'ccia-flow-personal-note';
      note.textContent = 'Registro pessoal, sem alterar os pré-requisitos do mapa.';
      const feedback = document.createElement('p');
      feedback.className = 'ccia-flow-feedback';
      feedback.setAttribute('role', 'status');
      feedback.setAttribute('aria-live', 'polite');
      block.append(title, buttons(item), note, feedback);
      detail.append(block);
    }
    refreshActions(block.querySelector('.ccia-flow-actions'), item);
  }

  function renderCatalog(root, course) {
    for (const row of root.querySelectorAll('.bcc-opt-item')) {
      const name = row.querySelector('.bcc-opt-name')?.textContent;
      const id = byCourse[course]?.byName.get(normalize(name));
      if (!id) continue;
      const item = getItem(course, 'options', id);
      let block = row.querySelector('.ccia-flow-catalog-actions');
      if (!block) {
        block = document.createElement('div');
        block.className = 'ccia-flow-catalog-actions';
        block.append(buttons(item));
        const feedback = document.createElement('span');
        feedback.className = 'ccia-flow-feedback';
        feedback.setAttribute('role', 'status');
        block.append(feedback);
        row.append(block);
      }
      refreshActions(block.querySelector('.ccia-flow-actions'), item);
    }
  }

  function refresh() {
    scheduled = false;
    for (const course of keys) {
      const root = document.getElementById(course === 'bcc' ? 'ccia-bcc' : 'ccia-bcdia');
      if (!root || !byCourse[course]) continue;
      // Não altera a grade para visitantes sem conta confirmada.
      renderBadges(root, course);
      renderDetail(root, course);
      renderCatalog(root, course);
    }
  }
  function scheduleRefresh() {
    if (scheduled) return;
    scheduled = true;
    requestAnimationFrame(refresh);
  }

  let inFlight = '';
  function renderGlobalStatus() {
    for (const course of keys) {
      const root = document.getElementById(course === 'bcc' ? 'ccia-bcc' : 'ccia-bcdia');
      if (!root || !byCourse[course]) continue;
      let banner = root.querySelector('.ccia-flow-global');
      if (!banner) {
        banner = document.createElement('div');
        banner.className = 'ccia-flow-global';
        banner.setAttribute('role', 'status');
        banner.setAttribute('aria-live', 'polite');
        banner.innerHTML = '<span></span><button type="button" data-ccia-flow-retry hidden>Tentar novamente</button>';
        root.querySelector('.bcc-heading')?.after(banner);
      }
      const span = banner.querySelector('span');
      const retry = banner.querySelector('[data-ccia-flow-retry]');
      let message = 'Sua graduação: marcações pessoais sincronizadas com Minha Conta.';
      if (stopped) message = `Falha ao salvar. ${errorText || 'Verifique a conexão.'}`;
      else if (sending || pending.size) message = 'Salvando marcações…';
      setText(span, message);
      if (retry && retry.hidden !== !stopped) retry.hidden = !stopped;
      banner.dataset.sync = stopped ? 'error' : (sending || pending.size ? 'saving' : 'saved');
    }
    scheduleRefresh();
  }

  function queueSave(item, status) {
    byCourse[item.course][item.kind][item.id] = status;
    pending.set(item.key, {...item, status});
    renderGlobalStatus();
    if (!stopped) void processQueue();
  }

  async function processQueue() {
    if (sending || stopped) return;
    if (!cfg.ajaxUrl || !cfg.nonce || typeof fetch !== 'function') {
      stopped = true; errorText = 'Configuração de salvamento indisponível.';
      renderGlobalStatus(); return;
    }
    const first = pending.entries().next();
    if (first.done) { renderGlobalStatus(); return; }
    const [key, change] = first.value;
    pending.delete(key);
    sending = true;
    inFlight = key;
    renderGlobalStatus();
    try {
      const body = new URLSearchParams({
        action: 'ccia_atualizar_item_progresso', nonce: cfg.nonce,
        curso: change.course, grupo: change.kind, id: change.id, situacao: change.status
      });
      const response = await fetch(cfg.ajaxUrl, {
        method: 'POST', credentials: 'same-origin',
        headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'},
        body: body.toString()
      });
      const result = await response.json();
      if (!response.ok || !result?.success) throw new Error(result?.data?.message || 'Erro no servidor.');
    } catch (err) {
      // A alteração visual é mantida, mas nunca indicada como gravada até uma resposta positiva.
      if (!pending.has(key)) pending.set(key, {...change, status: getStatus(change)});
      stopped = true;
      errorText = err?.message || 'Erro de conexão.';
    } finally {
      inFlight = '';
      sending = false;
      renderGlobalStatus();
      if (!stopped && pending.size) void processQueue();
    }
  }

  document.addEventListener('click', event => {
    const button = event.target.closest('[data-ccia-flow-set], [data-ccia-flow-retry]');
    if (!button) return;
    if (button.matches('[data-ccia-flow-retry]')) {
      event.stopPropagation();
      stopped = false; errorText = '';
      renderGlobalStatus(); void processQueue();
      return;
    }
    const holder = button.closest('[data-ccia-flow-id]');
    if (!holder) return;
    const item = getItem(holder.dataset.cciaFlowCourse, holder.dataset.cciaFlowKind, holder.dataset.cciaFlowId);
    if (!item || !byCourse[item.course]?.[item.kind]) return;
    event.stopPropagation();
    const next = getStatus(item) === button.dataset.cciaFlowSet ? '' : button.dataset.cciaFlowSet;
    queueSave(item, next);
  });

  window.addEventListener('beforeunload', event => {
    if (!sending && !pending.size) return;
    event.preventDefault(); event.returnValue = '';
  });

  // Os fluxogramas criam os cards assíncronamente e a SPA move a mesma grade entre abas.
  // A observação de inserções é idempotente; não observa alterações de estilo/atributos.
  const observer = new MutationObserver(records => {
    if (records.some(record => record.addedNodes.length || record.removedNodes.length)) scheduleRefresh();
  });
  observer.observe(document.body, {subtree:true, childList:true});
  document.addEventListener('DOMContentLoaded', () => { scheduleRefresh(); renderGlobalStatus(); }, {once:true});
  scheduleRefresh();
})();
