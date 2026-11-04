<section id="ccia-bcdia" class="ccia-bcc" data-editor="off" aria-label="Grade curricular interativa do BCDIA">
  <header class="bcc-heading">
    <div class="bcc-heading-copy">
      <span class="bcc-overline">CCIA <span aria-hidden="true">/</span> ACADÊMICO <span aria-hidden="true">/</span> BCDIA</span>
      <h1>Grade curricular<span class="bcc-fullstop">.</span></h1>
      <p>Explore os oito perfis do Bacharelado em Ciência de Dados e Inteligência Artificial, seus eixos formativos, pré-requisitos e opções de percurso.</p>
    </div>
    <div class="bcc-heading-actions">
      <button type="button" id="bcdia-open-optativas" class="bcc-outline-button">Consultar optativas <span aria-hidden="true">↗</span></button>
      <button type="button" id="bcdia-open-editor" class="bcc-quiet-button" hidden aria-expanded="false" aria-controls="bcdia-editor">Revisar ligações <span aria-hidden="true">↗</span></button>
    </div>
  </header>

  <div class="bcc-toolbar" role="group" aria-label="Filtrar por eixo de formação">
    <span class="bcc-toolbar-caption">EXPLORAR POR ÁREA</span>
    <div id="bcdia-filters" class="bcc-filters"></div>
  </div>

  <div class="bcc-layout">
    <div class="bcc-map-column">
      <div class="bcc-map-surface">
        <div class="bcc-scroller" id="bcdia-scroller" tabindex="0" aria-label="Grade curricular horizontal. Arraste ou deslize para ver os perfis seguintes.">
          <div class="bcc-world" id="bcdia-world">
            <svg id="bcdia-lines" class="bcc-lines" aria-hidden="true"></svg>
          </div>
        </div>
        <div class="bcc-navigation">
          <div class="bcc-nav-buttons">
            <button type="button" id="bcdia-prev" aria-label="Ver perfis anteriores">←</button>
            <button type="button" id="bcdia-next" aria-label="Ver próximos perfis">→</button>
          </div>
          <span id="bcdia-current-profiles" class="bcc-nav-caption">8 perfis · arraste para explorar</span>
          <div class="bcc-progress-track" aria-hidden="true"><span id="bcdia-scroll-thumb"></span></div>
        </div>
      </div>
      <p class="bcc-tip">Passe o mouse ou toque em uma disciplina para explorar os caminhos que chegam até ela e os que partem dela. Clique novamente para desfazer a seleção.</p>
      <p class="bcc-data-note">Fonte: PPC BCDIA (versão fornecida em janeiro de 2026), Tabelas 4, 5, 6 e 9. Linhas tracejadas representam alternativas (OU). Em requisitos compostos, verifique a expressão completa (E/OU) no painel lateral. A posição das optativas é sugerida, não oferta garantida.</p>
    </div>

    <aside class="bcc-aside" aria-label="Informações da disciplina">
      <div class="bcc-aside-top"><span class="bcc-aside-label">DISCIPLINA EM FOCO</span><span class="bcc-aside-decoration" aria-hidden="true">↗</span></div>
      <div id="bcdia-detail"><p class="bcc-empty">Selecione uma disciplina para consultar os requisitos completos (E/OU e créditos) e visualizar conexões.</p></div>
      <div class="bcc-aside-footer"><span class="bcc-legend-line"></span> Relações discretas em repouso <span class="bcc-legend-active"></span> Caminho em foco</div>
    </aside>
  </div>

  <section id="bcdia-editor" class="bcc-editor" hidden aria-label="Editor de ligações em modo revisão">
    <div class="bcc-editor-head"><div><span class="bcc-overline">FERRAMENTA DE REVISÃO</span><h2>Corrigir conexões</h2><p>Sem backend: altere aqui, confira o desenho e exporte o arquivo <code>relacoes.json</code> para substituir no projeto.</p></div><button id="bcdia-close-editor" type="button" class="bcc-quiet-button">Fechar ×</button></div>
    <div class="bcc-editor-form">
      <label>De <select id="bcdia-link-from"></select></label>
      <label>Para <select id="bcdia-link-to"></select></label>
      <label>Natureza <select id="bcdia-link-type"><option value="pre-requisito">Pré-requisito</option><option value="correquisito">Correquisito</option></select></label>
      <button id="bcdia-link-add" type="button" class="bcc-solid-button">Adicionar ligação</button>
    </div>
    <p id="bcdia-editor-message" class="bcc-editor-message" role="status" aria-live="polite">Relações transcritas das Tabelas 4, 5, 6 e 9 do PPC BCDIA. Para expressões E/OU, preserve a condição exibida em cada cartão.</p>
    <div id="bcdia-link-list" class="bcc-link-list" aria-label="Ligações para revisar"></div>
    <div class="bcc-editor-actions"><span id="bcdia-link-count"></span><button type="button" id="bcdia-link-export" class="bcc-solid-button">Exportar relacoes.json ↓</button></div>
  </section>

  <div id="bcdia-optativa-dialog" class="bcc-dialog" hidden>
    <div id="bcdia-dialog-backdrop" class="bcc-backdrop"></div>
    <section class="bcc-dialog-panel" role="dialog" aria-modal="true" aria-labelledby="bcdia-opt-title" tabindex="-1">
      <div class="bcc-dialog-head"><div><span class="bcc-overline">CONSULTA ACADÊMICA</span><h2 id="bcdia-opt-title">Disciplinas optativas</h2></div><button type="button" id="bcdia-close-optativas" aria-label="Fechar catálogo de optativas">×</button></div>
      <div id="bcdia-opt-tabs" class="bcc-opt-tabs" role="group" aria-label="Tipo de optativa"><button type="button" data-opt="formacao_tecnologica" aria-pressed="true">Optativas (28)</button><button type="button" data-opt="formacao_complementar" aria-pressed="false">Conclusão e extensão (9)</button></div>
      <div class="bcc-opt-tools">
        <label for="bcdia-opt-search" class="bcc-opt-search-label">Buscar disciplina</label>
        <input id="bcdia-opt-search" class="bcc-opt-search" type="search" placeholder="Disciplina, área, créditos ou pré-requisito" autocomplete="off">
        <p id="bcdia-opt-count" class="bcc-opt-count" role="status" aria-live="polite"></p>
      </div>
      <div id="bcdia-opt-content" class="bcc-opt-content"></div>
      <p class="bcc-opt-footer">* Perfis indicam posicionamento recomendado, não garantia de oferta. São 720 horas de optativas, não todas as disciplinas listadas. O curso exige ainda 375h de conclusão, 332h de extensão e 90h complementares. Fonte: PPC BCDIA, tabelas 4, 5, 6 e 9.</p>
    </section>
  </div>
</section>