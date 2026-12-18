<?php

namespace Drupal\nlpservices;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\State\StateInterface;
use Exception;
use Symfony\Component\DependencyInjection\ContainerInterface;

class NlpNls {
  
  const string NLS_TBL = 'nlp_nls';
  const string NLS_STATUS_TBL = 'nlp_nls_status';
  const string CANVASS = 'canvass';
  const string MINIVAN = 'minivan';
  const string PHONE = 'phone';
  const string MAIL = 'mail';
  const int NOTES_MAX = 250;   // Notes max length of the note.
  // Width of the notes columns in nlp_nls_status and nlp_awards.
  const int NOTES_COLUMN_LENGTH = 256;
  const int NLS_ALL_MAX = 200;
  const string ACTIVE_NLS_SYNC_KEY = 'nlpservices.active_nls_sync.';
  // An active NL sync with no progress for this long is treated as abandoned.
  const int ACTIVE_NLS_SYNC_TIMEOUT_SECS = 300;
  public array $contactList = [self::CANVASS, self::MINIVAN, self::PHONE, self::MAIL,];
  const string DASH = '-';
  const string ASKED = 'Asked';
  const string YES = 'Yes';
  const string NO = 'Not this election';
  const string QUIT = 'Dropout';
  const string DNR = 'Did not respond';
  public array $askOptions = [
    'dash' => self::DASH,
    'asked' => self::ASKED,
    'yes' => self::YES,
    'no' => self::NO,
    'quit' => self::QUIT,
    'dnr' => self::DNR,
  ];
  public array $askList = [];
  // Column names of the status table, cached by newNlsStatus.
  private array $statusColumnNames = [];
  
  protected Connection $connection;
  protected DatabaseFunctions $dbFunctionsObj;
  protected StateInterface $state;
  protected LockBackendInterface $lock;
  
  public function __construct(
    Connection $connection,
    DatabaseFunctions $dbFunctionsObj,
    ConfigFactoryInterface $configFactory,
    StateInterface $state,
    LockBackendInterface $lock,
  ) {
    $this->connection = $connection;
    $this->dbFunctionsObj = $dbFunctionsObj;
    $this->state = $state;
    $this->lock = $lock;
    $nlpConfig = $configFactory->get('nlpservices.configuration');
    $surveyQuestions = $nlpConfig->get('nlpservices_survey_questions');
    if(empty($surveyQuestions['askList'])) {
      $this->askList = $this->askOptions;
      return;
    }
    $this->askList = $surveyQuestions['askList'];
  }

  /**
   * @param ContainerInterface $container
   * @return NlpNls
   */
  public static function create(ContainerInterface $container): NlpNls
  {
    return new static(
      $container->get('database'),
      $container->get('nlpservices.database_functions'),
      $container->get('config.factory'),
      $container->get('state'),
      $container->get('lock'),
    );
  }

  /**
   * startActiveNlsSync
   *
   * Claims the rebuild of the list of active NLs for a committee. Only one
   * rebuild per committee can run at a time.
   *
   * @param string $committee
   * @return bool - FALSE if a rebuild for the committee is already running.
   */
  public function startActiveNlsSync(string $committee): bool
  {
    // The lock makes the check and the mark one step, so two people
    // submitting at the same moment can't both start a rebuild.
    $lockName = self::ACTIVE_NLS_SYNC_KEY . $committee;
    if (!$this->lock->acquire($lockName)) { return FALSE; }
    $started = !$this->activeNlsSyncInProgress($committee);
    if ($started) {
      $this->markActiveNlsSync($committee);
    }
    $this->lock->release($lockName);
    return $started;
  }

  /**
   * markActiveNlsSync
   *
   * Records that the list of active NLs for a committee is being rebuilt. Call it
   * again as the sync makes progress so the mark does not expire.
   *
   * @param string $committee
   * @return void
   */
  public function markActiveNlsSync(string $committee): void
  {
    $this->state->set(self::ACTIVE_NLS_SYNC_KEY . $committee, time());
  }

