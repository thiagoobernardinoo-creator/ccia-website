(function($){'use strict';$(function(){
  var choose=$('#ccia-docente-choose-image');
  if(!choose.length||!window.wp||!wp.media){return;}
  var input=$('#ccia_docente_foto'),preview=$('.ccia-docente-preview');
  var frame;
  choose.on('click',function(e){e.preventDefault();
    if(frame){frame.open();return;}
    frame=wp.media({title:'Selecionar fotografia institucional do docente',button:{text:'Usar esta foto'},multiple:false,library:{type:'image'}});
    frame.on('select',function(){var attachment=frame.state().get('selection').first().toJSON();
      input.val(attachment.id);var image=attachment.sizes&&attachment.sizes.medium?attachment.sizes.medium.url:attachment.url;
      preview.empty().append($('<img>',{src:image,alt:'Prévia da fotografia'}).css({width:'auto',maxWidth:'180px',height:'auto',display:'block'}));
    });frame.open();
  });
  $('#ccia-docente-remove-image').on('click',function(e){e.preventDefault();input.val('');preview.empty();});
});})(jQuery);
