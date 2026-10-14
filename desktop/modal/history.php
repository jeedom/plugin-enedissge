<?php
if (!isConnect('admin')) {
  throw new Exception('{{401 - Accès non autorisé}}');
}
$eqLogicId = init('eqLogic_id');
$eqLogics = ($eqLogicId != '') ? array_filter([eqLogic::byId($eqLogicId)]) : eqLogic::byType('enedissge');
$minDate = date('Y-m-d', strtotime('-36 months'));
$maxDate = date('Y-m-d');
$defDate = date('Y-m-01');
$defEnd  = date('Y-m-d');
?>
<style>
  #div_importHistory .hist-bar { display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:10px; }
  #div_importHistory .hist-bar input[type=date] { width:160px; }
  #div_importHistory .hist-bar .hist-spacer { flex:1; }
  #div_importHistory .hist-list { max-height:360px; overflow:auto; border:1px solid var(--bsBorder-color, rgba(128,128,128,.3)); border-radius:4px; }
  #div_importHistory .hist-row { display:flex; align-items:center; gap:10px; padding:6px 10px; border-bottom:1px solid rgba(128,128,128,.15); cursor:pointer; }
  #div_importHistory .hist-row:last-child { border-bottom:none; }
  #div_importHistory .hist-row:hover { background:rgba(128,128,128,.08); }
  #div_importHistory .hist-row.disabled { opacity:.5; cursor:default; }
  #div_importHistory .hist-name { flex:1; font-weight:bold; }
  #div_importHistory .hist-prm { font-weight:normal; font-size:.85em; opacity:.7; margin-left:6px; }
  #div_importHistory .hist-help { font-size:.85em; opacity:.7; margin-top:8px; }
  #div_importHistory .historyResult .label { margin-left:4px; }
</style>

