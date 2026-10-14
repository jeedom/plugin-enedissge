<?php
require_once __DIR__ . '/../../../../core/php/core.inc.php';

class enedissge extends eqLogic {

  /** Infos techniques et contractuelles (service technical) : logicalId => [nom, chemin dans data.point, sous-type, unité, historisé] */
  const INFOS = [
    'adresse'            => ['Adresse', 'donneesGenerales.adresseInstallation.numeroEtNomVoie', 'string', '', 0],
    'code_postal'        => ['Code postal', 'donneesGenerales.adresseInstallation.codePostal', 'string', '', 0],
    'commune'            => ['Commune', 'donneesGenerales.adresseInstallation.commune.libelle', 'string', '', 0],
    'etat_contrat'       => ['Etat contrat', 'donneesGenerales.etatContractuel.libelle', 'string', '', 0],
    'segment'            => ['Segment', 'donneesGenerales.segment.libelle', 'string', '', 0],
    'type_compteur'      => ['Type compteur', 'situationComptage.dispositifComptage.typeComptage.libelle', 'string', '', 0],
    'heures_creuses'     => ['Heures creuses', 'situationComptage.dispositifComptage.relais.plageHeuresCreuses', 'string', '', 0],
    'tarif_acheminement' => ['Tarif acheminement', 'situationContractuelle.structureTarifaire.formuleTarifaireAcheminement.libelle', 'string', '', 0],
    'puissance_souscrite'=> ['Puissance souscrite', 'situationContractuelle.structureTarifaire.puissanceSouscriteMax.valeur', 'numeric', 'kVA', 1],
    'puissance_raccordement' => ['Puissance raccordement', 'situationAlimentation.alimentationPrincipale.puissanceRaccordementSoutirage.valeur', 'numeric', 'kVA', 0],
  ];

  /** Positionné en preSave quand le PRM change, pour rafraîchir les infos en postSave */
  private $_prmChanged = false;
  /** Permet à l'import en masse de ne pas appeler Enedis pour chaque PRM */
  public $_skipInfos = false;

  /* ================= Gestion des PRM ================= */

  /** Équipement existant pour ce PRM (ou null) */
  public static function byPointId($pointId) {
    $eqLogic = self::byLogicalId($pointId, __CLASS__);
    if (is_object($eqLogic)) return $eqLogic;
    // anciens équipements créés sans logicalId
    foreach (self::byTypeAndSearchConfiguration(__CLASS__, '"pointId":"' . $pointId . '"') as $eqLogic) {
      if ($eqLogic->getConfiguration('pointId') == $pointId) return $eqLogic;
    }
    return null;
  }

  /**
   * Import d'une liste de PRM (texte collé ou contenu d'un CSV/TXT).
   * Une ligne par PRM, nom du site optionnel : "PRM" ou "PRM;Nom du site" (séparateurs ; , tabulation).
   * Sans nom, le numéro de PRM est utilisé comme nom d'équipement.
   * Retour : ['created' => [...], 'existing' => [...], 'invalid' => [...]]
   */
  public static function importPrm($text) {
    $result = ['created' => [], 'existing' => [], 'invalid' => []];
    $lines = preg_split('/\r\n|\r|\n/', (string) $text);
    foreach ($lines as $line) {
      $line = trim($line);
      if ($line === '') continue;
      $cols = array_map(function ($c) { return trim($c, " \t\"'"); }, preg_split('/[;,\t]/', $line));
      $pointId = '';
      $name = '';
      foreach ($cols as $col) {
        $digits = preg_replace('/\s+/', '', $col);
        if ($pointId === '' && preg_match('/^\d{14}$/', $digits)) {
          $pointId = $digits;
        } elseif ($name === '' && $col !== '') {
          $name = $col;
        }
      }
      if ($pointId === '') {
        if (!preg_match('/^(prm|pdl|point)/i', $line)) $result['invalid'][] = $line; // ignore la ligne d'en-tête
        continue;
      }
      if (is_object(self::byPointId($pointId)) || in_array($pointId, $result['created'])) {
        $result['existing'][] = $pointId;
        continue;
      }
      $eqLogic = new self();
      $eqLogic->setEqType_name(__CLASS__);
      $eqLogic->setLogicalId($pointId);
      $eqLogic->setName($name !== '' ? $name : $pointId);
      $eqLogic->setConfiguration('pointId', $pointId);
      $eqLogic->setIsEnable(1);
      $eqLogic->setIsVisible(1);
      $eqLogic->_skipInfos = true; // pas d'appel Enedis à l'import (quota), le cron hebdo s'en charge
      try {
        $eqLogic->save();
      } catch (Exception $e) {
        // nom déjà utilisé : on suffixe avec le PRM
        $eqLogic->setName($eqLogic->getName() . ' ' . $pointId);
        $eqLogic->save();
      }
      $result['created'][] = $pointId;
    }
    return $result;
  }

