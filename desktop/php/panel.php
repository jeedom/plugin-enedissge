<?php
if (!isConnect()) {
  throw new Exception('{{401 - Accès non autorisé}}');
}
$eqLogics = eqLogic::byType('enedissge', true);

/** Valeur d'une commande info de l'équipement ('' si absente) */
function enedissgePanelValue($eqLogic, $logicalId) {
  $cmd = $eqLogic->getCmd('info', $logicalId);
  return is_object($cmd) ? trim((string) $cmd->execCmd()) : '';
}

$rows = [];
foreach ($eqLogics as $eqLogic) {
  $pointId = $eqLogic->getConfiguration('pointId');
  if ($pointId == '') continue;
  $rows[] = [
    'id' => $eqLogic->getId(),
    'pointId' => $pointId,
    'name' => $eqLogic->getName(),
    'adresse' => enedissgePanelValue($eqLogic, 'adresse'),
    'cp' => enedissgePanelValue($eqLogic, 'code_postal'),
    'commune' => enedissgePanelValue($eqLogic, 'commune'),
    'injection' => ($eqLogic->getConfiguration('injection', 0) == 1),
    'souscrite' => enedissgePanelValue($eqLogic, 'puissance_souscrite'),
    'raccordement' => enedissgePanelValue($eqLogic, 'puissance_raccordement'),
    'tarif' => enedissgePanelValue($eqLogic, 'tarif_acheminement'),
    'compteur' => enedissgePanelValue($eqLogic, 'type_compteur'),
    'etat' => enedissgePanelValue($eqLogic, 'etat_contrat'),
    'segment' => enedissgePanelValue($eqLogic, 'segment'),
    'mandat_valide' => enedissgePanelValue($eqLogic, 'mandat_valide'),
    'mandat_fin' => enedissgePanelValue($eqLogic, 'mandat_fin'),
    'mandat_jours' => enedissgePanelValue($eqLogic, 'mandat_jours'),
  ];
}
?>
<style>
  #div_enedissgePanel { padding:15px; }
  #div_enedissgePanel .sge-bar { display:flex; align-items:center; gap:10px; margin-bottom:12px; }
  #div_enedissgePanel .sge-title { flex:1; font-size:1.3em; }
  #div_enedissgePanel .sge-table { width:100%; border-collapse:separate; border-spacing:0; border:1px solid rgba(128,128,128,.25); border-radius:6px; overflow:hidden; }
  #div_enedissgePanel .sge-table th { padding:10px 12px; text-align:left; font-weight:600; background:rgba(128,128,128,.12); cursor:pointer; user-select:none; white-space:nowrap; }
  #div_enedissgePanel .sge-table th:hover { background:rgba(128,128,128,.2); }
  #div_enedissgePanel .sge-table th .sort-icon { opacity:.35; margin-left:6px; font-size:.8em; }
  #div_enedissgePanel .sge-table th.sorted .sort-icon { opacity:1; }
  #div_enedissgePanel .sge-table td { padding:10px 12px; border-top:1px solid rgba(128,128,128,.15); vertical-align:middle; }
  #div_enedissgePanel .sge-table tbody tr:hover { background:rgba(128,128,128,.07); }
  #div_enedissgePanel .sge-prm { font-family:monospace; font-size:1.05em; font-weight:600; }
  #div_enedissgePanel .sge-sub { font-size:.85em; opacity:.65; margin-top:2px; }
  #div_enedissgePanel .sge-kva { display:inline-block; min-width:110px; }
  #div_enedissgePanel .sge-kva b { font-size:1.05em; }
  #div_enedissgePanel .sge-tags .label { margin-right:4px; font-weight:normal; }
</style>

