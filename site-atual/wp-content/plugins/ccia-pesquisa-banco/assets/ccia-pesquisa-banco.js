(function(){'use strict';
  function normalize(value){return String(value||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().trim();}
  document.querySelectorAll('.ccia-research').forEach(function(root){
    var input=root.querySelector('.ccia-research-search');
    var chips=Array.from(root.querySelectorAll('.ccia-research-chips button'));
    var cards=Array.from(root.querySelectorAll('.ccia-research-card'));
    var empty=root.querySelector('.ccia-research-empty');
    var selected='todos';
    function filter(){
      var q=normalize(input.value);var num=0;
      cards.forEach(function(card){
        var group=card.getAttribute('data-group')||'';
        var content=normalize(card.getAttribute('data-search'));
        var visible=(selected==='todos'||group===selected)&&(!q||content.indexOf(q)!==-1);
        card.hidden=!visible;
        if(visible){num++;}
      });
      if(empty){empty.hidden=num!==0;}
    }
    chips.forEach(function(chip){chip.addEventListener('click',function(){
      selected=chip.getAttribute('data-group')||'todos';
      chips.forEach(function(b){var active=b===chip;b.classList.toggle('is-selected',active);b.setAttribute('aria-pressed',active?'true':'false');});
      filter();
    });});
    if(input){input.addEventListener('input',filter);}
  });
})();