  public function preSave() {
    $pointId = preg_replace('/\s+/', '', (string) $this->getConfiguration('pointId'));
    // création via "Ajouter" : le PRM sera saisi ensuite
    if ($pointId === '') {
      $this->setLogicalId('');
      return;
    }
    if (!preg_match('/^\d{14}$/', $pointId)) {
      throw new Exception(__('Le PRM doit comporter 14 chiffres', __FILE__));
    }
    $other = self::byPointId($pointId);
    if (is_object($other) && $other->getId() != $this->getId()) {
      throw new Exception(__('Ce PRM existe déjà', __FILE__) . ' : ' . $other->getHumanName());
    }
    $old = ($this->getId() != '') ? self::byId($this->getId()) : null;
    $this->_prmChanged = !is_object($old) || $old->getConfiguration('pointId') != $pointId;
    $this->setConfiguration('pointId', $pointId);
    $this->setLogicalId($pointId);
  }

  public function postSave() {
    $this->createInfoCmd('energie', __('Energie', __FILE__), 'numeric', 'Wh', 1, 1);
    $this->createInfoCmd('puissance', __('Puissance', __FILE__), 'numeric', 'W', 2, 1);
    if ($this->getConfiguration('injection', 0) == 1) {
      $this->createInfoCmd('energie_injection', __('Energie injectée', __FILE__), 'numeric', 'Wh', 3, 1);
      $this->createInfoCmd('puissance_injection', __('Puissance injectée', __FILE__), 'numeric', 'W', 4, 1);
    }
    $this->createInfoCmd('mandat_valide', __('Mandat valide', __FILE__), 'binary', '', 5, 0);
    $this->createInfoCmd('mandat_fin', __('Fin de mandat', __FILE__), 'string', '', 6, 0);
    $this->createInfoCmd('mandat_jours', __('Mandat jours restants', __FILE__), 'numeric', 'j', 7, 0);
    $order = 10;
    foreach (self::INFOS as $logicalId => $info) {
      $this->createInfoCmd($logicalId, __($info[0], __FILE__), $info[2], $info[3], $order++, $info[4]);
    }
    // nouveau PRM ou PRM modifié : infos immédiates (hors import en masse)
    if ($this->_prmChanged && !$this->_skipInfos && $this->getConfiguration('pointId') != '') {
      $this->_prmChanged = false;
      try {
        $this->refreshInfos();
      } catch (Exception $e) {
        log::add(__CLASS__, 'warning', $this->getHumanName() . ' : infos non récupérées : ' . $e->getMessage());
      }
    }
    // état du mandat à jour dès la sauvegarde
    if ($this->getConfiguration('pointId') != '') $this->refreshMandat();
  }

  /** Crée une commande info si elle n'existe pas encore */
  private function createInfoCmd($logicalId, $name, $subType, $unit, $order, $historized) {
    $cmd = $this->getCmd('info', $logicalId);
    if (is_object($cmd)) return $cmd;
    $cmd = new enedissgeCmd();
    $cmd->setEqLogic_id($this->getId());
    $cmd->setLogicalId($logicalId);
    $cmd->setName($name);
    $cmd->setType('info');
    $cmd->setSubType($subType);
    $cmd->setUnite($unit);
    $cmd->setIsHistorized($historized);
    $cmd->setConfiguration('historizeMode', 'none');
    $cmd->setIsVisible(1);
    $cmd->setOrder($order);
    $cmd->save();
    return $cmd;
  }

  /* ================= Infos techniques et contractuelles ================= */

  /** Lit une valeur dans un tableau par chemin pointé "a.b.c" */
  private static function getPath(array $data, $path) {
    foreach (explode('.', $path) as $key) {
      if (!is_array($data) || !isset($data[$key])) return null;
      $data = $data[$key];
    }
    return is_array($data) ? null : $data;
  }

  /** Appel technical et mise à jour des commandes infos */
  public function refreshInfos() {
    $this->assertMandat();
    $res = self::consulterDonneesTechniques($this->getConfiguration('pointId'));
    $point = $res['data']['point'] ?? [];
    foreach (self::INFOS as $logicalId => $info) {
      $value = self::getPath($point, $info[1]);
      if ($value !== null) $this->checkAndUpdateCmd($logicalId, $value);
    }
    log::add(__CLASS__, 'debug', $this->getHumanName() . ' : infos techniques mises à jour');
  }

