/* CCIA — Avaliação de Matérias V0.6.3 */
(() => {
  'use strict';
  const root = document.querySelector('.ccia-av-root:not(.ccia-av-locked)');
  if (!root) return;
  // O modelo de página do WordPress pode imprimir o título acima do shortcode.
  // Ocultamos apenas esse título duplicado, mantendo o cabeçalho editorial da avaliação.
  const pageArea = document;
  const headingMatches = Array.from(pageArea.querySelectorAll('h1,h2')).filter(el => {
    if (root.contains(el)) return false;
    const title = (el.textContent || '').trim().replace(/\s+/g, ' ').toLocaleLowerCase('pt-BR');
    return title === 'avaliação de matérias' && (el.compareDocumentPosition(root) & Node.DOCUMENT_POSITION_FOLLOWING);
  });
  const duplicateHeading = headingMatches[headingMatches.length - 1];
  if (duplicateHeading) {
    const parent = duplicateHeading.parentElement;
    const hideParent = parent && parent.children.length === 1 &&
      /^(?:HEADER|DIV)$/.test(parent.tagName) &&
      !parent.matches('main, .entry-content, .page-content, .site-content, .container');
    const target = hideParent ? parent : duplicateHeading;
    target.setAttribute('data-ccia-av-duplicate-title', '');
    target.hidden = true;
  }
  const cards = Array.from(root.querySelectorAll('[data-ccia-av-card]'));
  const search = root.querySelector('[data-ccia-av-search]');
  const filters = Array.from(root.querySelectorAll('[data-ccia-av-filter]'));
  const count = root.querySelector('[data-ccia-av-count]');
  const empty = root.querySelector('[data-ccia-av-empty]');
  const formDialog = root.querySelector('[data-ccia-av-form-dialog]');
  const commentsDialog = root.querySelector('[data-ccia-av-comments-dialog]');
  const form = formDialog && formDialog.querySelector('form');
  let active = 'todas';

  const normalized = str => (str || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('pt-BR').trim();
  function filterCards() {
    const term = normalized(search.value);
    let shown = 0;
    cards.forEach(card => {
      const passesType = active === 'todas' || (active === 'minhas' ? card.dataset.mine === '1' : card.dataset.category === active);
      const passesText = !term || normalized(card.dataset.search).includes(term);
      const visible = passesType && passesText;
      card.hidden = !visible;
      if (visible) shown++;
    });
    count.textContent = `${shown} de ${cards.length} disciplina(s)`;
    empty.hidden = shown > 0;
    filters.forEach(button => {
      const selected = button.dataset.cciaAvFilter === active;
      button.classList.toggle('is-active', selected);
      button.setAttribute('aria-pressed', String(selected));
    });
  }
  search.addEventListener('input', filterCards);
  filters.forEach(button => button.addEventListener('click', () => { active = button.dataset.cciaAvFilter; filterCards(); }));
  filterCards();

  function openForm(button, edit) {
    if (!formDialog || typeof formDialog.showModal !== 'function') return;
    form.reset();
    form.querySelector('[data-av-form-title]').textContent = `${edit ? 'Editar avaliação' : 'Avaliar'} · ${button.dataset.title}`;
    form.querySelector('[data-av-form-course]').value = button.dataset.course;
    form.querySelector('[data-av-form-group]').value = button.dataset.group;
    form.querySelector('[data-av-form-subject]').value = button.dataset.id;
    const teacher = form.querySelector('[data-av-form-teacher]');
    teacher.value = edit ? button.dataset.teacher : '';
    teacher.readOnly = Boolean(edit); // Editar outra turma/professor = criar avaliação nova.
    // As notas continuam sendo inteiros de 1 a 5; a interface agora usa estrelas clicáveis.
    if (edit) {
      ['dificuldade', 'qualidade'].forEach((metric, i) => {
        const value = i === 0 ? button.dataset.difficulty : button.dataset.quality;
        const radio = Array.from(form.querySelectorAll(`input[name="ccia_av_${metric}"]`)).find(input => input.value === value);
        if (radio) radio.checked = true;
      });
    }
    form.querySelector('[data-av-form-comment]').value = edit ? button.dataset.comment : '';
    formDialog.showModal();
    teacher.focus();
  }
  root.addEventListener('click', event => {
    const button = event.target.closest('button');
    if (!button) return;
    if (button.matches('[data-ccia-av-new]')) openForm(button, false);
    if (button.matches('[data-ccia-av-edit]')) openForm(button, true);
    if (button.matches('[data-ccia-av-comments]')) {
      const tpl = document.getElementById(button.dataset.cciaAvComments);
      if (!tpl || !commentsDialog) return;
      commentsDialog.querySelector('[data-ccia-comments-title]').textContent = button.dataset.title;
      commentsDialog.querySelector('[data-ccia-comments-professor]').textContent = `Professor(a): ${button.dataset.teacher}`;
      commentsDialog.querySelector('[data-ccia-comments-body]').replaceChildren(tpl.content.cloneNode(true));
      commentsDialog.showModal();
    }
    if (button.matches('[data-ccia-av-close]')) button.closest('dialog')?.close();
  });
  [formDialog,commentsDialog].forEach(dialog => dialog?.addEventListener('click', event => {
    if (event.target === dialog) dialog.close();
  }));
})();
