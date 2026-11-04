'use strict';
(() => {
  const config = window.CCIA_FALTAS;
  if (!config) return;
  const limitFor = total => total > 0 ? Math.floor(total / 4) : null;
  const number = v => Math.max(0, Number.parseInt(v || '0', 10) || 0);

  // Usado somente ao adicionar um cartão sem recarregar a página.
  const inlineMarkup = `
    <summary><span class="ccia-faltas-summary-title">Controle de faltas</span>
      <span class="ccia-faltas-pill" data-faltas-pill></span>
      <span class="ccia-faltas-summary-status" data-faltas-summary></span></summary>
    <div class="ccia-faltas-body">
      <p class="ccia-faltas-help">Cada aula ausente corresponde a 1 falta. Configure quantas aulas estão previstas e quantas há em um dia de aula.</p>
      <div class="ccia-faltas-settings">
        <label>Total de aulas no semestre<input type="number" min="1" max="1000" step="1" inputmode="numeric" data-faltas-total-input placeholder="Ex.: 60"></label>
        <label>Aulas por dia<input type="number" min="1" max="12" step="1" inputmode="numeric" data-faltas-day-input></label>
        <button type="button" data-faltas-config>Salvar configuração</button>
      </div>
      <div class="ccia-faltas-result" aria-live="polite"><strong data-faltas-message></strong><small data-faltas-detail></small></div>
      <div class="ccia-faltas-buttons" role="group" aria-label="Registrar ou corrigir faltas">
        <button type="button" data-faltas-delta="1">+ 1 aula</button>
        <button type="button" data-faltas-delta="day">+ 1 dia</button>
        <button type="button" data-faltas-delta="-1">− 1 aula</button>
        <button type="button" data-faltas-delta="-day">− 1 dia</button>
      </div>
      <p class="ccia-faltas-feedback" data-faltas-feedback role="status" aria-live="polite"></p>
      <p class="ccia-faltas-disclaimer">Estimativa pessoal com base na frequência mínima de 75%. O limite efetivo considera as aulas e atividades realizadas e a frequência registrada pelo docente. Não substitui o SIGA nem o plano de ensino.</p>
    </div>`;

  function render(widget) {
    const absent = number(widget.dataset.faltasAbsent);
    const total = number(widget.dataset.faltasTotal);
    const day = number(widget.dataset.faltasPerDay) || 2;
    const allowed = limitFor(total);
    const summary = widget.querySelector('[data-faltas-summary]');
    const pill = widget.querySelector('[data-faltas-pill]');
    const message = widget.querySelector('[data-faltas-message]');
    const detail = widget.querySelector('[data-faltas-detail]');
    const title = widget.querySelector('[data-faltas-summary-title]');
    pill.textContent = `${absent} ${absent === 1 ? 'falta registrada' : 'faltas registradas'}`;
    widget.classList.remove('is-limit', 'is-over-limit');
    if (allowed === null) {
      summary.textContent = 'Configure o limite';
      message.textContent = 'Informe o total de aulas para calcular o limite de faltas.';
      detail.textContent = `${absent} ${absent === 1 ? 'aula ausente' : 'aulas ausentes'} anotada(s) · ${day} aulas por dia.`;
    } else if (absent > allowed) {
      widget.classList.add('is-over-limit');
      summary.textContent = 'Limite ultrapassado';
      message.textContent = `Atenção: ${absent - allowed} ${absent - allowed === 1 ? 'falta acima' : 'faltas acima'} do limite estimado.`;
      detail.textContent = `${absent} faltas registradas · limite estimado: ${allowed} de ${total} aulas.`;
    } else if (absent === allowed) {
      widget.classList.add('is-limit');
      summary.textContent = 'No limite';
      message.textContent = 'Você atingiu o limite estimado. Mais 1 falta o ultrapassará.';
      detail.textContent = `${absent} faltas registradas · limite estimado: ${allowed} de ${total} aulas.`;
    } else {
      const remaining = allowed - absent;
      summary.textContent = `${remaining} ${remaining === 1 ? 'falta disponível' : 'faltas disponíveis'}`;
      message.textContent = `Você ainda pode registrar ${remaining} ${remaining === 1 ? 'falta' : 'faltas'} sem ultrapassar o limite estimado.`;
      detail.textContent = `${absent} faltas registradas · limite estimado: ${allowed} de ${total} aulas.`;
    }
  }

  function mount(widget) {
    if (!widget || widget.dataset.faltasReady === '1') return;
    if (!widget.querySelector('[data-faltas-config]')) widget.innerHTML = inlineMarkup;
    widget.dataset.faltasReady = '1';
    const totalInput = widget.querySelector('[data-faltas-total-input]');
    const dayInput = widget.querySelector('[data-faltas-day-input]');
    const feedback = widget.querySelector('[data-faltas-feedback]');
    totalInput.value = number(widget.dataset.faltasTotal) || '';
    dayInput.value = number(widget.dataset.faltasPerDay) || 2;
    render(widget);

    async function send(mode, extra) {
      const root = widget.closest('[data-sem-root]');
      const card = widget.closest('[data-sem-card]');
      if (!root || !card) return;
      const controls = [...widget.querySelectorAll('button')];
      if (controls.some(button => button.disabled)) return;
      controls.forEach(button => { button.disabled = true; });
      feedback.textContent = 'Salvando...';
      try {
        const payload = new URLSearchParams({
          action: 'ccia_faltas_atualizar', nonce: config.nonce,
          period: root.dataset.period, course: root.dataset.course,
          kind: card.dataset.kind, id: card.dataset.id, mode, ...extra,
        });
        const response = await fetch(config.url, {
          method: 'POST', credentials: 'same-origin',
          headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'},
          body: payload.toString(),
        });
        const json = await response.json();
        if (!response.ok || !json.success) throw new Error(json?.data?.message || 'Não foi possível salvar.');
        const record = json.data;
        widget.dataset.faltasTotal = String(record.total);
        widget.dataset.faltasPerDay = String(record.per_day);
        widget.dataset.faltasAbsent = String(record.absent);
        totalInput.value = record.total || '';
        dayInput.value = record.per_day;
        // Preserva os valores ao retirar e depois adicionar a disciplina novamente.
        const picker = [...root.querySelectorAll('[data-sem-item]')].find(item =>
          item.dataset.kind === card.dataset.kind && item.dataset.id === card.dataset.id);
        if (picker) {
          picker.dataset.faltasTotal = String(record.total);
          picker.dataset.faltasPerDay = String(record.per_day);
          picker.dataset.faltasAbsent = String(record.absent);
        }
        render(widget);
        feedback.textContent = 'Salvo na sua conta.';
      } catch (error) {
        feedback.textContent = error?.message || 'Erro ao salvar. Tente novamente.';
      } finally {
        controls.forEach(button => { button.disabled = false; });
      }
    }

    widget.addEventListener('click', event => {
      const target = event.target.closest('[data-faltas-config], [data-faltas-delta]');
      if (!target || target.disabled) return;
      if (target.matches('[data-faltas-config]')) {
        const total = totalInput.value.trim();
        const perDay = dayInput.value.trim();
        if (!/^\d+$/.test(total) || !/^\d+$/.test(perDay)
            || Number(total) < 1 || Number(total) > 1000 || Number(perDay) < 1 || Number(perDay) > 12) {
          feedback.textContent = 'Preencha de 1 a 1000 aulas no semestre e de 1 a 12 aulas por dia.';
          return;
        }
        void send('configure', {total, per_day: perDay});
      } else {
        if (target.dataset.faltasDelta.includes('day') && number(dayInput.value) !== number(widget.dataset.faltasPerDay)) {
          feedback.textContent = 'Salve a configuração antes de usar o botão de dia.';
          return;
        }
        void send('delta', {delta: target.dataset.faltasDelta});
      }
    });
    for (const input of [totalInput, dayInput]) {
      input.addEventListener('change', () => { feedback.textContent = 'Configuração alterada. Clique em Salvar configuração.'; });
    }
  }

  document.querySelectorAll('[data-faltas-widget]').forEach(mount);
  document.addEventListener('ccia:faltas-montado', event => mount(event.detail?.widget));
})();
