(function(){
  'use strict';
  function clean(value){
    return String(value||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLocaleLowerCase('pt-BR').replace(/\s+/g,' ').trim();
  }
  document.querySelectorAll('[data-ccia-portal]').forEach(function(root){
    var tabs=[].slice.call(root.querySelectorAll('[data-ccia-tab]'));
    var panels=[].slice.call(root.querySelectorAll('[data-ccia-panel]'));
    function setTab(name){
      if(!panels.some(function(p){return p.dataset.cciaPanel===name;})){return;}
      panels.forEach(function(p){p.hidden=p.dataset.cciaPanel!==name;});
      tabs.forEach(function(t){var active=t.dataset.cciaTab===name;t.classList.toggle('is-current',active);t.setAttribute('aria-pressed',active?'true':'false');});
      if(window.history && window.history.replaceState){
        // O hash não interfere no roteamento externo /#/ usado pela homepage do tema.
        window.history.replaceState(null,'',window.location.pathname+window.location.search+'#'+name);
      }
      var title=root.querySelector('.ccia-en-tabs');if(title && window.scrollY > title.offsetTop+250){title.scrollIntoView({block:'start',behavior:'smooth'});}
    }
    tabs.forEach(function(t){t.addEventListener('click',function(){setTab(t.dataset.cciaTab);});});
    var hash=window.location.hash.slice(1);
    if(['catalogo','guia','construir'].indexOf(hash)!==-1){setTab(hash);}
    var proposal=root.querySelector('[data-ccia-proposta]');
    if(proposal){
      proposal.addEventListener('submit',function(e){
        e.preventDefault();
        if(!proposal.reportValidity()){return;}
        var type=proposal.elements.tipo.value, nome=proposal.elements.nome.value.trim();
        var title=proposal.elements.titulo.value.trim(), descricao=proposal.elements.descricao.value.trim();
        var purpose=type==='projeto'?'Sugestão de projeto ao CCIA':'Pedido de orientação para criar entidade';
        var subject='Portal de Entidades CCIA — '+purpose+' — '+title;
        var body='Olá, equipe do CCIA!\n\nTipo de proposta: '+purpose+'\nNome: '+nome+'\nIdeia: '+title+'\n\nDescrição:\n'+descricao+'\n\nEntendo que a proposta depende da avaliação do CCIA e que a criação e execução de uma entidade independente são responsabilidade de seus proponentes.\n\nAtenciosamente,\n'+nome;
        window.location.href='mailto:contato.ufsccia@gmail.com?subject='+encodeURIComponent(subject)+'&body='+encodeURIComponent(body);
      });
    }
    var query=root.querySelector('#ccia-en-query'), select=root.querySelector('#ccia-en-filter');
    var cards=[].slice.call(root.querySelectorAll('.ccia-en-card'));
    var none=root.querySelector('#ccia-en-noresult');
    function filter(){
      var text=clean(query?query.value:''), cat=select?select.value:'';
      var visible=0;
      cards.forEach(function(c){
        var matches=(!text||clean(c.dataset.search).includes(text))&&(!cat||(c.dataset.cats||'').indexOf(' '+cat+' ')>=0);
        c.hidden=!matches;
        if(matches){visible++;}
      });
      if(none){none.hidden=visible!==0||!cards.length;}
    }
    if(query){query.addEventListener('input',filter);}if(select){select.addEventListener('change',filter);}
  });
})();
