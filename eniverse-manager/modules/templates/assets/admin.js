(function ($) {
  'use strict';
  function update(target, attachment) {
    const input = $('#' + target);
    input.val(attachment ? attachment.id : '');
    if (target === 'etm_thumbnail_id') {
      const img = attachment && attachment.url ? $('<img>', {src: attachment.url, alt: 'Podgląd miniatury'}) : null;
      $('#etm_thumbnail_preview').empty().append(img || document.createTextNode('Brak miniatury'));
    } else if (target === 'etm_zip_id') {
      $('#etm_zip_filename').text(attachment ? (attachment.filename || 'Wybrany plik ZIP') : 'Brak pliku ZIP');
    }
  }
  $(document).on('click', '.etm-select', function (e) {
    e.preventDefault();
    const target = this.dataset.etmTarget;
    const isImage = this.dataset.etmMedia === 'image';
    const frame = wp.media({
      title: isImage ? 'Wybierz miniaturę' : 'Wybierz archiwum ZIP',
      button: {text: 'Użyj tego pliku'},
      library: isImage ? {type: 'image'} : {},
      multiple: false
    });
    frame.on('select', function () {
      const attachment = frame.state().get('selection').first();
      if (!attachment) return;
      const file = attachment.toJSON();
      if (!isImage && !/\.zip$/i.test(file.filename || '')) {
        window.alert('Wybierz plik z rozszerzeniem .zip.');
        return;
      }
      update(target, file);
    });
    frame.open();
  });
  $(document).on('click', '.etm-cancel-pending', function(e) {
    e.preventDefault();
    update('etm_zip_id', Number(this.dataset.id) ? {id: Number(this.dataset.id), filename: this.dataset.filename} : null);
    $(this).prop('disabled', true);
  });
  $(document).on('click', '.etm-clear', function (e) {
    e.preventDefault();
    update(this.dataset.etmTarget, null);
  });
  // Populate the actual demo slug, never WordPress's post_name.
  $(function(){
    if (!window.inlineEditPost) return;
    const original=inlineEditPost.edit;
    inlineEditPost.edit=function(id){
      original.apply(this,arguments);
      const postId=typeof id==='object'?this.getId(id):id;
      const row=$('#post-'+postId).find('.etm-slug-value');
      const edit=$('#edit-'+postId);
      edit.find('[name="etm_quick_slug"]').val(row.attr('data-slug')||'');
      edit.find('[name="etm_quick_order"]').val(row.attr('data-order')||'');
      edit.find('[name="etm_quick_active"]').prop('checked',row.attr('data-active')==='1');
    };
    // WordPress replaces only the edited row; refresh all numbers after successful inline edit.
    $(document).ajaxSuccess(function(event,xhr,settings){
      if(typeof settings.data!=='string'||!/(?:^|&)action=inline-save(?:&|$)/.test(settings.data))return;
      if(!/(?:^|&)post_type=eniverse_template(?:&|$)/.test(settings.data))return;
      if(/id=["']post-\d+["']/.test(xhr.responseText||'')) window.location.reload();
    });
  });
  $(function(){
    if (!window.etmAdmin || !etmAdmin.list || !$.fn.sortable) return;
    const list=$('#the-list');
    if (!list.find('.etm-drag').length) return;
    list.sortable({items:'tr[id^="post-"]',handle:'.etm-drag',axis:'y',update:function(){
      const ids=list.children('tr[id^="post-"]').map(function(){return this.id.slice(5);}).get();
      list.sortable('disable');
      $.post(ajaxurl,{action:'etm_reorder',nonce:etmAdmin.nonce,ids:ids}).done(function(r){if(!r.success) alert('Nie zapisano kolejności.');location.reload();}).fail(function(r){alert(r.responseJSON?.data || 'Nie zapisano kolejności.');location.reload();});
    }});
  });
})(jQuery);