  /** Appelé par le cron hebdo */
  public static function weeklyInfos() {
    foreach (eqLogic::byType(__CLASS__, true) as $eqLogic) {
      if ($eqLogic->getConfiguration('pointId') == '') continue;
      try {
        $eqLogic->refreshInfos();
      } catch (Exception $e) {
        log::add(__CLASS__, 'error', $eqLogic->getHumanName() . ' : ' . $e->getMessage());
      }
      sleep(1); // limite SGE : 1 appel/s par webservice
    }
  }

  /** Lance la synchro des infos de tous les PRM en arrière-plan */
  public static function startSyncInfos() {
    $cron = new cron();
    $cron->setClass(__CLASS__);
    $cron->setFunction('weeklyInfos');
    $cron->setOnce(1);
    $cron->setSchedule(cron::convertDateToCron(strtotime('+1 minute')));
    $cron->setTimeout(120);
    $cron->save();
    $cron->run();
  }

  /* ================= Mandats (liste PRM du compte market) ================= */

  /**
   * Mandats déclarés sur le compte market : [pointId => 'Y-m-d' | null].
   * Format accepté par élément : "PRM" ou "PRM:YYYY-MM-DD".
   */
  public static function getMandats() {
    $mandats = [];
    foreach ((array) config::byKey('market::enedis_prm', 'core', array()) as $item) {
      $parts = explode(':', trim((string) $item));
      $pointId = preg_replace('/\D/', '', $parts[0]);
      if (strlen($pointId) != 14) continue;
      $date = (isset($parts[1]) && strtotime($parts[1]) !== false) ? date('Y-m-d', strtotime($parts[1])) : null;
      $mandats[$pointId] = $date;
    }
    return $mandats;
  }

  /**
   * Mandat de l'équipement : [connu, date de fin 'Y-m-d' | null].
   * TEST : la date saisie sur l'équipement (mandatFinTest) prime sur le market, à retirer ensuite.
   */
  public function getMandat() {
    $test = trim((string) $this->getConfiguration('mandatFinTest'));
    if ($test !== '' && strtotime($test) !== false) return [true, date('Y-m-d', strtotime($test))];
    $mandats = self::getMandats();
    $pointId = $this->getConfiguration('pointId');
    if (array_key_exists($pointId, $mandats)) return [true, $mandats[$pointId]];
    return [false, null];
  }

  /** Lève une exception si le PRM n'a pas de mandat valide */
  public function assertMandat() {
    list($known, $date) = $this->getMandat();
    $pointId = $this->getConfiguration('pointId');
    if (!$known) {
      throw new Exception(__('Aucun mandat pour ce PRM sur le compte market', __FILE__) . ' (' . $pointId . ')');
    }
    if ($date !== null && $date < date('Y-m-d')) {
      throw new Exception(__('Mandat expiré le', __FILE__) . ' ' . $date . ' (' . $pointId . ')');
    }
  }

  /** Met à jour les commandes de mandat de l'équipement */
  public function refreshMandat() {
    list($known, $date) = $this->getMandat();
    $jours = ($date !== null) ? (int) floor((strtotime($date) - strtotime('today')) / 86400) : null;
    $this->checkAndUpdateCmd('mandat_valide', ($known && ($jours === null || $jours >= 0)) ? 1 : 0);
    $this->checkAndUpdateCmd('mandat_fin', ($date !== null) ? $date : '');
    if ($jours !== null) $this->checkAndUpdateCmd('mandat_jours', $jours);
  }

  /** Mise à jour des mandats de tous les équipements */
  public static function syncMandats() {
    foreach (eqLogic::byType(__CLASS__, true) as $eqLogic) {
      if ($eqLogic->getConfiguration('pointId') == '') continue;
      $eqLogic->refreshMandat();
    }
  }

  /* ================= Relevé quotidien ================= */

