<?php
if (!isConnect('admin')) {
  throw new Exception('{{401 - Accès non autorisé}}');
}
$eqLogicId = init('eqLogic_id');
$eqLogics = ($eqLogicId != '') ? array_filter([eqLogic::byId($eqLogicId)]) : eqLogic::byType('enedissge');
$minDate = date('Y-m-d', strtotime('-36 months'));
$maxDate = date('Y-m-d', strtotime('-1 day'));
$defDate = date('Y-m-d', strtotime('-1 year'));
?>
<style>
  #div_importHistory .hist-bar { display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:10px; }
  #div_importHistory .hist-bar input[type=date] { width:170px; }
  #div_importHistory .hist-bar .hist-spacer { flex:1; }
  #div_importHistory .hist-list { max-height:360px; overflow:auto; border:1px solid var(--bsBorder-color, rgba(128,128,128,.3)); border-radius:4px; }
  #div_importHistory .hist-row { display:flex; align-items:center; gap:10px; padding:6px 10px; border-bottom:1px solid rgba(128,128,128,.15); cursor:pointer; }
  #div_importHistory .hist-row:last-child { border-bottom:none; }
  #div_importHistory .hist-row:hover { background:rgba(128,128,128,.08); }
  #div_importHistory .hist-row.disabled { opacity:.5; cursor:default; }
  #div_importHistory .hist-name { flex:1; font-weight:bold; }
  #div_importHistory .hist-prm { font-weight:normal; font-size:.85em; opacity:.7; margin-left:6px; }
  #div_importHistory .hist-help { font-size:.85em; opacity:.7; margin-top:8px; }
</style>

<div id="div_importHistory">
  <div class="hist-bar">
    <label style="margin:0;">{{Depuis le}}</label>
    <input type="date" class="form-control input-sm" id="in_historyStart"
      value="<?php echo $defDate; ?>" min="<?php echo $minDate; ?>" max="<?php echo $maxDate; ?>">
    <?php if ($eqLogicId == '') { ?>
    <label class="checkbox-inline" style="margin:0;"><input type="checkbox" id="cb_historyAll" checked> {{Tout cocher}}</label>
    <input type="text" class="form-control input-sm" id="in_historySearch" placeholder="{{Rechercher nom ou PRM}}" style="width:200px;">
    <?php } ?>
    <span class="hist-spacer"></span>
    <span id="span_historyStatus"></span>
    <a class="btn btn-sm btn-success" id="bt_historyValidate"><i class="fas fa-download"></i> {{Importer}}</a>
  </div>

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
    {{Énergie quotidienne de la date choisie à aujourd'hui (36 mois max). 1 appel par PRM.}}
  </div>
</div>

<script>
(function () {
  const $root = $('#div_importHistory')

  // clic sur la ligne = cocher/décocher
  $root.find('.hist-row:not(.disabled)').on('click', function (e) {
    if ($(e.target).is('input')) return
    const $cb = $(this).find('.cb_historyPrm')
    $cb.prop('checked', !$cb.prop('checked'))
  })

  // filtre sur le nom ou le PRM
  $('#in_historySearch').on('input', function () {
    const q = this.value.trim().toLowerCase()
    $root.find('.hist-row').each(function () {
      const txt = ($(this).find('.hist-name').text() + ' ' + $(this).data('pointid')).toLowerCase()
      $(this).toggle(q === '' || txt.includes(q))
    })
  })

  $('#cb_historyAll').on('change', function () {
    $root.find('.cb_historyPrm:not(:disabled)').prop('checked', this.checked)
  })

  $('#bt_historyValidate').on('click', function () {
    const ids = $root.find('.cb_historyPrm:checked').map(function () { return $(this).closest('.hist-row').data('id') }).get()
    if (ids.length === 0) return $('#span_historyStatus').html('<span class="label label-warning">{{Aucun PRM sélectionné}}</span>')
    const $bt = $(this).addClass('disabled')
    $root.find('.historyResult').empty()
    $('#span_historyStatus').html('<i class="fas fa-spinner fa-spin"></i> {{Import en cours...}}')
    $.ajax({
      type: 'POST',
      url: 'plugins/enedissge/core/ajax/enedissge.ajax.php',
      data: { action: 'importHistory', ids: JSON.stringify(ids), dateDebut: $('#in_historyStart').val() },
      dataType: 'json',
      timeout: 0,
      complete: () => $bt.removeClass('disabled'),
      error: r => $('#span_historyStatus').html('<span class="label label-danger">{{Erreur}} ' + r.status + '</span>'),
      success: function (r) {
        if (r.state != 'ok') return $('#span_historyStatus').html('<span class="label label-danger">' + r.result + '</span>')
        let ok = 0
        r.result.results.forEach(res => {
          if (res.ok) ok++
          $root.find('.hist-row[data-pointid="' + res.pointId + '"] .historyResult').html(res.ok
            ? '<span class="label label-success">' + res.count + ' {{jours}}</span>'
            : '<span class="label label-danger" title="' + $('<span>').text(res.error).html() + '">{{Erreur}}</span>')
        })
        $('#span_historyStatus').html('<span class="label label-' + (ok == r.result.results.length ? 'success' : 'warning') + '">' + ok + '/' + r.result.results.length + ' {{importé(s)}}</span>')
      }
    })
  })
})()
</script>