  /**
   * endActiveNlsSync
   *
   * Clears the mark that the list of active NLs for a committee is being rebuilt.
   *
   * @param string $committee
   * @return void
   */
  public function endActiveNlsSync(string $committee): void
  {
    $this->state->delete(self::ACTIVE_NLS_SYNC_KEY . $committee);
  }

  /**
   * activeNlsSyncInProgress
   *
   * Checks if the list of active NLs for a committee is being rebuilt. A mark
   * left by a sync that stopped making progress is ignored.
   *
   * @param string $committee
   * @return bool
   */
  public function activeNlsSyncInProgress(string $committee): bool
  {
    $lastProgress = $this->state->get(self::ACTIVE_NLS_SYNC_KEY . $committee);
    if (empty($lastProgress)) { return FALSE; }
    return time() - $lastProgress < self::ACTIVE_NLS_SYNC_TIMEOUT_SECS;
  }
  
  /**
   * deleteNls
   *
   * Delete all NL records for a given committee.
   *
   * @param string $committee
   * @return void
   */
  public function deleteNls(string $committee): void
  {
    try {
      $this->connection->delete(self::NLS_TBL)
        ->condition('committee', $committee)
        ->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('deleteNls', $e);
      return;
    }
  }
  
  /**
   * deleteNl
   *
   * Delete a single NL record by mcid.
   *
   * @param int $mcid
   * @return void
   */
  public function deleteNl(int $mcid): void
  {
    try {
      $this->connection->delete(self::NLS_TBL)
        ->condition('mcid', $mcid)
        ->execute();
    } catch (Exception $e) {
      nlp_debug_msg('deleteNl', $e);
    }
  }
  
  /**
   * createNl
   *
   * Create a new NL record.
   *
   * @param array $nlRecord
   * @return bool
   */
  public function createNl(array $nlRecord): bool
  {
    unset($nlRecord['zip']);   // The ZIP is not saved for now.
    $this->deleteNl($nlRecord['mcid']);
    try {
      $this->connection->insert(self::NLS_TBL)
        ->fields($nlRecord)
        ->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('createNl', $e);
      return FALSE;
    }
    return TRUE;
  }
  
  /**
   * getNlsStatus
   *
   * Get the status record of a NL by mcid and committee.
   * If no status record exists, return an empty record with default values.
   *
   * @param int $mcid
   * @param string $committee
   * @return array
   */
  public function getNlsStatus(int $mcid,string $committee=''): array
  {
    try {
      $query = $this->connection->select(self::NLS_STATUS_TBL, 's');
      $query->fields('s');
      if(!empty($committee)) {
        $query->condition('committee',$committee);
      }
      $query->condition('mcid',$mcid);
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('getNlsStatus', $e);
      return [];
    }
    $nlStatus = $result->fetchAssoc();
    if(empty($nlStatus)) {
      $nlStatus = $this->newNlsStatus($mcid, $committee);
    }
    return $nlStatus;
  }

  /**
   * getNlsStatuses
   *
   * Get the status records of a list of NLs in a committee with one query,
   * keyed by mcid.  An NL with no status record gets a new one.
   *
   * @param array $mcids
   * @param string $committee
   * @return array
   */
  public function getNlsStatuses(array $mcids, string $committee): array
  {
    if(empty($mcids)) {return [];}
    $dbStatuses = [];
    try {
      $query = $this->connection->select(self::NLS_STATUS_TBL, 's');
      $query->fields('s');
      $query->condition('committee',$committee);
      $query->condition('mcid',$mcids,'IN');
      $result = $query->execute();
      while ($nlStatus = $result->fetchAssoc()) {
        $dbStatuses[$nlStatus['mcid']] = $nlStatus;
      }
    }
    catch (Exception $e) {
      nlp_debug_msg('getNlsStatuses', $e);
      return [];
    }
    $nlStatuses = [];
    foreach ($mcids as $mcid) {
      $nlStatuses[$mcid] = $dbStatuses[$mcid] ?? $this->newNlsStatus($mcid, $committee);
    }
    return $nlStatuses;
  }