<div id="div_enedissgePanel">
  <div class="sge-bar">
    <span class="sge-title"><i class="fas fa-bolt"></i> {{Mes PRM}} (<?php echo count($rows); ?>)</span>
    <input type="text" class="form-control input-sm" id="in_panelSearch" placeholder="{{Rechercher}}" style="width:250px;">
  </div>

  <div class="table-responsive">
    <table class="sge-table" id="table_enedissgePanel">
      <thead>
        <tr>
          <th data-col="0">{{PRM}}<i class="fas fa-sort sort-icon"></i></th>
          <th data-col="1">{{Adresse}}<i class="fas fa-sort sort-icon"></i></th>
          <th data-col="2">{{Injection}}<i class="fas fa-sort sort-icon"></i></th>
          <th data-col="3" data-type="num">{{Puissances}}<i class="fas fa-sort sort-icon"></i></th>
          <th data-col="4">{{Tarif acheminement}}<i class="fas fa-sort sort-icon"></i></th>
          <th data-col="5">{{Compteur}}<i class="fas fa-sort sort-icon"></i></th>
          <th data-col="6" data-type="num">{{Mandat}}<i class="fas fa-sort sort-icon"></i></th>
        </tr>
      </thead>
      <tbody>
        <?php
        foreach ($rows as $r) {
          $ville = trim($r['cp'] . ' ' . $r['commune']);
          $etatClass = (stripos($r['etat'], 'service') !== false) ? 'success' : 'warning';

          echo '<tr>';
          // PRM + nom
          echo '<td data-sort="' . $r['pointId'] . '">';
          echo '<a class="sge-prm" href="index.php?v=d&m=enedissge&p=enedissge&id=' . $r['id'] . '">' . $r['pointId'] . '</a>';
          if ($r['name'] != $r['pointId']) echo '<div class="sge-sub">' . $r['name'] . '</div>';
          echo '</td>';
          // Adresse sur 2 lignes
          echo '<td data-sort="' . htmlspecialchars($ville . ' ' . $r['adresse']) . '">';
          echo $r['adresse'];
          if ($ville !== '') echo '<div class="sge-sub">' . $ville . '</div>';
          echo '</td>';
          // Injection
          echo '<td data-sort="' . ($r['injection'] ? 1 : 0) . '">';
          echo $r['injection'] ? '<span class="label label-success"><i class="fas fa-solar-panel"></i> {{Oui}}</span>' : '<span class="label label-default">{{Non}}</span>';
          echo '</td>';
          // Puissances
          echo '<td data-sort="' . (float) $r['souscrite'] . '">';
          if ($r['souscrite'] !== '') echo '<div class="sge-kva"><b>' . $r['souscrite'] . '</b> kVA</div><div class="sge-sub">{{souscrite}}</div>';
          if ($r['raccordement'] !== '') echo '<div class="sge-sub" style="margin-top:4px;">' . $r['raccordement'] . ' kVA {{raccordement}}</div>';
          echo '</td>';
          // Tarif
          echo '<td data-sort="' . htmlspecialchars($r['tarif']) . '">' . $r['tarif'] . '</td>';
          // Compteur : type + badges état / segment
          echo '<td data-sort="' . htmlspecialchars($r['segment'] . ' ' . $r['compteur']) . '">';
          echo $r['compteur'];
          echo '<div class="sge-tags" style="margin-top:4px;">';
          if ($r['segment'] !== '') echo '<span class="label label-info">' . $r['segment'] . '</span>';
          if ($r['etat'] !== '') echo '<span class="label label-' . $etatClass . '">' . $r['etat'] . '</span>';
          echo '</div>';
          echo '</td>';
          // Mandat : valide / fin / jours restants (tri sur les jours, invalide en premier)
          $jours = ($r['mandat_jours'] !== '') ? (int) $r['mandat_jours'] : null;
          $sortMandat = ($r['mandat_valide'] !== '1') ? -99999 : (($jours !== null) ? $jours : 99999);
          echo '<td data-sort="' . $sortMandat . '">';
          if ($r['mandat_valide'] === '1') {
            echo '<span class="label label-success"><i class="fas fa-check"></i> {{Valide}}</span>';
          } else {
            echo '<span class="label label-danger"><i class="fas fa-times"></i> {{Non valide}}</span>';
          }
          if ($r['mandat_fin'] !== '') {
            echo '<div class="sge-sub" style="margin-top:4px;">{{Fin le}} ' . date('d/m/Y', strtotime($r['mandat_fin'])) . '</div>';
          }
          if ($jours !== null) {
            $joursClass = ($jours < 0) ? 'danger' : (($jours <= 30) ? 'warning' : 'default');
            $joursTxt = ($jours < 0) ? '{{expiré depuis}} ' . abs($jours) . ' {{j}}' : $jours . ' {{j restants}}';
            echo '<div style="margin-top:4px;"><span class="label label-' . $joursClass . '">' . $joursTxt . '</span></div>';
          }
          echo '</td>';
          echo '</tr>';
        }
        ?>
      </tbody>
    </table>
  </div>
</div>

<script>
(function () {
  const table = document.getElementById('table_enedissgePanel')
  const tbody = table.querySelector('tbody')

  // recherche
  document.getElementById('in_panelSearch').addEventListener('input', function () {
    const q = this.value.trim().toLowerCase()
    tbody.querySelectorAll('tr').forEach(function (tr) {
      tr.style.display = (q === '' || tr.textContent.toLowerCase().includes(q)) ? '' : 'none'
    })
  })

  // tri au clic sur l'en-tête (asc / desc)
  table.querySelectorAll('th').forEach(function (th) {
    th.addEventListener('click', function () {
      const col = parseInt(th.dataset.col)
      const num = th.dataset.type === 'num'
      const asc = !(th.classList.contains('sorted') && th.dataset.dir === 'asc')
      table.querySelectorAll('th').forEach(function (h) {
        h.classList.remove('sorted')
        h.querySelector('.sort-icon').className = 'fas fa-sort sort-icon'
      })
      th.classList.add('sorted')
      th.dataset.dir = asc ? 'asc' : 'desc'
      th.querySelector('.sort-icon').className = 'fas fa-sort-' + (asc ? 'up' : 'down') + ' sort-icon'

      const rows = Array.from(tbody.querySelectorAll('tr'))
      rows.sort(function (a, b) {
        let va = a.children[col].dataset.sort || ''
        let vb = b.children[col].dataset.sort || ''
        const r = num ? (parseFloat(va) || 0) - (parseFloat(vb) || 0) : va.localeCompare(vb, 'fr', { numeric: true })
        return asc ? r : -r
      })
      rows.forEach(function (tr) { tbody.appendChild(tr) })
    })
  })
})()
</script>