  /**
   * Crée (ou réactive) les crons du plugin, à horaire aléatoire entre 1h00 et 5h59 :
   *  - dailyPull   : relevé de conso, tous les jours
   *  - weeklyInfos : infos techniques et contractuelles, un jour aléatoire par semaine
   * L'horaire n'est tiré qu'à la création, une mise à jour le conserve.
   */
  public static function setupCron() {
    $crons = [
      'dailyPull' => rand(0, 59) . ' ' . rand(1, 5) . ' * * *'
    ];
    foreach ($crons as $function => $schedule) {
      $cron = cron::byClassAndFunction(__CLASS__, $function);
      if (!is_object($cron)) {
        $cron = new cron();
        $cron->setClass(__CLASS__);
        $cron->setFunction($function);
        $cron->setSchedule($schedule);
      }
      $cron->setEnable(1);
      $cron->setDeamon(0);
      $cron->setTimeout(60);
      $cron->save();
      log::add(__CLASS__, 'info', 'Cron ' . $function . ' : ' . $cron->getSchedule());
    }
  }

  public static function removeCron() {
    foreach (['dailyPull', 'weeklyInfos'] as $function) {
      $cron = cron::byClassAndFunction(__CLASS__, $function);
      if (is_object($cron)) $cron->remove();
    }
  }

  /** Sens à relever : soutirage toujours, injection si activée sur l'équipement */
  public function getSensList() {
    $list = ['SOUTIRAGE'];
    if ($this->getConfiguration('injection', 0) == 1) $list[] = 'INJECTION';
    return $list;
  }

  /** Commande cible selon la mesure et le sens */
  private static function cmdFor($mesure, $sens) {
    return ($sens == 'INJECTION') ? $mesure . '_injection' : $mesure;
  }

  /** Appelé par le cron : énergie quotidienne + courbe de charge, pour chaque PRM actif et chaque sens */
  /** Appelé par le cron : énergie quotidienne + courbe de charge, selon les infos à transmettre de chaque PRM */
  public static function dailyPull() {
    self::syncMandats();
    foreach (eqLogic::byType(__CLASS__, true) as $eqLogic) {
      if ($eqLogic->getConfiguration('pointId') == '') continue;
      // non configuré = coché par défaut
      $withEnergie = ($eqLogic->getConfiguration('dataEnergie', 1) == 1);
      $withPuissance = ($eqLogic->getConfiguration('dataPuissance', 1) == 1);
      foreach ($eqLogic->getSensList() as $sens) {
        if ($withEnergie) {
          try {
            $eqLogic->pullConso(3, $sens);
          } catch (Exception $e) {
            log::add(__CLASS__, 'error', $eqLogic->getHumanName() . ' [énergie ' . $sens . '] : ' . $e->getMessage());
          }
          sleep(1); // limite SGE : 1 appel/s par webservice
        }
        if ($withPuissance) {
          try {
            $eqLogic->pullCourbe(date('Y-m-d', strtotime('-3 days')), date('Y-m-d'), $sens);
          } catch (Exception $e) {
            log::add(__CLASS__, 'error', $eqLogic->getHumanName() . ' [courbe ' . $sens . '] : ' . $e->getMessage());
          }
          sleep(1);
        }
      }
    }
  }

  /** Relevé quotidien : énergies des derniers jours (rattrape une publication Enedis en retard) */
  public function pullConso($days = 3, $sens = 'SOUTIRAGE') {
    return $this->pullEnergie(date('Y-m-d', strtotime('-' . $days . ' days')), date('Y-m-d'), $sens);
  }

  /**
   * Récupère les énergies quotidiennes entre deux dates et les historise à leur date Enedis.
   * SOUTIRAGE -> commande "energie", INJECTION -> "energie_injection".
   * Une valeur déjà présente est simplement réécrite. Retourne le nombre de valeurs.
   */
  public function pullEnergie($dateDebut, $dateFin, $sens = 'SOUTIRAGE') {
    $this->assertMandat();
    $pointId = $this->getConfiguration('pointId');
    $cmd = self::cmdFor('energie', $sens);
    $res = self::consulterMesuresDetaillees($pointId, 'ENERGIE', 'EA', $dateDebut, $dateFin, $sens);
    $grandeurs = $res['data']['grandeur'] ?? [];
    if (isset($grandeurs['points'])) $grandeurs = [$grandeurs]; // une seule grandeur renvoyée en objet
    $points = $grandeurs[0]['points'] ?? [];
    if (isset($points['d'])) $points = [$points];               // un seul point renvoyé en objet
    $count = 0;
    foreach ($points as $point) {
      if (!isset($point['v'], $point['d'])) continue;
      $this->checkAndUpdateCmd($cmd, $point['v'], $point['d'] . ' 00:00:00');
      $count++;
    }
    log::add(__CLASS__, 'debug', $this->getHumanName() . ' : ' . $count . ' valeur(s) d\'énergie ' . $sens . ' du ' . $dateDebut . ' au ' . $dateFin);
    return $count;
  }