  /**
   * newNlsStatus
   *
   * Build the default status record for an NL who has none yet.
   *
   * @param int $mcid
   * @param string $committee
   * @return array
   */
  private function newNlsStatus(int $mcid, string $committee): array
  {
    $nlStatus = [];
    if(empty($this->statusColumnNames)) {
      $this->statusColumnNames = $this->dbFunctionsObj->getColumnNames(self::NLS_STATUS_TBL);
    }
    foreach ($this->statusColumnNames as $nlpKey) {
      $nlStatus[$nlpKey] = NULL;
    }
    $nlStatus['mcid'] = $mcid;
    $nlStatus['committee'] = $committee;
    $nlStatus['contact'] = self::CANVASS;
    $nlStatus['asked'] = self::DASH;
    return $nlStatus;
  }
  
  /**
   * setNlsStatus
   *
   * Set the status record of a NL by mcid.
   * If no status record exists, create a new one.
   *
   * @param array $status
   * @return bool
   */
  public function setNlsStatus(array $status): bool
  {
    try {
      $this->connection->merge(self::NLS_STATUS_TBL)
        ->fields($status)
        ->keys([
          'mcid' => $status['mcid'],
          'committee' => $status['committee']])
        ->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('setNlsStatus', $e);
      return FALSE;
    }
    return TRUE;
  }
  
  /**
   * deleteNlsStatus
   *
   * Delete the status record of a NL by mcid.
   *
   * @param int $mcid
   * @return void
   */
  public function deleteNlsStatus(int $mcid): void
  {
    try {
      $this->connection->delete(self::NLS_STATUS_TBL)
        ->condition('mcid', $mcid)
        ->execute();
    } catch (Exception $e) {
      nlp_debug_msg('deleteNlsStatus', $e);
    }
  }
  
  /**
   * getNls
   *
   * Get all NL records for a given committee and HD.
   * If HD is 'All', get all NLs for the committee.
   * If precinct is provided, filter by precinct as well.
   *
   * The resultant array is keyed by mcid, with each value being an
   * associative array of NL information.
   *
   * The array is sorted by HD, precinct, last name, and nickname.
   *
   * @param string $committee
   * @param mixed $hd
   * @param string $precinct
   * @param string $county - The county, '' for all counties.
   * @return array
   */
  public function getNls(string $committee, mixed $hd, string $precinct='', string $county=''): array
  {
    try {
      $query = $this->connection->select(self::NLS_TBL, 'n');
      $query->fields('n');
      $query->condition('n.committee',$committee);
      if ($hd != 'All' && !empty($hd)) {
        $query->condition('n.hd',$hd);
      }
      if (!empty($precinct)) {
        $query->condition('n.precinct',$precinct);
      }
      if ($county !== '') {
        $query->condition('n.county',$county);
      }
      $query->orderBy('hd');
      $query->orderBy('precinct');
      $query->orderBy('lastName');
      $query->orderBy('nickname');
      $result =  $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('getNls', $e);
      return [];
    }
    // Fetch each NL record, then attach the status records with one query.
    $nlRecords = [];
    while ($nlRecord = $result->fetchAssoc()) {
      $nlRecords[$nlRecord['mcid']] = $nlRecord;
    }
    $nlStatuses = $this->getNlsStatuses(array_keys($nlRecords), $committee);
    foreach ($nlRecords as $mcid => $nlRecord) {
      $nlRecords[$mcid]['status'] = $nlStatuses[$mcid] ?? $this->newNlsStatus($mcid, $committee);
    }
    return HouseDistrict::sortRecords($nlRecords);
  }