<div id="div_importHistory">
  <div class="hist-bar">
    <label style="margin:0;">{{Du}}</label>
    <input type="date" class="form-control input-sm" id="in_historyStart"
      value="<?php echo $defDate; ?>" min="<?php echo $minDate; ?>" max="<?php echo $maxDate; ?>">
    <label style="margin:0;">{{au}}</label>
    <input type="date" class="form-control input-sm" id="in_historyEnd"
      value="<?php echo $defEnd; ?>" min="<?php echo $minDate; ?>" max="<?php echo $maxDate; ?>">
    <span style="opacity:.7;">{{Données}}</span>
    <label class="checkbox-inline" style="margin:0;"><input type="checkbox" class="cb_historyType" value="energie" checked> {{Energie}}</label>
    <label class="checkbox-inline" style="margin:0;"><input type="checkbox" class="cb_historyType" value="courbe"> {{Puissance (courbe)}}</label>
    <span style="opacity:.7;margin-left:10px;">{{Sens}}</span>
    <label class="checkbox-inline" style="margin:0;"><input type="checkbox" class="cb_historyType" value="soutirage" checked> {{Soutirage}}</label>
    <label class="checkbox-inline" style="margin:0;" title="{{Uniquement pour les équipements où l'injection est activée}}"><input type="checkbox" class="cb_historyType" value="injection" checked> {{Injection}}</label>
      <span class="hist-spacer"></span>
    <span id="span_historyStatus"></span>
    <a class="btn btn-sm btn-success" id="bt_historyValidate"><i class="fas fa-download"></i> {{Importer}}</a>
  </div>

  <?php if ($eqLogicId == '') { ?>
  <div class="hist-bar">
    <label class="checkbox-inline" style="margin:0;"><input type="checkbox" id="cb_historyAll" checked> {{Tout cocher}}</label>
    <input type="text" class="form-control input-sm" id="in_historySearch" placeholder="{{Rechercher nom ou PRM}}" style="width:200px;">
  </div>
  <?php } ?>

  <div class="hist-list">
    <?php
    if (count($eqLogics) == 0) {
      echo '<div class="hist-row disabled">{{Aucun PRM}}</div>';
    }
    foreach ($eqLogics as $eqLogic) {
      $pointId = $eqLogic->getConfiguration('pointId');
      $name = $eqLogic->getName();
      $disabled = ($pointId == '');
      echo '<div class="hist-row' . ($disabled ? ' disabled' : '') . '" data-id="' . $eqLogic->getId() . '" data-pointid="' . $pointId . '">';
      echo '<input type="checkbox" class="cb_historyPrm"' . ($disabled ? ' disabled' : ' checked') . '>';
      echo '<span class="hist-name">' . $name;
      if ($disabled) {
        echo '<span class="hist-prm">{{PRM non renseigné}}</span>';
      } elseif ($name != $pointId) {
        echo '<span class="hist-prm">' . $pointId . '</span>';
      }
      echo '</span>';
      echo '<span class="historyResult"></span>';
      echo '</div>';
    }
    ?>
  </div>

  <div class="hist-help">
    {{Energie : 36 mois max, 1 appel par PRM. Puissance : 24 mois max, 1 appel par tranche de 7 jours et par PRM.}}<br>
    {{Injection : importée uniquement pour les équipements où l'injection est activée, les autres ne sont pas concernés.}}
    <span id="span_historyEstimate"></span>
  </div>
</div>

<script>
(function () {
  const $root = $('#div_importHistory')

  // lignes affichées (non masquées par la recherche) et cochables
  function visibleBoxes() {
    return $root.find('.hist-row').filter(function () { return this.style.display !== 'none' })
      .find('.cb_historyPrm:not(:disabled)')
  }

  // "Tout cocher" reflète l'état des lignes affichées
  function syncAll() {
    const $boxes = visibleBoxes()
    $('#cb_historyAll').prop('checked', $boxes.length > 0 && $boxes.filter(':checked').length === $boxes.length)
  }

  // estimation du nombre d'appels Enedis
  function estimate() {
    const types = $root.find('.cb_historyType:checked').map(function () { return this.value }).get()
    const nbPrm = $root.find('.cb_historyPrm:checked').length
    const start = new Date($('#in_historyStart').val())
    const end = new Date($('#in_historyEnd').val())
    const days = Math.max(0, Math.round((end - start) / 86400000) + 1) // date de fin incluse
    let perPrm = 0
    if (types.includes('energie')) perPrm += 1
    if (types.includes('courbe')) perPrm += Math.ceil(Math.min(days, 730) / 7)
    const factor = types.includes('injection') ? 2 : 1 // approximatif : soutirage + injection
    $('#span_historyEstimate').html(' — <b>≈ ' + (perPrm * nbPrm * factor) + ' {{appel(s)}}</b>')
  }

  // clic sur la ligne = cocher/décocher
  $root.find('.hist-row:not(.disabled)').on('click', function (e) {
    if ($(e.target).is('input')) return
    const $cb = $(this).find('.cb_historyPrm')
    $cb.prop('checked', !$cb.prop('checked'))
    syncAll()
    estimate()
  })

  // recherche sur le nom ou le PRM
  $('#in_historySearch').on('input', function () {
    const q = this.value.trim().toLowerCase()
    $root.find('.hist-row').each(function () {
      const txt = ($(this).find('.hist-name').text() + ' ' + $(this).data('pointid')).toLowerCase()
      $(this).toggle(q === '' || txt.includes(q))
    })
    syncAll()
  })

  // "Tout cocher" : bascule sur les lignes affichées
  $('#cb_historyAll').on('click', function () {
    const $boxes = visibleBoxes()
    const allChecked = $boxes.length > 0 && $boxes.filter(':checked').length === $boxes.length
    $boxes.prop('checked', !allChecked)
    $(this).prop('checked', !allChecked)
    estimate()
  })

  $root.find('.cb_historyPrm').on('change', function () {
    syncAll()
    estimate()
  })
  $root.find('.cb_historyType').on('change', estimate)
  $('#in_historyStart, #in_historyEnd').on('change', estimate)

  // affiche les résultats reçus (au fil de l'eau)
  function renderResults(results) {
    results.forEach(function (res) {
      let html = ''
      if (res.energie !== undefined) html += '<span class="label label-success">' + res.energie + ' {{jours}}</span>'
      if (res.courbe !== undefined) html += '<span class="label label-success">' + res.courbe + ' {{points}}</span>'
      if (res.energie_injection !== undefined) html += '<span class="label label-info">{{Inj.}} ' + res.energie_injection + ' {{jours}}</span>'
      if (res.courbe_injection !== undefined) html += '<span class="label label-info">{{Inj.}} ' + res.courbe_injection + ' {{points}}</span>'
      if (res.errors && res.errors.length) html += '<span class="label label-danger" title="' + $('<span>').text(res.errors.join(' | ')).html() + '">{{Erreur}}</span>'
      $root.find('.hist-row[data-pointid="' + res.pointId + '"] .historyResult').html(html)
    })
  }

  // suivi de l'import lancé en tâche de fond
  function poll() {
    $.ajax({
      type: 'POST',
      url: 'plugins/enedissge/core/ajax/enedissge.ajax.php',
      data: { action: 'importHistoryStatus' },
      dataType: 'json',
      success: function (r) {
        if (r.state != 'ok') return
        const st = r.result || {}
        const results = st.results || []
        renderResults(results)
        if (st.state == 'running') {
          $('#bt_historyValidate').addClass('disabled')
          $('#span_historyStatus').html('<i class="fas fa-spinner fa-spin"></i> {{Import en cours...}} ' + results.length + '/' + (st.total || '?'))
          if ($('#div_importHistory').length) setTimeout(poll, 3000) // arrêt si la modale est fermée
          return
        }
        $('#bt_historyValidate').removeClass('disabled')
        if (st.state == 'error') return $('#span_historyStatus').html('<span class="label label-danger">' + $('<span>').text(st.error || '').html() + '</span>')
        if (st.state == 'done') {
          const ok = results.filter(function (x) { return x.ok }).length
          $('#span_historyStatus').html('<span class="label label-' + (ok == results.length ? 'success' : 'warning') + '">' + ok + '/' + results.length + ' {{importé(s)}}</span>')
        }
      }
    })
  }

  $('#bt_historyValidate').on('click', function () {
    if ($(this).hasClass('disabled')) return
    const ids = $root.find('.cb_historyPrm:checked').map(function () { return $(this).closest('.hist-row').data('id') }).get()
    const types = $root.find('.cb_historyType:checked').map(function () { return this.value }).get()
    const dateDebut = $('#in_historyStart').val()
    const dateFin = $('#in_historyEnd').val()
    if (ids.length === 0) return $('#span_historyStatus').html('<span class="label label-warning">{{Aucun PRM sélectionné}}</span>')
    if (!types.includes('energie') && !types.includes('courbe')) return $('#span_historyStatus').html('<span class="label label-warning">{{Cocher Energie et/ou Puissance}}</span>')
    if (!types.includes('soutirage') && !types.includes('injection')) return $('#span_historyStatus').html('<span class="label label-warning">{{Cocher Soutirage et/ou Injection}}</span>')
    if (!dateDebut || !dateFin || dateDebut > dateFin) return $('#span_historyStatus').html('<span class="label label-warning">{{La date de début doit précéder la date de fin}}</span>')
    const $bt = $(this).addClass('disabled')
    $root.find('.historyResult').empty()
    $('#span_historyStatus').html('<i class="fas fa-spinner fa-spin"></i> {{Lancement...}}')
    $.ajax({
      type: 'POST',
      url: 'plugins/enedissge/core/ajax/enedissge.ajax.php',
      data: { action: 'importHistory', ids: JSON.stringify(ids), types: JSON.stringify(types), dateDebut: dateDebut, dateFin: dateFin },
      dataType: 'json',
      error: function (r) { $bt.removeClass('disabled'); $('#span_historyStatus').html('<span class="label label-danger">{{Erreur}} ' + r.status + '</span>') },
      success: function (r) {
        if (r.state != 'ok') {
          $bt.removeClass('disabled')
          return $('#span_historyStatus').html('<span class="label label-danger">' + r.result + '</span>')
        }
        setTimeout(poll, 2000)
      }
    })
  })

  syncAll()
  estimate()
  poll() // à l'ouverture : reprend le suivi si un import tourne déjà
})()
</script>