  /**
   * Courbe corrigée uniquement en C1-C4 (Enedis : SGT4H2 en C5), brute sinon.
   * Le segment vient de la commande info "segment" (service technical).
   */
  public function useCorrectedCurve() {
    $cmd = $this->getCmd('info', 'segment');
    $segment = is_object($cmd) ? trim((string) $cmd->execCmd()) : '';
    return $segment !== '' && $segment !== 'C5';
  }

  /**
   * Courbe de charge (puissance active) entre deux dates.
   * SOUTIRAGE -> commande "puissance", INJECTION -> "puissance_injection".
   * Enedis limite à 7 jours par appel : la période est découpée en tranches.
   * Pas de 30 min en C5, 5 ou 10 min en C1-C4. Retourne le nombre de points.
   */
  public function pullCourbe($dateDebut, $dateFin, $sens = 'SOUTIRAGE') {
    $this->assertMandat();
    $pointId = $this->getConfiguration('pointId');
    $cmd = self::cmdFor('puissance', $sens);
    $corrected = $this->useCorrectedCurve();
    $start = strtotime($dateDebut);
    $end = strtotime($dateFin);
    $count = 0;
    $failed = [];
    while ($start < $end) {
      $chunkEnd = min(strtotime('+7 days', $start), $end);
      try {
        $res = self::consulterMesuresDetaillees($pointId, 'COURBE', 'PA', date('Y-m-d', $start), date('Y-m-d', $chunkEnd), $sens, 'ACCORD_CLIENT', null, $corrected);
        $grandeurs = $res['data']['grandeur'] ?? [];
        if (isset($grandeurs['points'])) $grandeurs = [$grandeurs];
        $points = $grandeurs[0]['points'] ?? [];
        if (isset($points['d'])) $points = [$points];
        // ordre chronologique : la valeur courante de la commande = le point le plus récent
        usort($points, function ($a, $b) { return strcmp($a['d'] ?? '', $b['d'] ?? ''); });
        foreach ($points as $point) {
          if (!isset($point['v'], $point['d'])) continue;
          $this->checkAndUpdateCmd($cmd, $point['v'], $point['d']);
          $count++;
        }
      } catch (Exception $e) {
        if (strpos($e->getMessage(), 'SGT4G3') !== false) {
          // tranche sans données : normal, on passe à la suivante
          log::add(__CLASS__, 'debug', $this->getHumanName() . ' : pas de courbe du ' . date('Y-m-d', $start) . ' au ' . date('Y-m-d', $chunkEnd));
        } else {
          // autre erreur : on note la tranche et on continue
          $failed[] = date('Y-m-d', $start) . ' > ' . date('Y-m-d', $chunkEnd);
          log::add(__CLASS__, 'error', $this->getHumanName() . ' : courbe ' . $sens . ' du ' . date('Y-m-d', $start) . ' au ' . date('Y-m-d', $chunkEnd) . ' : ' . $e->getMessage());
        }
      }
      $start = $chunkEnd;
      if ($start < $end) sleep(1); // limite SGE : 1 appel/s par webservice
    }
    log::add(__CLASS__, 'debug', $this->getHumanName() . ' : ' . $count . ' point(s) de courbe ' . $sens . ' ' . ($corrected ? 'corrigée' : 'brute') . ' du ' . $dateDebut . ' au ' . $dateFin);
    if (!empty($failed)) {
      throw new Exception(count($failed) . ' tranche(s) de courbe en échec (' . implode(', ', $failed) . '), ' . $count . ' point(s) importés');
    }
    return $count;
  }