  /**
   * getHdList
   *
   * Get a list of distinct HD numbers for a given committee.
   * The list is ordered numerically.
   *
   * @param string $committee
   * @return array
   */
  public function getHdList(string $committee): array
  {
    // Get the list of distinct HD numbers for this group, order numerically.
    try {
      $query = $this->connection->select(self::NLS_TBL, 'n');
      $query->addField('n', 'hd');
      $query->distinct();
      $query->condition('n.committee',$committee);
      $query->orderBy('hd');
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('getHdList', $e);
      return [];
    }
    
    $hdOptions = [];
    while ($hdRecord = $result->fetchAssoc()) {
      $hdOptions[] = $hdRecord['hd'];
    }
    return HouseDistrict::sortList($hdOptions);
  }
  
  /**
   * getCountyList
   *
   * Get the distinct counties of the NLs in a committee, optionally in one
   * HD, in alphabetical order.  Used on sites organized by legislative
   * district (North Dakota), where a committee can contain parts of several
   * counties.
   *
   * @param string $committee
   * @param string $hd - The house district, or '' for all HDs.
   * @return array - county names.
   */
  public function getCountyList(string $committee, string $hd=''): array
  {
    try {
      $query = $this->connection->select(self::NLS_TBL, 'n');
      $query->addField('n', 'county');
      $query->distinct();
      $query->condition('n.committee',$committee);
      $query->isNotNull('n.county');
      $query->condition('n.county','','<>');
      if(!empty($hd)) {
        $query->condition('n.hd',$hd);
      }
      $query->orderBy('county');
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('getCountyList', $e);
      return [];
    }
    $counties = [];
    while ($countyRecord = $result->fetchAssoc()) {
      $counties[] = $countyRecord['county'];
    }
    return $counties;
  }

  /**
   * getCountiesByMcid
   *
   * Get the county of every NL in a committee in one query, keyed by mcid.
   * Used to narrow lists of Drupal users (whose accounts have no county) by county.
   *
   * @param string $committee
   * @return array - mcid => county.
   */
  public function getCountiesByMcid(string $committee): array
  {
    try {
      $query = $this->connection->select(self::NLS_TBL, 'n');
      $query->fields('n', ['mcid', 'county']);
      $query->condition('n.committee',$committee);
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('getCountiesByMcid', $e);
      return [];
    }
    $counties = [];
    while ($nlRecord = $result->fetchAssoc()) {
      $counties[$nlRecord['mcid']] = $nlRecord['county'];
    }
    return $counties;
  }

  /**
   * getPrecinctsByMcid
   *
   * Get the precinct of every NL in a committee in one query, keyed by mcid.
   * Used to narrow lists of Drupal users (whose accounts have no precinct) by precinct.
   *
   * @param string $committee
   * @return array - mcid => precinct.
   */
  public function getPrecinctsByMcid(string $committee): array
  {
    try {
      $query = $this->connection->select(self::NLS_TBL, 'n');
      $query->fields('n', ['mcid', 'precinct']);
      $query->condition('n.committee',$committee);
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('getPrecinctsByMcid', $e);
      return [];
    }
    $precincts = [];
    while ($nlRecord = $result->fetchAssoc()) {
      $precincts[$nlRecord['mcid']] = $nlRecord['precinct'];
    }
    return $precincts;
  }

  /**
   * getPctList
   *
   * Get a list of distinct precinct numbers for a given committee and HD.
   * If HD is 0, get all precincts for the committee.
   * The list is ordered numerically by precinct number.
   *
   * @param string $committee
   * @param string $hd - The house district, or '' for all HDs.
   * @param string $county - The county, '' for all counties.
   * @return array
   */
  public function getPctList(string $committee, string $hd='', string $county=''): array
  {
    // Get the list of precinct numbers with at least one prospective NL in
    // this HD and order numerically by precinct number.
    try {
      $query = $this->connection->select(self::NLS_TBL, 'n');
      $query->addField('n', 'precinct');
      $query->distinct();
      $query->condition('n.committee',$committee);
      if(!empty($hd)) {
        $query->condition('hd',$hd);
      }
      if ($county !== '') {
        $query->condition('n.county',$county);
      }
      $query->orderBy('precinct');
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('getPctList', $e);
      return [];
    }
    $pctOptions = [];
    while ($pct = $result->fetchAssoc()) {
      $pctOptions[] = $pct['precinct'];
    }
    return $pctOptions;
  }
  
