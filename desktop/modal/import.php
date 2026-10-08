<?php
if (!isConnect('admin')) {
  throw new Exception('{{401 - Accès non autorisé}}');
}
?>
<div id="div_importPrm">
  <div class="alert alert-info">
    {{Un PRM par ligne}} : <code>PRM;Nom du site;1</code> — {{nom optionnel, mettre 1 en 3e colonne s'il y a de l'injection.}}<br>
    {{Si le nom n'est pas fourni, le numéro de PRM est utilisé comme nom d'équipement.}}<br>
    {{Les PRM déjà présents sont ignorés.}}
  </div>
  <div class="form-group">
    <label>{{Fichier CSV / TXT}}</label>
    <input type="file" id="in_importPrmFile" accept=".csv,.txt,text/plain,text/csv">
  </div>
  <div class="form-group">
    <label>{{Ou coller la liste}}</label>
    <textarea class="form-control" id="ta_importPrm" rows="10" placeholder="25852123457945;Bureau&#10;24380123450106&#10;24380123450106;Atelier;1"></textarea>
  </div>
  <a class="btn btn-success" id="bt_importPrmValidate"><i class="fas fa-check"></i> {{Importer}}</a>
  <div id="div_importPrmResult" style="margin-top:10px;"></div>
</div>

<script>
(function () {
  $('#in_importPrmFile').on('change', function () {
    const file = this.files[0]
    if (!file) return
    const reader = new FileReader()
    reader.onload = e => $('#ta_importPrm').val(e.target.result)
    reader.readAsText(file)
  })

  $('#bt_importPrmValidate').on('click', function () {
    const text = $('#ta_importPrm').val().trim()
    if (text === '') return
    $.ajax({
      type: 'POST',
      url: 'plugins/enedissge/core/ajax/enedissge.ajax.php',
      data: { action: 'importPrm', text: text },
      dataType: 'json',
      success: function (r) {
        if (r.state != 'ok') {
          $('#div_importPrmResult').html('<div class="alert alert-danger">' + r.result + '</div>')
          return
        }
        const res = r.result
        let html = '<div class="alert alert-success">' + res.created.length + ' {{PRM créé(s)}}</div>'
        if (res.existing.length) html += '<div class="alert alert-warning">' + res.existing.length + ' {{déjà présent(s)}} : ' + res.existing.join(', ') + '</div>'
        if (res.invalid.length) html += '<div class="alert alert-danger">{{Lignes ignorées (PRM invalide)}} :<br>' + res.invalid.map(l => $('<span>').text(l).html()).join('<br>') + '</div>'
        $('#div_importPrmResult').html(html)
        if (res.created.length) setTimeout(() => window.location.reload(), 1500)
      }
    })
  })
})()
</script>