  /**
   * Import d'historique pour une liste d'équipements, de $dateDebut à aujourd'hui.
   * $types : 'energie' (36 mois max) et/ou 'courbe' (24 mois max, tranches de 7 jours).
   */
  public static function importHistory(array $eqLogicIds, $dateDebut, array $types = ['energie'], $dateFin = null) {
    // sens demandés dans la modale (si aucun n'est précisé : les deux)
    $withSoutirage = in_array('soutirage', $types) || !in_array('injection', $types);
    $withInjection = in_array('injection', $types) || !in_array('soutirage', $types);
    $types = array_values(array_intersect($types, ['energie', 'courbe']));
    if (empty($types)) throw new Exception(__('Aucun type de donnée sélectionné', __FILE__));
    $start = strtotime($dateDebut);
    if ($start === false) throw new Exception(__('Date de début invalide', __FILE__));

    $today = strtotime('today');
    $startEnergie = date('Y-m-d', max($start, strtotime('-36 months', $today)));
    $startCourbe = date('Y-m-d', max($start, strtotime('-24 months', $today)));
    // Enedis exclut la date de fin : on envoie le lendemain pour inclure le jour choisi
    $end = ($dateFin != '') ? strtotime($dateFin . ' +1 day') : $today;
    if ($end === false) throw new Exception(__('Date de fin invalide', __FILE__));
    if ($end > $today) $end = $today;
    if ($start >= $end) throw new Exception(__('La date de début doit être antérieure à la date de fin', __FILE__));
    $dateFin = date('Y-m-d', $end);

    $results = [];
    foreach ($eqLogicIds as $id) {
      $eqLogic = self::byId($id);
      if (!is_object($eqLogic) || $eqLogic->getEqType_name() != __CLASS__) continue;
      $line = ['name' => $eqLogic->getHumanName(), 'pointId' => $eqLogic->getConfiguration('pointId'), 'ok' => true, 'errors' => []];
      if ($line['pointId'] == '') {
        $results[] = ['ok' => false, 'errors' => [__('PRM non renseigné', __FILE__)]] + $line;
        continue;
      }
      foreach ($eqLogic->getSensList() as $sens) {
        if ($sens == 'SOUTIRAGE' && !$withSoutirage) continue;
        if ($sens == 'INJECTION' && !$withInjection) continue;
        $suffix = ($sens == 'INJECTION') ? '_injection' : '';
        if (in_array('energie', $types)) {
          try {
            $line['energie' . $suffix] = $eqLogic->pullEnergie($startEnergie, $dateFin, $sens);
          } catch (Exception $e) {
            $line['ok'] = false;
            $line['errors'][] = __('Energie', __FILE__) . ' ' . $sens . ' : ' . $e->getMessage();
          }
          sleep(1); // limite SGE : 1 appel/s par webservice
        }
        if (in_array('courbe', $types)) {
          try {
            $line['courbe' . $suffix] = $eqLogic->pullCourbe($startCourbe, $dateFin, $sens);
          } catch (Exception $e) {
            $line['ok'] = false;
            $line['errors'][] = __('Courbe', __FILE__) . ' ' . $sens . ' : ' . $e->getMessage();
          }
          sleep(1);
        }
      }
      $results[] = $line;
    }
    return ['dateDebut' => date('Y-m-d', $start), 'results' => $results];
  }

  /* ================= Import historique en tâche de fond ================= */

  const IMPORT_CACHE = 'enedissge::importHistory';

  /** Lance l'import en arrière-plan (évite le timeout 504 du serveur web) */
  public static function startImportHistory(array $eqLogicIds, $dateDebut, array $types, $dateFin = null) {
    $status = cache::byKey(self::IMPORT_CACHE)->getValue([]);
    if (($status['state'] ?? '') == 'running') {
      throw new Exception(__('Un import est déjà en cours', __FILE__));
    }
    cache::set(self::IMPORT_CACHE, ['state' => 'running', 'total' => count($eqLogicIds), 'results' => [], 'dateDebut' => $dateDebut]);
    $cron = new cron();
    $cron->setClass(__CLASS__);
    $cron->setFunction('runImportHistory');
    $cron->setOption(['ids' => array_values($eqLogicIds), 'dateDebut' => $dateDebut, 'dateFin' => $dateFin, 'types' => $types]);
    $cron->setOnce(1);
    $cron->setSchedule(cron::convertDateToCron(strtotime('+1 minute')));
    $cron->setTimeout(1440);
    $cron->save();
    $cron->run(); // exécution immédiate en arrière-plan
  }

  /** Exécuté par le cron one-shot : un PRM après l'autre, avancement dans le cache */
  public static function runImportHistory($_options) {
    $status = ['state' => 'running', 'total' => count($_options['ids']), 'results' => [], 'dateDebut' => $_options['dateDebut']];
    try {
      foreach ($_options['ids'] as $id) {
        $res = self::importHistory([$id], $_options['dateDebut'], $_options['types'], $_options['dateFin'] ?? null);
        $status['dateDebut'] = $res['dateDebut'];
        $status['results'] = array_merge($status['results'], $res['results']);
        cache::set(self::IMPORT_CACHE, $status);
      }
      $status['state'] = 'done';
    } catch (Exception $e) {
      $status['state'] = 'error';
      $status['error'] = $e->getMessage();
      log::add(__CLASS__, 'error', 'Import historique : ' . $e->getMessage());
    }
    cache::set(self::IMPORT_CACHE, $status);
  }

