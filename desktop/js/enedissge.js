/* This file is part of Jeedom.
*
* Jeedom is free software: you can redistribute it and/or modify
* it under the terms of the GNU General Public License as published by
* the Free Software Foundation, either version 3 of the License, or
* (at your option) any later version.
*
* Jeedom is distributed in the hope that it will be useful,
* but WITHOUT ANY WARRANTY; without even the implied warranty of
* MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
* GNU General Public License for more details.
*
* You should have received a copy of the GNU General Public License
* along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
*/

/* Permet la réorganisation des commandes dans l'équipement */
$("#table_cmd").sortable({
  axis: "y",
  cursor: "move",
  items: ".cmd",
  placeholder: "ui-state-highlight",
  tolerance: "intersect",
  forcePlaceholderSize: true
})

/* Fonction permettant l'affichage des commandes dans l'équipement */
function addCmdToTable(_cmd) {
  if (!isset(_cmd)) {
    var _cmd = { configuration: {} }
  }
  if (!isset(_cmd.configuration)) {
    _cmd.configuration = {}
  }
  var tr = '<tr class="cmd" data-cmd_id="' + init(_cmd.id) + '">'
  tr += '<td class="hidden-xs">'
  tr += '<span class="cmdAttr" data-l1key="id"></span>'
  tr += '</td>'
  tr += '<td>'
  tr += '<div class="input-group">'
  tr += '<input class="cmdAttr form-control input-sm roundedLeft" data-l1key="name" placeholder="{{Nom de la commande}}">'
  tr += '<span class="input-group-btn"><a class="cmdAction btn btn-sm btn-default" data-l1key="chooseIcon" title="{{Choisir une icône}}"><i class="fas fa-icons"></i></a></span>'
  tr += '<span class="cmdAttr input-group-addon roundedRight" data-l1key="display" data-l2key="icon" style="font-size:19px;padding:0 5px 0 0!important;"></span>'
  tr += '</div>'
  tr += '<select class="cmdAttr form-control input-sm" data-l1key="value" style="display:none;margin-top:5px;" title="{{Commande info liée}}">'
  tr += '<option value="">{{Aucune}}</option>'
  tr += '</select>'
  tr += '</td>'
  tr += '<td>'
  tr += '<span class="type" type="' + init(_cmd.type) + '">' + jeedom.cmd.availableType() + '</span>'
  tr += '<span class="subType" subType="' + init(_cmd.subType) + '"></span>'
  tr += '</td>'
  tr += '<td>'
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isVisible" checked/>{{Afficher}}</label> '
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isHistorized" checked/>{{Historiser}}</label> '
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="display" data-l2key="invertBinary"/>{{Inverser}}</label> '
  tr += '<div style="margin-top:7px;">'
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="minValue" placeholder="{{Min}}" title="{{Min}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">'
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="maxValue" placeholder="{{Max}}" title="{{Max}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">'
  tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="unite" placeholder="Unité" title="{{Unité}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">'
  tr += '</div>'
  tr += '</td>'
  tr += '<td>';
  tr += '<span class="cmdAttr" data-l1key="htmlstate"></span>';
  tr += '</td>';
  tr += '<td>'
  if (is_numeric(_cmd.id)) {
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="configure"><i class="fas fa-cogs"></i></a> '
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fas fa-rss"></i> {{Tester}}</a>'
  }
  tr += '<i class="fas fa-minus-circle pull-right cmdAction cursor" data-action="remove" title="{{Supprimer la commande}}"></i></td>'
  tr += '</tr>'
  $('#table_cmd tbody').append(tr)
  var tr = $('#table_cmd tbody tr').last()
  jeedom.eqLogic.buildSelectCmd({
    id: $('.eqLogicAttr[data-l1key=id]').value(),
    filter: { type: 'info' },
    error: function (error) {
      $('#div_alert').showAlert({ message: error.message, level: 'danger' })
    },
    success: function (result) {
      tr.find('.cmdAttr[data-l1key=value]').append(result)
      tr.setValues(_cmd, '.cmdAttr')
      jeedom.cmd.changeType(tr, init(_cmd.subType))
    }
  })
}

$('#bt_importPrm').off('click').on('click', function () {
  const url = 'index.php?v=d&plugin=enedissge&modal=import'
  if (typeof jeeDialog !== 'undefined') {
    jeeDialog.dialog({ id: 'jee_modal', title: '{{Importer une liste de PRM}}', contentUrl: url, width: 600, height: 520 })
  } else {
    $('#md_modal').dialog({ title: '{{Importer une liste de PRM}}' }).load(url).dialog('open')
  }
})

