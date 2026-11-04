/* CCIA — Biblioteca de Provas: o servidor valida novamente cada escolha. */
(() => {
  'use strict';
  // O PDF continua protegido pelo mesmo endpoint e pelas mesmas permissões.
  // Se o navegador não suportar <dialog>, o link abre o PDF em uma nova aba.
  const preview = document.getElementById('ccia-provas-preview');
  if (preview && typeof preview.showModal === 'function') {
    const frame = document.getElementById('ccia-provas-preview-frame');
    const heading = document.getElementById('ccia-provas-preview-heading');
    const openTab = document.getElementById('ccia-provas-preview-tab');
    const download = document.getElementById('ccia-provas-preview-download');
    const closeButton = preview.querySelector('[data-ccia-preview-close]');
    document.addEventListener('click', (event) => {
      const link = event.target.closest('[data-ccia-prova-preview]');
      if (!link || !link.closest('.ccia-provas-library')) return;
      event.preventDefault();
      if (preview.open) preview.close();
      heading.textContent = link.dataset.cciaProvaTitle || 'Pré-visualização da prova';
      openTab.href = link.href;
      download.href = link.dataset.cciaProvaDownload || '#';
      frame.src = link.href;
      preview.showModal();
    });
    closeButton.addEventListener('click', () => preview.close());
    preview.addEventListener('click', (event) => {
      if (event.target === preview) preview.close();
    });
    preview.addEventListener('close', () => {
      frame.removeAttribute('src');
      openTab.removeAttribute('href');
      download.removeAttribute('href');
    });
  }

  const form = document.querySelector('.ccia-provas-upload');
  if (!form || !window.CCIA_PROVAS_DATA) return;
  const course = form.querySelector('[data-ccia-prova-course]');
  const subject = form.querySelector('[data-ccia-prova-subject]');
  const subjects = window.CCIA_PROVAS_DATA.subjects || {};
  const populate = () => {
    subject.replaceChildren();
    const options = Array.isArray(subjects[course.value]) ? subjects[course.value] : [];
    const placeholder = document.createElement('option');
    placeholder.value = '';
    placeholder.textContent = options.length ? 'Selecione a disciplina' : 'Selecione primeiro o curso';
    subject.append(placeholder);
    for (const label of options) {
      const option = document.createElement('option');
      option.value = label;
      option.textContent = label;
      subject.append(option);
    }
    subject.disabled = !options.length;
    subject.value = '';
  };
  course.addEventListener('change', populate);
  populate();
  const file = form.querySelector('input[name="ccia_prova_pdf"]');
  const submit = form.querySelector('button[type="submit"]');
  form.addEventListener('submit', (event) => {
    if (file && file.files && file.files[0] && file.files[0].size > 8 * 1024 * 1024) {
      event.preventDefault();
      window.alert('O PDF deve ter no máximo 8 MB.');
      return;
    }
    if (submit) {
      submit.disabled = true;
      submit.textContent = 'Enviando para análise…';
    }
  });
})();