  public static function getImportHistoryStatus() {
    return cache::byKey(self::IMPORT_CACHE)->getValue(['state' => 'idle']);
  }

  /* ================= Appel proxy cloud ================= */

  /**
   * Appel du proxy avec une nouvelle tentative sur erreur réseau (cURL / HTTP 0)
   * ou erreur technique Enedis (SGT500). Les erreurs fonctionnelles remontent directement.
   */
  public static function callSge($service, array $payload = [], $timeout = 60) {
    try {
      return self::callSgeOnce($service, $payload, $timeout);
    } catch (Exception $e) {
      $msg = $e->getMessage();
      if (strpos($msg, 'SGT500') === false && strpos($msg, 'cURL') === false) throw $e;
      log::add(__CLASS__, 'warning', '[' . $service . '] ' . $msg . ' - nouvelle tentative dans 5 s');
      sleep(5);
      return self::callSgeOnce($service, $payload, $timeout);
    }
  }

  /**
   * Appel générique du proxy /service/enedissge (une seule tentative).
   * $payload = corps SGE natif (noms officiels), SANS login/contratId (injectés par le proxy).
   * Retour : ['code' => 'SGT200', 'message' => 'Succès', 'data' => [...]]
   */
  public static function callSgeOnce($service, array $payload = [], $timeout = 60) {
    $url = config::byKey('service::cloud::url') . '/service/enedissge';
    $user = mb_strtolower(config::byKey('market::username'));
    if ($user == '') throw new Exception(__('Compte market non configuré', __FILE__));
    $auth = hash('sha512', $user . ':' . config::byKey('market::password'));
    $body = json_encode(['service' => $service, 'payload' => $payload], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    log::add(__CLASS__, 'debug', '[' . $service . '] >> ' . $url . ' ' . $body);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
      CURLOPT_POST => true,
      CURLOPT_POSTFIELDS => $body,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_TIMEOUT => $timeout,
      CURLINFO_HEADER_OUT => true,
      CURLOPT_CONNECTTIMEOUT => 10,
      CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Autorization: ' . $auth]
    ]);
    $response = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $sent = curl_getinfo($ch, CURLINFO_HEADER_OUT);
    $err = curl_error($ch);
    curl_close($ch);
    log::add(__CLASS__, 'debug', '[' . $service . '] << HTTP ' . $http . ' ' . $response);