  /**
   * getNlById
   *
   * Get a single NL record by mcid.
   * Returns an associative array of NL information.
   *
   * @param int|null $mcid
   * @return array
   */
  public function getNlById(int|null $mcid): array
  {
    try {
      $query = $this->connection->select(self::NLS_TBL, 'n');
      $query->fields('n');
      $query->condition('mcid',$mcid);
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('getNlById', $e);
      return [];
    }
    $nlRecord = $result->fetchAssoc();
    if(empty($nlRecord)) return [];
    return $nlRecord;
  }
  
  /**
   * getCommitteeNls
   *
   * Get all NL records for a given committee and HD.
   * If HD is 'All', get all NLs for the committee.
   * Returns an associative array of NL information keyed by mcid.
   *
   * @param string $committee
   * @param int|string $hd
   * @param string $county - The county, '' for all counties.
   * @return array
   */
  public function getCommitteeNls(string $committee, int|string $hd='All', string $county=''): array
  {
    try {
      $query = $this->connection->select(self::NLS_TBL, 'n');
      $query->join(self::NLS_STATUS_TBL, 's', 'n.mcid = s.mcid');
      $query->fields('n');
      $query->fields('s');
      $query->condition('n.committee',$committee);
      if(!empty($hd) && $hd!='All' ) {
        $query->condition('n.'.'hd',$hd);
      }
      if ($county !== '') {
        $query->condition('n.county',$county);
      }
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('getCommitteeNls', $e);
      return [];
    }
    $nlRecords = [];
    while ($nlRecord = $result->fetchAssoc()) {
      $nlRecords[$nlRecord['mcid']] = $nlRecord;
    }
    return $nlRecords;
  }

  /**
   * resultsReported
   *
   * Check if results have been reported for a given mcid and committee.
   * If not, update the status to indicate results have been reported.
   *
   * @param int $mcid
   * @param string $committee
   * @return bool
   */
  public function resultsReported(int $mcid,string $committee): bool
  {
    try {
      $query = $this->connection->select(self::NLS_STATUS_TBL, 's');
      $query->addField('s', 'resultsReported');
      $query->condition('mcid',$mcid);
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('resultsReported', $e);
      return FALSE;
    }
    $resultsReported = $result->fetchAssoc();
    if(!empty($resultsReported['resultsReported'])) {
      return TRUE;
    }
    try {
      $this->connection->update(self::NLS_STATUS_TBL)
        ->fields(['resultsReported' => 'Y',])
        ->condition('mcid',$mcid)
        ->condition('committee',$committee)
        ->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('resultsReported', $e);
      return FALSE;
    }
    return TRUE;
  }
  
  /**
   * updateNlStatus
   *
   * Update the status record of a NL by mcid.
   * The $status array should contain the fields to be updated.
   *
   * @param int $mcid
   * @param array $status
   * @return void
   */
  public function updateNlStatus(int $mcid,array $status): void
  {
    try {
      $this->connection->update(self::NLS_STATUS_TBL)
        ->fields($status)
        ->condition('mcid', $mcid)
        ->execute();
    } catch (Exception $e) {
      nlp_debug_msg('updateNlStatus', $e);
    }
  }
  