$('#bt_removeAllPrm').off('click').on('click', function () {
  const msg = '{{Supprimer TOUS les PRM et leurs historiques ? Action irréversible.}}'
  const confirmFn = (typeof jeeDialog !== 'undefined')
    ? cb => jeeDialog.confirm(msg, cb)
    : cb => bootbox.confirm(msg, cb)
  confirmFn(function (ok) {
    if (!ok) return
    $.ajax({
      type: 'POST',
      url: 'plugins/enedissge/core/ajax/enedissge.ajax.php',
      data: { action: 'removeAllPrm' },
      dataType: 'json',
      success: function (r) {
        if (r.state != 'ok') {
          return $.fn.showAlert ? $.fn.showAlert({ message: r.result, level: 'danger' }) : alert(r.result)
        }
        window.location.reload()
      }
    })
  })
})

$('#bt_importHistory').off('click').on('click', function () {
  const url = 'index.php?v=d&plugin=enedissge&modal=history'
  if (typeof jeeDialog !== 'undefined') {
    jeeDialog.dialog({ id: 'jee_modal', title: '{{Import historique}}', contentUrl: url, width: 1000, height: 600 })
  } else {
    $('#md_modal').dialog({ title: '{{Import historique}}' }).load(url).dialog('open')
  }
})

$('#bt_eqImportHistory').off('click').on('click', function () {
  const id = $('.eqLogicAttr[data-l1key=id]').value()
  if (!id) return
  const url = 'index.php?v=d&plugin=enedissge&modal=history&eqLogic_id=' + id
  if (typeof jeeDialog !== 'undefined') {
    jeeDialog.dialog({ id: 'jee_modal', title: '{{Import historique}}', contentUrl: url, width: 1000, height: 600 })
  } else {
    $('#md_modal').dialog({ title: '{{Import historique}}' }).load(url).dialog('open')
  }
})

function printEqLogic(_eqLogic) {
  const msg = (typeof enedissgeNoMandat !== 'undefined') ? enedissgeNoMandat[_eqLogic.id] : null
  if (msg) {
    $('#span_noMandat').text(msg)
    $('#div_noMandat').show()
  } else {
    $('#div_noMandat').hide()
  }
  // Infos à transmettre : cochées par défaut tant qu'elles n'ont jamais été enregistrées
  const conf = _eqLogic.configuration || {}
  if (conf.dataEnergie === undefined || conf.dataEnergie === '') {
    $('.eqLogicAttr[data-l1key=configuration][data-l2key=dataEnergie]').prop('checked', true)
  }
  if (conf.dataPuissance === undefined || conf.dataPuissance === '') {
    $('.eqLogicAttr[data-l1key=configuration][data-l2key=dataPuissance]').prop('checked', true)
  }
}

$('#bt_eqRefreshInfos').off('click').on('click', function () {
  const id = $('.eqLogicAttr[data-l1key=id]').value()
  if (!id) return
  const $bt = $(this).addClass('disabled')
  $bt.find('i').addClass('fa-spin')
  $.ajax({
    type: 'POST',
    url: 'plugins/enedissge/core/ajax/enedissge.ajax.php',
    data: { action: 'refreshInfos', id: id },
    dataType: 'json',
    complete: function () {
      $bt.removeClass('disabled')
      $bt.find('i').removeClass('fa-spin')
    },
    success: function (r) {
      if (r.state != 'ok') {
        return (window.jeedomUtils && jeedomUtils.showAlert)
          ? jeedomUtils.showAlert({ message: r.result, level: 'danger' })
          : $.fn.showAlert({ message: r.result, level: 'danger' })
      }
      // recharge l'équipement pour afficher les nouvelles valeurs
      window.location.href = 'index.php?v=d&m=enedissge&p=enedissge&id=' + id
    }
  })
})

$('#bt_syncInfos').off('click').on('click', function () {
  $.ajax({
    type: 'POST',
    url: 'plugins/enedissge/core/ajax/enedissge.ajax.php',
    data: { action: 'syncInfos' },
    dataType: 'json',
    success: function (r) {
      const msg = (r.state == 'ok') ? '{{Synchronisation lancée en arrière-plan (quelques minutes), voir le log enedissge}}' : r.result
      const level = (r.state == 'ok') ? 'success' : 'danger'
      return (window.jeedomUtils && jeedomUtils.showAlert)
        ? jeedomUtils.showAlert({ message: msg, level: level })
        : $.fn.showAlert({ message: msg, level: level })
    }
  })
})