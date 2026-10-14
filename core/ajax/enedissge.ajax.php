<?php
try {
  require_once __DIR__ . '/../../../../core/php/core.inc.php';
  include_file('core', 'authentification', 'php');
  if (!isConnect('admin')) {
    throw new Exception(__('401 - Accès non autorisé', __FILE__));
  }
  ajax::init();

  if (init('action') == 'importPrm') {
    ajax::success(enedissge::importPrm(init('text')));
  }

  if (init('action') == 'importHistory') {
    $ids = json_decode(init('ids'), true);
    if (!is_array($ids) || empty($ids)) throw new Exception(__('Aucun PRM sélectionné', __FILE__));
    $types = json_decode(init('types', '["energie"]'), true);
    enedissge::startImportHistory($ids, init('dateDebut'), is_array($types) ? $types : ['energie'], init('dateFin'));
    ajax::success();
  }

  if (init('action') == 'importHistoryStatus') {
    ajax::success(enedissge::getImportHistoryStatus());
  }

  if (init('action') == 'removeAllPrm') {
    $count = 0;
    foreach (eqLogic::byType('enedissge') as $eqLogic) {
      $eqLogic->remove();
      $count++;
    }
    ajax::success($count);
  }

  if (init('action') == 'refreshInfos') {
    $eqLogic = enedissge::byId(init('id'));
    if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'enedissge') {
      throw new Exception(__('Equipement introuvable', __FILE__));
    }
    if ($eqLogic->getConfiguration('pointId') == '') {
      throw new Exception(__('PRM non renseigné', __FILE__));
    }
    $eqLogic->refreshInfos();
    $eqLogic->refreshMandat();
    ajax::success();
  }

  if (init('action') == 'syncInfos') {
    enedissge::startSyncInfos();
    ajax::success();
  }

  throw new Exception(__('Aucune méthode correspondante à', __FILE__) . ' : ' . init('action'));
} catch (Exception $e) {
  ajax::error(displayException($e), $e->getCode());
}