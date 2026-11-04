(function($){
  'use strict';
  $(function(){
    function imageMarkup(item,wide){
      var src=(item.sizes && item.sizes.thumbnail ? item.sizes.thumbnail.url : item.url);
      return $('<img>',{src:src,alt:'Prévia da imagem'}).css({width:wide?'130px':'95px',height:wide?'92px':'95px',objectFit:wide?'cover':'contain',borderRadius:wide?'8px':'50%',border:'1px solid #ddd',margin:'8px 0'});
    }
    function single(kind,title,button,wide){
      var field=$('#ccia-en-'+kind+'-id'),preview=$('#ccia-en-'+kind+'-preview'),picker;
      $('#ccia-en-'+kind+'-pick').on('click',function(e){
        e.preventDefault();
        if(!picker){
          picker=wp.media({title:title,button:{text:button},multiple:false,library:{type:'image'}});
          picker.on('select',function(){
            var item=picker.state().get('selection').first().toJSON();field.val(item.id);
            preview.empty().append(imageMarkup(item,wide));
          });
        }
        picker.open();
      });
      $('#ccia-en-'+kind+'-clear').on('click',function(e){e.preventDefault();field.val('');preview.empty();});
    }
    single('logo','Escolha o logotipo OFICIAL','Usar logotipo',false);
    single('capa','Escolha uma FOTO REAL da entidade','Usar foto',true);
    var galleryPicker;
    $('#ccia-en-galeria-pick').on('click',function(e){
      e.preventDefault();
      if(!galleryPicker){
        galleryPicker=wp.media({title:'Escolha as fotos da entidade',button:{text:'Usar estas fotos'},multiple:true,library:{type:'image'}});
        galleryPicker.on('select',function(){
          var items=galleryPicker.state().get('selection').toJSON();
          $('#ccia-en-galeria-ids').val(items.map(function(i){return i.id;}).join(','));
          var preview=$('#ccia-en-galeria-preview');preview.empty();
          items.forEach(function(item){preview.append(imageMarkup(item,true).css({width:'65px',height:'65px'}));});
        });
      }
      galleryPicker.open();
    });
    $('#ccia-en-galeria-clear').on('click',function(e){e.preventDefault();$('#ccia-en-galeria-ids').val('');$('#ccia-en-galeria-preview').empty();});
  });
})(jQuery);
