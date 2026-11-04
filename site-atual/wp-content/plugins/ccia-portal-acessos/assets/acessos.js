/* Conexões não invasivas às páginas WordPress. Não altera o fluxo BCC/BCDIA. */
(() => {
  'use strict';
  const config = window.CCIA_PORTAL_ACESSOS || {};

  function createAnchorFromButton(button, url) {
    if (!button || !url || !/^https?:\/\//i.test(url)) return null;
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.className = button.className;
    anchor.innerHTML = button.innerHTML;
    anchor.removeAttribute('data-material');
    anchor.removeAttribute('data-tool');
    button.replaceWith(anchor);
    return anchor;
  }

  function integrateMaterials(root) {
    if (!root || !config.biblioteca) return;
    const section = root.querySelector('#materiais');
    if (!section) return;

    // Ação do título "Explorar biblioteca".
    const explore = section.querySelector('.section-head a.text-link');
    if (explore) {
      explore.href = config.biblioteca;
      explore.setAttribute('aria-label', 'Abrir a Biblioteca de Provas Antigas do CCIA');
    }

    // Somente o cartão "Banco de provas" muda: os futuros tipos de
    // materiais não recebem links incorretos.
    section.querySelectorAll('button.feature-card[data-material]').forEach(button => {
      const heading = button.querySelector('h3');
      if (heading && /^(banco de provas|provas antigas)$/i.test(heading.textContent.trim())) {
        const anchor = createAnchorFromButton(button, config.biblioteca);
        if (anchor) anchor.setAttribute('aria-label', 'Abrir Banco de Provas — Biblioteca CCIA');
      }
    });

    // Corrige a mensagem provisória, apenas quando ainda não há outros
    // materiais cadastrados na lista exibida pelo tema.
    const empty = section.querySelector('#materiais-disponiveis .ccia-empty-block');
    if (empty && !empty.dataset.cciaPortalUpdated) {
      empty.textContent = 'O banco de provas já está disponível na Biblioteca CCIA. Acesse com sua conta institucional para consultar os arquivos aprovados. Os demais materiais seguem em organização.';
      empty.dataset.cciaPortalUpdated = '1';
    }
  }

  function integrateStudentArea(root) {
    if (!root || !config.conta) return;
    const section = root.querySelector('#ferramentas');
    if (!section) return;
    const button = section.querySelector('button.feature-card[data-tool="planejamento"]');
    const anchor = createAnchorFromButton(button, config.conta);
    if (!anchor) return;
    const heading = anchor.querySelector('h3');
    if (heading) heading.textContent = 'Minha graduação';
    const subtitle = anchor.querySelector('p');
    if (subtitle) subtitle.textContent = 'Acompanhe disciplinas aprovadas, reprovações e metas de optativas.';
    anchor.setAttribute('aria-label', 'Abrir Minha Graduação na área do estudante');
  }

  function integrateNavigation() {
    const nav = document.querySelector('.primary-nav');
    if (!nav || nav.querySelector('[data-ccia-student-link]')) return;
    const url = config.autenticado ? config.conta : config.login;
    if (!url || !/^https?:\/\//i.test(url)) return;

    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.className = 'ccia-portal-student-link';
    anchor.dataset.cciaStudentLink = '1';
    anchor.textContent = config.autenticado ? 'Minha conta' : 'Entrar';
    anchor.setAttribute('aria-label', config.autenticado ? 'Abrir Minha Conta no CCIA' : 'Entrar no Portal do Estudante CCIA');

    // Suporta tanto menus com <ul> quanto navegação de links diretos.
    const list = nav.querySelector('ul');
    if (list) {
      const item = document.createElement('li');
      item.className = 'ccia-portal-student-item';
      item.appendChild(anchor);
      list.appendChild(item);
    } else {
      nav.appendChild(anchor);
    }
  }

  function integrate() {
    const root = document.getElementById('conteudo');
    if (!root) return;
    integrateMaterials(root);
    integrateStudentArea(root);
  }

  function init() {
    integrateNavigation();
    integrate();
    const root = document.getElementById('conteudo');
    if (!root || !window.MutationObserver) return;
    // A SPA substitui os filhos diretos de <main>; não observamos alterações
    // internas para evitar loops e interferências com os plugins de fluxograma.
    new MutationObserver(() => integrate()).observe(root, { childList: true });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, { once: true });
  } else {
    init();
  }
})();