  /**
   * searchNls
   *
   * Search for NLs by a needle fragment across lastName, firstName, nickname, email, and mcid.
   * Filter by committee (with status attached) or by an explicit mcids list.
   * Returns an associative array of NL records keyed by mcid.
   *
   * @param string $needle
   * @param string $committee - filter by committee and attach status to each record.
   * @param array $mcids - filter by this set of mcids instead.
   * @return array
   */
  public function searchNls(string $needle, string $committee = '', array $mcids = []): array
  {
    try {
      $query = $this->connection->select(self::NLS_TBL, 'n');
      $query->fields('n');
      if(!empty($committee)) {
        $query->condition('committee', $committee);
      } elseif (!empty($mcids)) {
        $query->condition('mcid', $mcids, 'IN');
      }
      $orGroup = $query->orConditionGroup()
        ->condition('lastName', "%" . $query->escapeLike($needle) . "%", 'LIKE')
        ->condition('firstName', "%" . $query->escapeLike($needle) . "%", 'LIKE')
        ->condition('nickname', "%" . $query->escapeLike($needle) . "%", 'LIKE')
        ->condition('email', "%" . $query->escapeLike($needle) . "%", 'LIKE')
        ->condition('mcid', "%" . $query->escapeLike($needle) . "%", 'LIKE');
      $query->condition($orGroup);
      $query->orderBy('lastName');
      $query->orderBy('nickname');
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('searchNls', $e);
      return [];
    }
    $nlRecords = [];
    while ($nlRecord = $result->fetchAssoc()) {
      $nlRecords[$nlRecord['mcid']] = $nlRecord;
    }
    if(!empty($committee)) {
      $nlStatuses = $this->getNlsStatuses(array_keys($nlRecords), $committee);
      foreach ($nlRecords as $mcid => $nlRecord) {
        $nlRecords[$mcid]['status'] = $nlStatuses[$mcid] ?? $this->newNlsStatus($mcid, $committee);
      }
    }
    return $nlRecords;
  }

  /**
   * getNlsByIds
   *
   * Get NL records by an array of mcids.
   * If hd or precinct is provided, filter by those as well.
   * Returns an associative array of NL records keyed by mcid.
   *
   * @param array $mcids
   * @param string $hd - The house district, or '' for all HDs.
   * @param string $precinct
   * @return array
   */
  public function getNlsByIds(array $mcids, string $hd='', string $precinct=''): array
  {
    if (empty($mcids)) {return [];}
    try {
      $query = $this->connection->select(self::NLS_TBL, 'n');
      $query->fields('n');
      $query->condition('mcid', $mcids, 'IN');
      if(!empty($precinct)) {
        $query->condition('precinct', $precinct);
      } elseif (!empty($hd)) {
        $query->condition('hd', $hd);
      }
      $query->orderBy('hd');
      $query->orderBy('lastName');
      $query->orderBy('firstName');
      $result = $query->execute();
    } catch (Exception $e) {
      nlp_debug_msg('getNlsByIds', $e);
      return [];
    }
    $nlRecords = [];
    while ($nlRecord = $result->fetchAssoc()) {
      $nlRecords[$nlRecord['mcid']] = $nlRecord;
    }
    return HouseDistrict::sortRecords($nlRecords);
  }
  
  /**
   * getDistinctHdByMcids
   *
   * Get a list of distinct HD values for the given mcid array.
   * The list is ordered numerically.
   *
   * @param array $mcids
   * @return array
   */
  public function getDistinctHdByMcids(array $mcids): array
  {
    if (empty($mcids)) {
      return [];
    }
    try {
      $query = $this->connection->select(self::NLS_TBL, 'n');
      $query->addField('n', 'hd');
      $query->distinct();
      $query->condition('mcid', $mcids, 'IN');
      $query->orderBy('hd');
      $result = $query->execute();
    } catch (Exception $e) {
      nlp_debug_msg('getDistinctHdByMcids', $e);
      return [];
    }
    $hdList = [];
    while ($row = $result->fetchAssoc()) {
      $hdList[] = $row['hd'];
    }
    return HouseDistrict::sortList($hdList);
  }
  
  /**
   * getDistinctPrecinctByMcids
   *
   * Get a list of distinct precinct values for the given mcid array.
   * The list is ordered numerically.
   *
   * @param array $mcids
   * @return array
   */
  public function getDistinctPrecinctByMcids(array $mcids): array
  {
    if (empty($mcids)) {
      return [];
    }
    try {
      $query = $this->connection->select(self::NLS_TBL, 'n');
      $query->addField('n', 'precinct');
      $query->distinct();
      $query->condition('mcid', $mcids, 'IN');
      $query->orderBy('precinct');
      $result = $query->execute();
    } catch (Exception $e) {
      nlp_debug_msg('getDistinctPrecinctByMcids', $e);
      return [];
    }
    $precinctList = [];
    while ($row = $result->fetchAssoc()) {
      $precinctList[] = $row['precinct'];
    }
    return $precinctList;
  }
  
