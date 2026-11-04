<section id="ccia-bcc" class="ccia-bcc" data-editor="off" aria-label="Grade curricular interativa do BCC">
  <header class="bcc-heading">
    <div class="bcc-heading-copy">
      <span class="bcc-overline">CCIA <span aria-hidden="true">/</span> ACADÊMICO <span aria-hidden="true">/</span> BCC</span>
      <h1>Grade curricular<span class="bcc-fullstop">.</span></h1>
      <p>Explore os nove perfis do Bacharelado em Ciência da Computação, seus percursos e disciplinas.</p>
    </div>
    <div class="bcc-heading-actions">
      <button type="button" id="bcc-open-optativas" class="bcc-outline-button">Consultar optativas <span aria-hidden="true">↗</span></button>
      <button type="button" id="bcc-open-editor" class="bcc-quiet-button" hidden aria-expanded="false" aria-controls="bcc-editor">Revisar ligações <span aria-hidden="true">↗</span></button>
    </div>
  </header>

  <div class="bcc-toolbar" role="group" aria-label="Filtrar por eixo de formação">
    <span class="bcc-toolbar-caption">EXPLORAR POR ÁREA</span>
    <div id="bcc-filters" class="bcc-filters"></div>
  </div>

  <div class="bcc-layout">
    <div class="bcc-map-column">
      <div class="bcc-map-surface">
        <div class="bcc-scroller" id="bcc-scroller" tabindex="0" aria-label="Grade curricular horizontal. Arraste ou deslize para ver os perfis seguintes.">
          <div class="bcc-world" id="bcc-world">
            <svg id="bcc-lines" class="bcc-lines" aria-hidden="true"></svg>
          </div>
        </div>
        <div class="bcc-navigation">
          <div class="bcc-nav-buttons">
            <button type="button" id="bcc-prev" aria-label="Ver perfis anteriores">←</button>
            <button type="button" id="bcc-next" aria-label="Ver próximos perfis">→</button>
          </div>
          <span id="bcc-current-profiles" class="bcc-nav-caption">9 perfis · arraste para explorar</span>
          <div class="bcc-progress-track" aria-hidden="true"><span id="bcc-scroll-thumb"></span></div>
        </div>
      </div>
      <p class="bcc-tip">Passe o mouse ou toque em uma disciplina para explorar os caminhos que chegam até ela e os que partem dela. Clique novamente para desfazer a seleção.</p>
      <p class="bcc-data-note">Conexões e optativas conferidas no PPC de 2017. Regras e oferta atual podem ter mudado; consulte a coordenação/SIGAA antes de planejar matrícula.</p>
    </div>

    <aside class="bcc-aside" aria-label="Informações da disciplina">
      <div class="bcc-aside-top"><span class="bcc-aside-label">DISCIPLINA EM FOCO</span><span class="bcc-aside-decoration" aria-hidden="true">↗</span></div>
      <div id="bcc-detail"><p class="bcc-empty">Selecione uma disciplina para descobrir o que ela exige e o que libera.</p></div>
      <div class="bcc-aside-footer"><span class="bcc-legend-line"></span> Relações discretas em repouso <span class="bcc-legend-active"></span> Caminho em foco</div>
    </aside>
  </div>

  <section id="bcc-editor" class="bcc-editor" hidden aria-label="Editor de ligações em modo revisão">
    <div class="bcc-editor-head"><div><span class="bcc-overline">FERRAMENTA DE REVISÃO</span><h2>Corrigir conexões</h2><p>Sem backend: altere aqui, confira o desenho e exporte o arquivo <code>relacoes.json</code> para substituir no projeto.</p></div><button id="bcc-close-editor" type="button" class="bcc-quiet-button">Fechar ×</button></div>
    <div class="bcc-editor-form">
      <label>De <select id="bcc-link-from"></select></label>
      <label>Para <select id="bcc-link-to"></select></label>
      <label>Natureza <select id="bcc-link-type"><option value="pre-requisito">Pré-requisito</option><option value="correquisito">Correquisito</option></select></label>
      <button id="bcc-link-add" type="button" class="bcc-solid-button">Adicionar ligação</button>
    </div>
    <p id="bcc-editor-message" class="bcc-editor-message" role="status" aria-live="polite">Ligações transcritas da Tabela 5 do PPC de 2017; confira eventuais alterações mais recentes antes da publicação.</p>
    <div id="bcc-link-list" class="bcc-link-list" aria-label="Ligações para revisar"></div>
    <div class="bcc-editor-actions"><span id="bcc-link-count"></span><button type="button" id="bcc-link-export" class="bcc-solid-button">Exportar relacoes.json ↓</button></div>
  </section>

  <div id="bcc-optativa-dialog" class="bcc-dialog" hidden>
    <div id="bcc-dialog-backdrop" class="bcc-backdrop"></div>
    <section class="bcc-dialog-panel" role="dialog" aria-modal="true" aria-labelledby="bcc-opt-title" tabindex="-1">
      <div class="bcc-dialog-head"><div><span class="bcc-overline">CONSULTA ACADÊMICA</span><h2 id="bcc-opt-title">Disciplinas optativas</h2></div><button type="button" id="bcc-close-optativas" aria-label="Fechar catálogo de optativas">×</button></div>
      <div id="bcc-opt-tabs" class="bcc-opt-tabs" role="group" aria-label="Tipo de optativa"><button type="button" data-opt="formacao_tecnologica" aria-pressed="true">Formação tecnológica</button><button type="button" data-opt="formacao_complementar" aria-pressed="false">Formação complementar</button></div>
      <div class="bcc-opt-tools">
        <label for="bcc-opt-search" class="bcc-opt-search-label">Buscar disciplina</label>
        <input id="bcc-opt-search" class="bcc-opt-search" type="search" placeholder="Nome da optativa, área ou pré-requisito" autocomplete="off">
        <p id="bcc-opt-count" class="bcc-opt-count" role="status" aria-live="polite"></p>
      </div>
      <div id="bcc-opt-content" class="bcc-opt-content"></div>
      <p class="bcc-opt-footer">* O perfil indica quando os requisitos poderiam ser cumpridos na matriz de 2017, não uma oferta garantida. Fonte: PPC BCC UFSCar Sorocaba (2017), tabelas 7 e 8. Consulte a coordenação/SIGAA sobre a oferta atual.</p>
    </section>
  </div>
</section>