    if ($response === false) throw new Exception('cURL : ' . $err);
    $result = json_decode($response, true);
    if (!is_array($result)) {
      throw new Exception(__('Réponse invalide du service SGE', __FILE__) . ' : ' . $response);
    }
    // nok à la racine (auth cloud) ou dans result (erreur proxy SGE)
    $state = $result['state'] ?? ($result['result']['state'] ?? null);
    if ($state == 'nok') {
      $error = $result['error'] ?? ($result['result']['error'] ?? 'inconnue');
      if (is_array($error)) {
        $code = $error['detail']['erreur']['resultat']['attributes']['code'] ?? '';
        $msg = $error['faultstring'] ?? json_encode($error, JSON_UNESCAPED_UNICODE);
        $error = trim($code . ' - ' . $msg, ' -');
      }
      throw new Exception('SGE [' . $service . '] : ' . $error);
    }
    return $result['result'] ?? $result;
  }

  /* ================= ACCESDONNEES ================= */

  /** RSA - RechercheServicesAccesDonnees */
  public static function rechercherServicesAcces($pointId) {
    return self::callSge('rsa', ['criteres' => ['pointId' => $pointId]]);
  }

  /** SAD - CommandeServicesAccesDonnees ($servicesSouscrits : structure WSDL) */
  public static function commanderServicesAcces($pointId, $dateFin, array $declarationAccordClient, array $servicesSouscrits, $sens = 'SOUTIRAGE') {
    return self::callSge('sad', ['demande' => [
      'donneesGenerales' => [
        'pointId' => $pointId,
        'dateFin' => $dateFin,
        'sens' => $sens,
        'declarationAccordClient' => $declarationAccordClient
      ],
      'servicesSouscrits' => $servicesSouscrits
    ]]);
  }

  /** ASAD - CommandeArretServicesAccesDonnees */
  public static function arreterServicesAcces($pointId, $serviceSouscritIds, $sens = 'SOUTIRAGE') {
    return self::callSge('asad', ['demande' => [
      'donneesGenerales' => ['pointId' => $pointId, 'sens' => $sens],
      'servicesSouscrits' => ['serviceSouscritId' => array_values((array) $serviceSouscritIds)]
    ]]);
  }

  /** MOSAD - CommandeModificationOptionsServicesAccesDonnees */
  public static function modifierOptionsServicesAcces($pointId, array $servicesSouscrits, $sens = 'SOUTIRAGE') {
    return self::callSge('mosad', ['demande' => [
      'donneesGenerales' => ['pointId' => $pointId, 'sens' => $sens],
      'servicesSouscrits' => $servicesSouscrits
    ]]);
  }

  /** RSAD - CommandeRenouvellementServicesAccesDonnees */
  public static function renouvelerServicesAcces($pointId, $dateFin, array $declarationAccordClient, array $servicesSouscrits, $sens = 'SOUTIRAGE') {
    return self::callSge('rsad', ['demande' => [
      'donneesGenerales' => [
        'pointId' => $pointId,
        'sens' => $sens,
        'declarationAccordClient' => $declarationAccordClient,
        'dateFin' => $dateFin
      ],
      'servicesSouscrits' => $servicesSouscrits
    ]]);
  }

  /* ================= CONSULTATION ================= */

  /** ADP - ConsultationDonneesTechniquesContractuelles */
  public static function consulterDonneesTechniques($pointId, $autorisationClient = true) {
    return self::callSge('technical', ['pointId' => $pointId, 'autorisationClient' => $autorisationClient]);
  }

  /** AHC - ConsultationMesures v1.1 */
  public static function consulterMesures($pointId, $autorisationClient = true) {
    return self::callSge('measures', ['pointId' => $pointId, 'autorisationClient' => $autorisationClient]);
  }

  /**
   * CMD3 - ConsultationMesuresDetaillees v3.0
   * $type : COURBE | ENERGIE | PMAX | INDEX ; $grandeur : PA | PRI | EA | PMA
   */
  public static function consulterMesuresDetaillees($pointId, $type, $grandeur, $dateDebut, $dateFin, $sens = 'SOUTIRAGE', $cadreAcces = 'ACCORD_CLIENT', $mesuresPas = null, $mesuresCorrigees = false) {
    $demande = [
      'pointId' => $pointId,
      'mesuresTypeCode' => $type,
      'grandeurPhysique' => $grandeur,
      'dateDebut' => $dateDebut,
      'dateFin' => $dateFin,
      'mesuresCorrigees' => $mesuresCorrigees,
      'sens' => $sens,
      'cadreAcces' => $cadreAcces
    ];
    if ($mesuresPas !== null) $demande['mesuresPas'] = $mesuresPas; // P1D / P1M pour PMAX
    return self::callSge('details3', ['demande' => $demande]);
  }

  /** RP - RecherchePoint v2.0 ($criteres : structure WSDL) */
  public static function rechercherPoint(array $criteres) {
    return self::callSge('search', ['criteres' => $criteres]);
  }

  /* ================= M023 ================= */

  /** MFI - $type : COURBES | INDEX | PMAX | ENERGIE */
  public static function commanderHistoriqueMesuresFines(array $pointIds, $type, $dateDebut, $dateFin, $sens = 'SOUTIRAGE', $format = 'JSON', $mesuresCorrigees = false) {
    return self::callSge('mfi', ['demande' => [
      'format' => $format,
      'pointIds' => ['pointId' => array_values($pointIds)],
      'mesuresTypeCode' => $type,
      'mesuresCorrigees' => $mesuresCorrigees,
      'dateDebut' => $dateDebut,
      'dateFin' => $dateFin,
      'sens' => $sens,
      'cadreAcces' => 'ACCORD_CLIENT'
    ]]);
  }

  /** MFA */
  public static function commanderHistoriqueMesuresFacturantes(array $pointIds, $dateDebut, $dateFin, $sens = 'SOUTIRAGE', $format = 'JSON') {
    return self::callSge('mfa', ['demande' => [
      'format' => $format,
      'pointIds' => ['pointId' => array_values($pointIds)],
      'dateDebut' => $dateDebut,
      'dateFin' => $dateFin,
      'sens' => $sens,
      'cadreAcces' => 'ACCORD_CLIENT'
    ]]);
  }

  /** ITC */
  public static function commanderInformationsTechniques(array $pointIds, $sens = 'SOUTIRAGE', $format = 'JSON') {
    return self::callSge('itc', ['demande' => [
      'format' => $format,
      'pointIds' => ['pointId' => array_values($pointIds)],
      'sens' => $sens,
      'cadreAcces' => 'ACCORD_CLIENT'
    ]]);
  }
}

class enedissgeCmd extends cmd {
  public function execute($_options = []) {
  }
}