  /**
   * getDistinctHdPrecinctArrayByMcids
   *
   * Get a list of distinct hd and precinct values for the given mcid array.
   * Returns an array with hd as keys and precincts as values.
   *
   * @param array $mcids
   * @return array
   */
  public function getDistinctHdPrecinctArrayByMcids(array $mcids): array
  {
    if (empty($mcids)) {return [];}
    try {
      $query = $this->connection->select(self::NLS_TBL, 'n');
      $query->addField('n', 'hd');
      $query->addField('n', 'precinct');
      $query->distinct();
      $query->condition('mcid', $mcids, 'IN');
      $query->orderBy('precinct');
      $result = $query->execute();
    } catch (Exception $e) {
      nlp_debug_msg('getDistinctHdPrecinctArrayByMcids', $e);
      return [];
    }
    $precinctArray = [];
    while ($row = $result->fetchAssoc()) {
      $precinctArray[$row['hd']][$row['precinct']] = $row['precinct'];
    }
    return $precinctArray;
  }
  
  /**
   * getCommitteeNlsParticipation
   *
   * Get the number of NLs signed up and results reported for a committee.
   * Returns an array with keys 'participatingNls' and 'resultsReported'.
   *
   * @param string $committee
   * @return array
   */
  public function getCommitteeNlsParticipation(string $committee): array
  {
    try {
      $query = $this->connection->select(self::NLS_STATUS_TBL, 's');
      $query->addExpression('SUM(CASE WHEN s.signedUp = \'Y\' THEN 1 ELSE 0 END)', 'participatingNls');
      $query->addExpression('SUM(CASE WHEN s.resultsReported = \'Y\' THEN 1 ELSE 0 END)', 'resultsReported');
      $query->condition('s.committee', $committee);
      $result = $query->execute();
    } catch (Exception $e) {
      nlp_debug_msg('getCommitteeNlsParticipation', $e);
      return [];
    }
    return $result->fetchAssoc();
  }

  /** * * * * * * * * * * * * * * * * * * * * * * * * * * * * * *
   * decodeNote
   *
   * Turns a stored (HTML-encoded) note back into the text the user typed.
   * Decodes repeatedly so a note encoded more than once by earlier saves
   * (doesn&amp;#039;t) comes back clean.
   *
   * @param string|null $note
   * @return string
   */
  public static function decodeNote(?string $note): string
  {
    $text = (string) $note;
    for ($i = 0; $i < 5; $i++) {
      $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5);
      if ($decoded === $text) {break;}
      $text = $decoded;
    }
    return $text;
  }

  /** * * * * * * * * * * * * * * * * * * * * * * * * * * * * * *
   * encodeNote
   *
   * Prepares a note typed in a form for storage: decodes anything already
   * encoded, normalizes line endings, shortens it to NOTES_MAX characters
   * (adding "..."), then HTML-encodes it. Encoding makes the text longer
   * (an apostrophe becomes &#039;), so the text is shortened further until
   * the encoded result fits the notes column.
   *
   * @param string|null $note
   * @return string
   */
  public static function encodeNote(?string $note): string
  {
    $text = str_replace(["\r\n", "\r"], "\n", self::decodeNote($note));
    $text = trim($text);
    $keep = mb_strlen($text);
    $suffix = '';
    if ($keep > self::NOTES_MAX) {
      $keep = self::NOTES_MAX;
      $suffix = '...';
    }
    do {
      $encoded = htmlentities(mb_substr($text, 0, $keep) . $suffix, ENT_QUOTES);
      $suffix = '...';
      $keep--;
    } while (mb_strlen($encoded) > self::NOTES_COLUMN_LENGTH && $keep >= 0);
    return $encoded;
  }

}
