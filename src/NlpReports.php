<?php

namespace Drupal\nlpservices;

use Drupal\Component\Utility\Html;
use Drupal\Core\Database\Connection;
use Exception;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Database;

class NlpReports {
  
  const string NLP_RESULTS_TBL = 'nlp_results';
  const int BATCH_LIMIT = 1000;
  const string CONTACT = 'contact';
  const string SURVEY = 'Survey';
  const string POSTCARD = 'Mailed postcard';
  public const int MAX_COMMENT = 190;
  const int MULTI_INSERT = 200;
  const int BATCH = 50;
  
  public array $records = [];
  private int $sqlCnt = 0;
  private int $batchCnt = 0;
  private array $reportFields;  // Column names from the report table.
  private string $cycle;
  protected NlpConfiguration $nlpConfiguration;
  protected Connection $connection;
  protected DatabaseFunctions $dbFunctionsObj;

  public function __construct(NlpConfiguration $nlpConfiguration, Connection $connection,
                              DatabaseFunctions $dbFunctionsObj) {
    $this->nlpConfiguration = $nlpConfiguration;
    $this->connection = $connection;
    $this->dbFunctionsObj = $dbFunctionsObj;
    $this->reportFields = $this->dbFunctionsObj->getColumnNames(self::NLP_RESULTS_TBL);
    unset($this->reportFields[0]);  // reportIndex.

    $this->cycle = $this->nlpConfiguration->getCycle();
  }

  public static function create(ContainerInterface $container): NlpReports
  {
    return new static(
      $container->get('nlpservices.configuration'),
      $container->get('database'),
      $container->get('nlpservices.database_functions'),
    );
  }
  
  /**
   * getNlpTypeReports
   *
   * Get all the current election NLP reports for a voter for a specific type of report.
   *
   * @param int $vanid
   * @param string $type
   * @return array
   */
  public function getNlpTypeReports(int $vanid,string $type): array
  {
    try {
      $query = $this->connection->select(self::NLP_RESULTS_TBL, 'v');
      $query->fields('v');
      $query->condition('vanid',$vanid);
      $query->condition('type',$type);
      $query->condition('cycle',$this->cycle);
      $query->orderBy('contactDate', 'DESC');
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('getNlpTypeReports', $e);
      return [];
    }
    $voterReports = [];
    while ($report = $result->fetchAssoc()) {
      $voterReports[] = $report;
    }
    return $voterReports;
  }

  /**
   * getNlpReports
   *
   * Get all the NLP reports for a voter for all known past elections.  Reports for
   * elections more than a decade old are not in the database.
   *
   * @param int $vanid
   * @return array
   */
  public function getNlpReports(int $vanid): array
  {
    try {
      $query = $this->connection->select(self::NLP_RESULTS_TBL, 'v');
      $query->fields('v');
      $query->condition('vanid',$vanid);
      $query->orderBy('contactDate', 'DESC');
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('getNlpReports', $e);
      return [];
    }
    $voterReports = [];
    while ($report = $result->fetchAssoc()) {
      $voterReports[$report['vanid']][] = $report;
    }
    return $voterReports;
  }
  
  /**
   * getCanvassResults
   *
   * Get the most recent canvass results for a voter.  Array keys are:
   *  attempt - the latest attempt to contact the voter.
   *  deceased - the latest report that the voter was reported as deceased.
   *  moved - the latest report that the voter was reported as moved.
   *  postcard - the latest report that a postcard was sent.
   *  pledgeToVote - the latest response to the pledge-to-vote survey question.
   *  hostile - the latest report that the voter was hostile.
   *  note - the latest note entered by the voter.
   *
   *  The value of the array is an array of the contact information.  The array keys are:
   *    vanid - the voter's vanid.
   *    contactDate - the date the report was entered.
   *    contactType - the type of contact.
   *    contactMessage - the message entered by the voter.
   *    text - the text of the report.
   *    reportIndex - the database index of the report.
   '
   *
   * @param int $vanid
   * @return array - array of reports for the voter.  The array is indexed by a report type.
   */
  public function getCanvassResults(int $vanid): array
  {
    $cycle = $this->cycle;
    $pledgeSurveyQuestion = $this->nlpConfiguration->getPledgeSurveyQuestion();
    $pledgeToVoteQid = $pledgeSurveyQuestion['surveyQuestionId'];
    
    try {
      $query = $this->connection->select(self::NLP_RESULTS_TBL, 'v');
      $query->fields('v');
      $query->condition('vanid',$vanid);
      $query->condition('cycle',$cycle);
      $query->orderBy('contactDate', 'DESC');
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('getCanvassResults', $e);
      return [];
    }
    $latestReports = [];
    while ($report = $result->fetchAssoc()) {
      $type = $report['type'];
      $vanid = $report['vanid'];
      $contactDate = $report['contactDate'];
      $contactMessage = (!empty($report['value']))?$report['value']:'';

      $latestContactInfo = [
        'vanid' => $vanid,
        'contactDate' => $contactDate,
        'contactType' => $report['contactType'],
        'contactMessage' => $contactMessage,
      ];
      switch ($type) {
        case 'contact':
        case 'Contact':
          // Get the latest report from the NL for an attempt to contact the voter.
          if (empty($latestReports['attempt'])) {
            $latestReports['attempt'] = $latestContactInfo;
          } elseif ($contactDate > $latestReports['attempt']['contactDate']) {
            $latestReports['attempt'] = $latestContactInfo;
          }
          // The voter was reported as deceased.
          if($contactMessage == 'deceased' || $contactMessage == 'Deceased') {
            $latestReports['deceased'] = $latestContactInfo;
            break;
          }
          // The voter was reported as moved.
          if($contactMessage == 'moved' || $contactMessage == 'Moved') {
            $latestReports['moved'] = $latestContactInfo;
            $latestReports['moved']['address'] = $report['text'];
            break;
          }
          // Get the latest report that a postcard was sent.   (Probably not necessary to check for
          // the date as it is unlikely an NL set two cards.)
          if($report['contactType'] == 'Postcard') {
            if (empty($latestReports['postcard'])) {
              $latestReports['postcard'] = $latestContactInfo;
            } elseif ($contactDate > $latestReports['postcard']['contactDate']) {
              $latestReports['postcard'] = $latestContactInfo;
            }
          }
          break;

        case 'Survey':
          // Get the latest response to the survey question.
          if($report['qid'] == $pledgeToVoteQid) {
            if (empty($latestReports['pledgeToVote'])) {
              $latestReports['pledgeToVote'] = $latestContactInfo;
            } elseif ($contactDate > $latestReports['pledgeToVote']['contactDate']) {
              $latestReports['pledgeToVote'] = $latestContactInfo;
            }
          }
          break;

        case 'Activist':
          // A report that the voter was hostile.
          if($report['text'] == 'NLPHostile' && $contactMessage == 1) {
            $latestReports['hostile'] = $latestContactInfo;
          }
          break;

        case 'Comment':
          // A note was reported, make sure we have the latest note.
          $latestContactInfo['text'] = $report['text'];
          $latestContactInfo['reportIndex'] = $report['reportIndex'];
          if (empty($latestReports['note'])) {
            $latestReports['note'] = $latestContactInfo;
          } elseif ($contactDate > $latestReports['note']['contactDate']) {
            $latestReports['note'] = $latestContactInfo;
          }
          break;
      }
    }
    return $latestReports;
  }
  
  /**
   * getNlsProgress
   *
   * Count the voters on each NL's turfs, the voters with a contact attempt
   * this cycle, and the voters who answered a survey question this cycle,
   * with one query.  A report from anyone counts, not just from the NL.
   *
   * @param array $mcids
   * @return array - keyed by mcid; each value has voterCount, attempts and
   *   contacts.  An NL with no voters is not in the array.
   */
  public function getNlsProgress(array $mcids): array
  {
    if(empty($mcids)) {return [];}
    try {
      $query = $this->connection->select(NlpVoters::VOTER_TURF_TBL, 'g');
      $query->leftJoin(self::NLP_RESULTS_TBL, 'r',
        'r.vanid = g.vanid AND r.cycle = :cycle AND r.type <> :activist',
        [':cycle' => $this->cycle, ':activist' => 'Activist']);
      $query->addField('g', 'mcid');
      $query->addExpression('COUNT(DISTINCT g.vanid)', 'voterCount');
      $query->addExpression('COUNT(DISTINCT r.vanid)', 'attempts');
      $query->addExpression('COUNT(DISTINCT CASE WHEN r.type = :survey THEN r.vanid END)',
        'contacts', [':survey' => self::SURVEY]);
      $query->condition('g.mcid', $mcids, 'IN');
      $query->groupBy('g.mcid');
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('getNlsProgress', $e);
      return [];
    }
    $progress = [];
    while ($row = $result->fetchAssoc()) {
      $progress[$row['mcid']] = [
        'voterCount' => (int) $row['voterCount'],
        'attempts' => (int) $row['attempts'],
        'contacts' => (int) $row['contacts'],
      ];
    }
    return $progress;
  }
  
  /**
   * reportExists
   *
   * Check if a report with the specified contactId already exists.   This function is used
   * to avoid duplicate reports for MiniVAN users.   It's required since MiniVAN users may not
   * be timely with syncing their canvass results.
   *
   * @param string $type
   * @param int $contactId
   * @return bool
   */
  public function reportExists(string $type,int $contactId): bool
  {
    $query = $this->connection->select(self::NLP_RESULTS_TBL, 'r');
    $query->fields('r');
    $query->condition('type',$type);
    $query->condition('contactID',$contactId);
    try {
      $result = $query->execute();
    } catch (Exception $e) {
      nlp_debug_msg('reportExists', $e);
      return FALSE;
    }
    $report = $result->fetchAssoc();
    if(empty($report)) {return FALSE;}
    return TRUE;
  }
  
  /**
   * displayNlReports
   *
   * Convert an array of reports into an array of text suitable for display for a voter.
   *
   * @param array $voterReports
   * @return array
   */
  public function displayNlReports(array $voterReports): array
  {
    $voterReportsDisplay = [];
    $voterReportsDisplay['display'] = '';
    $voterReportsDisplay['displayLines'] = 0;
    if(empty($voterReports)) {return $voterReportsDisplay;}
    foreach ($voterReports as $reports) {
      foreach ($reports as $report) {
        $newReport = $this->formatNlReport($report);
        if($newReport !== '') {
          if (!empty($voterReportsDisplay['display'])) {
            $voterReportsDisplay['display'] .= '<br/>';
          }
          $voterReportsDisplay['display'] .= $newReport;
          $lines = ceil(strlen($newReport)/60);
          $voterReportsDisplay['displayLines'] = $voterReportsDisplay['displayLines'] + $lines;
        }
      }
    }
    return $voterReportsDisplay;
  }

  /**
   * formatNlReport
   *
   * The line the historical voter contacts show for one report: the date, the
   * contact type, what was reported and, when both names are known, the NL who
   * made it.
   *
   * @param array $report - a row of the results table.
   * @return string - '' for a report the historical contacts don't show.
   */
  public function formatNlReport(array $report): string
  {
    if(empty($report['type'])) {return '';}
    $reportDisplay = '';
    switch (strtolower($report['type'])) {
      case 'contact':
        $reportDisplay = $report['value'].' '.$report['text'];
        break;
      case 'comment':
        $reportDisplay = $report['text'];
        break;
      case 'survey':
        $reportDisplay = $report['text'].': '.$report['value'];
        break;
      case 'activist':
        $activistCodeName = $report['text'];
        $activistCodeValue = $report['value'];
        $activistDisplay = ($activistCodeValue)?'Yes':'No';
        $reportDisplay = $activistCodeName.': '.$activistDisplay;
        break;
      case 'change':
        // New phone numbers and email, bad numbers, opt outs, lawn signs and
        // rides.  A bad number report keeps the phone type (cellPhone or
        // homePhone) in the text and the number in the value.
        $text = (string)($report['text'] ?? '');
        $value = rtrim((string)($report['value'] ?? ''));
        $reportDisplay = in_array($text, ['cellPhone', 'homePhone'], TRUE) ? $value : trim($value.' '.$text);
        break;
    }
    if(empty($reportDisplay)) {return '';}
    $line = $report['contactDate'].'['.$report['contactType'].'] '.$reportDisplay;
    // The NL who made the report, only when both names are known
    // (NlpDataEntryVoters::addNlNames() fills in names missing from older reports).
    $nickname = trim((string)($report['nickname'] ?? ''));
    $lastName = trim((string)($report['lastName'] ?? ''));
    if ($nickname !== '' && $lastName !== '') {
      $line .= ' (By '.Html::escape($nickname.' '.$lastName).')';
    }
    return $line;
  }

  /**
   * canEditReport
   *
   * Whether the data entry page lets the user change or delete a report.  An
   * NL may change only their own reports from the current election cycle.  A
   * coordinator or admin impersonating the NL may change any report.
   *
   * @param array $report - a row of the results table.
   * @param int $mcid - the NL whose data entry page this is.
   * @param bool $impersonating - a coordinator or admin is acting as the NL.
   * @return bool
   */
  public function canEditReport(array $report, int $mcid, bool $impersonating): bool
  {
    if ($impersonating) {return TRUE;}
    return $mcid > 0
      && (int)($report['mcid'] ?? 0) === $mcid
      && (string)($report['cycle'] ?? '') === (string)$this->cycle;
  }

  /**
   * isTextEditable
   *
   * Whether a report's text can be changed, to correct typing: only a note or
   * a new phone number or email the NL typed.  Every other report can only be
   * deleted.
   *
   * @param array $report - a row of the results table.
   * @return bool
   */
  public function isTextEditable(array $report): bool
  {
    $type = strtolower((string)($report['type'] ?? ''));
    if ($type === 'comment') {return TRUE;}
    return $type === 'change' && $this->typedChange($report) !== '';
  }

  /**
   * typedChange
   *
   * For a report of a new phone number or email, which of them it is.
   *
   * @param array $report - a row of the results table.
   * @return string - 'cellPhone', 'homePhone' or 'email', or '' for any other report.
   */
  public function typedChange(array $report): string
  {
    if (strtolower((string)($report['type'] ?? '')) !== 'change') {return '';}
    return match (strtolower(trim((string)($report['value'] ?? '')))) {
      'new cell number' => 'cellPhone',
      'new home number' => 'homePhone',
      'new email' => 'email',
      default => '',
    };
  }
  
  /**
   * updateNlName
   *
   * Fill in the NL's name on this NL's reports that are missing the first
   * name (nickname) or the last name. Reports that already have both are
   * left alone.
   *
   * @param int $mcid - the vanId in MyCampaign of the NL.
   * @param string $nickname
   * @param string $lastName
   * @return void
   */
  public function updateNlName(int $mcid, string $nickname, string $lastName): void
  {
    $this->updateReportsMissingNlName($mcid, [
      // The columns are varchar(64).
      'nickname' => mb_substr($nickname, 0, 64),
      'lastName' => mb_substr($lastName, 0, 64),
    ]);
  }

  /**
   * markNlNameNotFound
   *
   * Mark this NL's reports that are missing the first name (nickname) or the
   * last name, after neither the nls table nor MyCampaign had both, so the
   * names aren't searched for again.
   *
   * @param int $mcid - the vanId in MyCampaign of the NL.
   * @return void
   */
  public function markNlNameNotFound(int $mcid): void
  {
    $this->updateReportsMissingNlName($mcid, ['nlNameNotFound' => 1]);
  }

  /**
   * Set fields on an NL's reports that are missing the nickname or last name.
   */
  private function updateReportsMissingNlName(int $mcid, array $fields): void
  {
    try {
      $update = $this->connection->update(self::NLP_RESULTS_TBL);
      $missingName = $update->orConditionGroup()
        ->isNull('nickname')
        ->condition('nickname', '')
        ->isNull('lastName')
        ->condition('lastName', '');
      $update
        ->fields($fields)
        ->condition('mcid', $mcid)
        ->condition($missingName)
        ->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('updateReportsMissingNlName', $e);
    }
  }

  /**
   * isDuplicateReport
   *
   * Whether the NL already saved this same report for this voter with this
   * same contact date: the same type, value and text.  Volunteers often
   * report the same attempt again when they don't see their first report,
   * so the data entry page skips the copy.  A report on another day is a new
   * attempt, not a duplicate.
   *
   * @param array $report - the report about to be saved: vanid, mcid,
   *   contactDate, type, value, text and, optionally, cycle.
   * @return bool
   */
  public function isDuplicateReport(array $report): bool
  {
    try {
      $query = $this->connection->select(self::NLP_RESULTS_TBL, 'r');
      $query->addField('r', 'reportIndex');
      $query->condition('vanid', $report['vanid']);
      $query->condition('mcid', $report['mcid']);
      $query->condition('cycle', !empty($report['cycle']) ? $report['cycle'] : $this->cycle);
      $query->condition('contactDate', $report['contactDate']);
      $query->condition('type', $report['type']);
      $query->condition('value', (string)($report['value'] ?? ''));
      $text = (string)($report['text'] ?? '');
      if ($text === '') {
        $query->condition($query->orConditionGroup()->isNull('text')->condition('text', ''));
      } else {
        $query->condition('text', $text);
      }
      $count = $query->countQuery()->execute()->fetchField();
    }
    catch (Exception $e) {
      nlp_debug_msg('isDuplicateReport', $e);
      return FALSE;
    }
    return $count > 0;
  }

  /**
   * getNlpReport
   *
   * Get a voter contact report from the result table given the index.
   *
   * @param int $reportIndex
   * @return array
   */
  public function getNlpReport(int $reportIndex): array
  {
    try {
      $query = $this->connection->select(self::NLP_RESULTS_TBL, 'v');
      $query->fields('v');
      $query->condition('reportIndex',$reportIndex);
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('getNlpReport', $e);
      return [];
    }
    $report = $result->fetchAssoc();
    if(empty($report)) return [];
    return $report;
  }
  
  /**
   * setNlReport
   *
   * Insert a voter contact report into the result table.
   *
   * @param array $canvassResult
   * @return int
   */
  public function setNlReport(array $canvassResult): int
  {
    // Insert the reported information into the result table.
    if(empty($canvassResult['contactId'])) {
      $canvassResult['contactId'] = 0;
    }
    
    if(empty($canvassResult['cycle'])) {
      $canvassResult['cycle'] = $this->cycle;
    }

    // VoteBuilder only records the date, so keep the time the report was saved.
    if(empty($canvassResult['reportTime'])) {
      $canvassResult['reportTime'] = time();
    }

    $fields = [];
    foreach ($this->reportFields as $field)  {
      if(key_exists($field,$canvassResult)) {
        $fields[$field] = $canvassResult[$field];
      }
    }
    
    try {
      $reportIndex = $this->connection->insert(self::NLP_RESULTS_TBL)
        ->fields($fields)
        ->execute();
    } catch (Exception $e) {
      nlp_debug_msg('setNlReport', $e);
      return 0;
    }
    return $reportIndex;
  }
  
  /**
   * updateComment
   *
   * Update the comment for a voter.
   *
   * @param array $canvassResult
   * @return void
   */
  public function updateComment(array $canvassResult): void
  {
    try {
      $this->connection->update(self::NLP_RESULTS_TBL)
        ->fields([
          'text' => $canvassResult['text'],
        ])
        ->condition('reportIndex',$canvassResult['reportIndex'])
        ->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('updateComment', $e);
      return;
    }
  }
  
  /**
   * getComment
   *
   * Get the most recent comment entered by this NL for a voter.  There should be only one, and it can be
   * edited and replaced by the NL.  However, if a comment is entered via MiniVAN, that one
   * takes precedence and becomes the only one that can be edited.
   *
   * @param array $req
   * @return array
   */
  public function getComment(array $req): array
  {
    try {
      $query = $this->connection->select(self::NLP_RESULTS_TBL, 'v');
      $query->addField('v','text');
      $query->addField('v','reportIndex');
      $query->condition('cycle',$this->cycle);
      $query->condition('mcid',$req['mcid']);
      $query->condition('vanid',$req['vanid']);
      $query->condition('type','Comment');
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('getComment', $e);
      return [];
    }
    $newestComment = ['reportIndex'=>NULL,'text'=>'', ];
    while ($comment = $result->fetchAssoc()) {
      if($comment['reportIndex'] >= $newestComment['reportIndex']) {
        $newestComment = $comment;
      }
    }
    return ['reportIndex'=>$newestComment['reportIndex'],'text'=>$newestComment['text']];
  }
  
  /**
   * getNlpAcReport
   *
   * Get the most recent report for an activist code.  This is a generic request, and the only
   * activist code in use for a voter is NLP Hostile.
   *
   * @param int $vanId
   * @return array
   */
  public function getNlpAcReport(int $vanId): array
  {
    try {
      $query = $this->connection->select(self::NLP_RESULTS_TBL, 'v');
      $query->fields('v');
      $query->condition('vanid',$vanId);
      $query->condition('type','Activist');
      $query->orderBy('contactDate', 'DESC');
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('getNlpAcReport', $e);
      return [];
    }
    $report = $result->fetchAssoc();
    if(!$report) {return [];}
    $acName = $report['text'];
    $voterReport[$acName] = $report;
    return $voterReport;
  }
  
  /**
   * getAcReportIndex
   *
   * Get the report record for a specific activist code.  While this is
   * a generic request, the only activist code in use for a voter is NLP Hostile.
   *
   * @param int $vanid
   * @param string $activistCodeName
   * @return int - database index for the record with the AC report.
   */
  public function getAcReportIndex(int $vanid,string $activistCodeName): int
  {
    $cycle = $this->cycle;
    try {
      $query = $this->connection->select(self::NLP_RESULTS_TBL, 'r');
      $query->addField('r','reportIndex');
      $query->condition('vanid',$vanid);
      $query->condition('cycle',$cycle);
      $query->condition('type','Activist');
      $query->condition('text',$activistCodeName);
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('getAcReportIndex', $e);
      return 0;
    }
    $report = $result->fetchAssoc();
    if(!$report) {return 0;}
    return $report['reportIndex'];
  }
  
  /**
   * getReport
   *
   * Return the most recent report that meets the criteria for this voter.
   *
   * The request criteria is either a specific database record by contactId or
   * a type and value which targets a specific type of contact.  Also, the election
   * cycle can be specified so only the current election is referenced.
   *
   * @param array $request
   * @param bool $newest - If TRUE, return the most recent report.  If FALSE, return the oldest report.
   * @return array - The most recent report for this voter.
   */
  public function getReport(array $request, bool $newest=true): array
  {
    // Get the request reports for this voter.
    try {
      $query = $this->connection->select(self::NLP_RESULTS_TBL, 'v');
      $query->fields('v');
      $query->condition('vanid',$request['vanid']);
      if(!empty($request['contactId'])) {
        $query->condition('contactID',$request['contactId']);
      } else {
        $query->condition('type',$request['type']);
        $query->condition('value',$request['value']);
      }
      if(!empty($request['cycle'])) {
        $query->condition('cycle',$request['cycle']);
      }
      $query->orderBy('reportIndex');
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('getReport', $e);
      return [];
    }
    // Now find the newest report (or all reports if asked).
    $report = [];
    $reportIndex = 0;
    while ($dbReport = $result->fetchAssoc()) {
      if($dbReport['reportIndex'] > $reportIndex) {
        $reportIndex = $dbReport['reportIndex'];
        if($newest) {
          $report = $dbReport;
        } else {
          $report[] = $dbReport;
        }
      }
    }
    return $report;
  }
  
  /**
   * mergeReport
   *
   * Update one or more fields in a canvass report.
   *
   * @param array $canvassResult
   * @noinspection PhpUnused
   * Used in NlpMinivan
   */
  public function mergeReport(array $canvassResult): void
  {
    $reportIndex = $canvassResult['reportIndex'];
    $fields = [];
    foreach ($this->reportFields as $field)  {
      if(key_exists($field,$canvassResult)) {
        $fields[$field] = $canvassResult[$field];
      }
    }
    try {
      $this->connection->merge(self::NLP_RESULTS_TBL)
        ->keys(['reportIndex' => $reportIndex])
        ->fields($fields)
        ->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('mergeReport', $e);
      return;
    }
  }
  
  /**
   * contactAttempt
   *
   * Return canvass results for this voter.
   *
   * @param int $vanid
   * @return array - Array of canvass results for this voter.  Array keys are:
   * 'attempt' - boolean indicating if at least one attempt was made to contact the voter.
   * 'survey' - boolean indicating if the voter has responded to the pledge-to-vote survey.
   */
  public function contactAttempt(int $vanid): array
  {
    $canvassResult = [
      'attempt'=> FALSE,
      'survey' => FALSE,
    ];
    try {
      $query = $this->connection->select(self::NLP_RESULTS_TBL, 'r');
      $query->fields('r');
      $query->condition('cycle',$this->cycle);
      $query->condition('vanid',$vanid);
      $orGroup1 = $query->orConditionGroup()
        ->condition('type', self::SURVEY)
        ->condition('type', self::CONTACT);
      $query->condition($orGroup1);
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('contactAttempt', $e);
      return $canvassResult;
    }
    while ($report = $result->fetchAssoc()) {
      $canvassResult['attempt'] = TRUE;
      if($report['type'] == 'Survey') {
        $canvassResult['survey'] = TRUE;
      }
    }
    return $canvassResult;
  }
  
  /**
   * voterSentPostcard
   *
   * Check if the voter has been sent a postcard by the NL.
   *
   * @param int $vanid
   * @return bool
   */
  public function voterSentPostcard(int $vanid): bool
  {
    try {
      $query = $this->connection->select(self::NLP_RESULTS_TBL, 'r');
      $query->addField('r','vanid');
      $query->condition('vanid',$vanid);
      $query->condition('cycle',$this->cycle);
      $query->condition('type',self::CONTACT);
      $orGroup = $query->orConditionGroup()
        ->condition('value',self::POSTCARD)
        ->condition('value','Mailed');
      $query->condition($orGroup);
      $contactCount = $query->countQuery()->execute()->fetchField();
    }
    catch (Exception $e) {
      nlp_debug_msg('voterSentPostcard', $e);
      return FALSE;
    }
    return $contactCount>0;
  }
  
  /**
   * getCommitteeReportCounts
   *
   * Get the count of attempted contacts and count of voters that responded to the
   * pledge to vote survey question for each NL in the committee in the current election.
   * The count is for NLs that have made at least one report of a voter contact attempt.
   *
   * @param string $committee
   * @return array - array of counts for each NL in the committee, indexed by mcid. The keys are
   * 'attempts' and 'contacts'.
   *
   */
  public function getCommitteeReportCounts(string $committee): array
  {
    try {
      $query = $this->connection->select(self::NLP_RESULTS_TBL, 'r');
      $query->fields('r');
      $query->condition('committee',$committee);
      $query->condition('cycle',$this->cycle);
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('getCommitteeReportCounts', $e);
      return [];
    }
    $voterStatus = [];
    while ($report = $result->fetchAssoc()) {
      $vanid = $report['vanid'];
      $voterStatus[$vanid]['mcid'] = $report['mcid'];
      $voterStatus[$vanid]['attempt'] = TRUE;
      if($report['type']==self::SURVEY) {
        $voterStatus[$vanid]['survey'] = TRUE;
      }
    }
    $counts = [];
    foreach ($voterStatus as $status) {
      $mcid = $status['mcid'];
      if(empty($counts[$mcid]['attempts'])) {
        $counts[$mcid]['attempts'] = 1;
        $counts[$mcid]['contacts'] = 0;
      } else {
        $counts[$mcid]['attempts']++;
      }
      if(!empty($status['survey'])) {
        $counts[$mcid]['contacts']++;
      }
    }
    return $counts;
  }
  
  /**
   * getReportCount
   *
   * Get the number of reports in the database for a given election cycle.
   *
   * @param string $cycle
   * @return int
   */
  public function getReportCount(string $cycle=''): int
  {
    try {
      $query = $this->connection->select(self::NLP_RESULTS_TBL, 'r');
      if(!empty($cycle)) {
        $query->condition('cycle',$cycle);
      }
      $numRows = $query->countQuery()->execute()->fetchField();
    }
    catch (Exception $e) {
      nlp_debug_msg('getReportCount', $e);
      return 0;
    }
    return $numRows;
  }
  
  /**
   * selectAllReports
   *
   * Select a batch of report records from the database, in reportIndex order.
   *
   * The page starts after the last reportIndex already read rather than at a
   * row offset: MySQL reads and throws away every row before an offset, so
   * offset pages get slower the further into the table they are.
   *
   * @param int $afterIndex - The last reportIndex already read; 0 for the first page.
   * @param string $cycle - The election cycle to get reports for.
   * @param int $limit - The most records to return.
   * @return Database\StatementInterface|null - A query result for later access.
   * @noinspection PhpUnused
   * Used in ExportVoterContactReportsBatch
   */
  public function selectAllReports(int $afterIndex,string $cycle,int $limit=self::BATCH_LIMIT): ?Database\StatementInterface
  {
    try {
      $query = $this->connection->select(self::NLP_RESULTS_TBL, 'r');
      $query->fields('r');
      if(!empty($cycle)) {
        $query->condition('cycle',$cycle);
      }
      $query->condition('reportIndex', $afterIndex, '>');
      $query->orderBy('reportIndex');
      $query->range(0, $limit);
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('selectAllReports', $e);
      return NULL;
    }
    return $result;
  }
  
  /**
   * prepareExportRecord
   *
   * Convert a historical voter contact record to the fields currently used in the
   * report database.
   *
   * @param array $resultArray - An array of the fields from the historical voter contact record.
   * @return array - An array of the fields currently used in the report database.
   * @noinspection PhpUnused
   * Used in ExportVoterContactReportsBatch
   */
  public function prepareExportRecord(array $resultArray): array
  {
    $record = [];
    foreach ($resultArray as $key=>$recordField) {
      switch ($key) {
        case 'text':
          if(!empty($recordField)) {
            $record[$key] = str_replace("\r\n", "<br>", $recordField);
          } else {
            $record[$key] = '';
          }
          break;
        default:
          $record[$key] = $recordField;
          break;
      }
    }
    return $record;
  }
  
  /**
   * emptyNlTable
   *
   * This function will empty the table of historical voter contacts made by NLP volunteers.
   *
   * @return void
   */
  public function emptyNlTable(): void
  {
    try {
      $this->connection->truncate(self::NLP_RESULTS_TBL)->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('emptyNlTable', $e);
    }
  }
  
  /**
   * getKnownCycles
   *
   * Get the cycle names of all the known elections where NLP was active.
   *
   * @return array - An array of cycle names.
   */
  public function getKnownCycles(): array
  {
    try {
      $query = $this->connection->select(self::NLP_RESULTS_TBL, 'v');
      $query->addField('v','cycle');
      $query->distinct();
      $query->orderBy('cycle');
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('getKnownCycles', $e);
      return [];
    }
    $cycles = [];
    while ($dbReport = $result->fetchAssoc()) {
      $cycles[] = $dbReport['cycle'];
    }
    return $cycles;
  }
  
  /**
   * insertNlBatch
   *
   * Insert a batch of reports into the database.
   *
   * @return void
   * @noinspection PhpUnused
   * Used in ImportReportsBatch
   */
  private function insertNlBatch(): void
  {
    $transaction = $this->connection->startTransaction();
    try {
      $query = $this->connection->insert(self::NLP_RESULTS_TBL)
        ->fields($this->reportFields);
      foreach ($this->records as $record) {
        $query->values($record);
      }
      $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('insertNlBatch', $e);
    }
    unset($transaction);
  }
  
  /**
   * insertNlReports
   *
   * Add a record to a batch of reports.  If the batch is full, insert the batch of records
   * to the database.  Used to restore the history of voter contacts, which can take a very long
   * time.
   *
   * Returns TRUE if the batch was submitted, FALSE if it was not.
   *
   * @param array $report
   * @return bool - The record was the last in the batch, and it was submitted to the database.
   * @noinspection PhpUnused
   * Used in ImportReportsBatch
   */
  public function insertNlReports(array $report): bool
  {
    $record = [];
    foreach ($this->reportFields as $key) {
      if(!empty($report[$key]) && $report[$key]!='NULL') {
        $record[$key] = $report[$key];
      } else {
        $record[$key] = NULL;
      }
    }
    $batchSubmit = FALSE;
    $this->records[$this->sqlCnt++] = $record;
    
    if ($this->sqlCnt == self::MULTI_INSERT) {
      $this->sqlCnt = 0;
      $this->batchCnt++;
      $this->insertNlBatch();
      $this->records = [];
      if($this->batchCnt==self::BATCH) {
        $this->batchCnt=0;
        $batchSubmit = TRUE;
      }
    }
    return $batchSubmit;
  }
  
  /**
   * flushNlReports
   *
   * The restoration of the voter contact history is complete.  If there are any records left
   * in the batch, insert them to the database.
   *
   * @return void
   * @noinspection PhpUnused
   * Used in ImportReportsBatch
   */
  public function flushNlReports(): void
  {
    if(empty($this->records)) {return;}
    $this->insertNlBatch();
    $this->records = [];
  }
  
  /**
   * getReportsById
   *
   * Return an array of database indexes for all voter contacts made by this NL.
   * @param int $mcid - the vanId in MyCampaign of the NL.
   * @return array
   */
  public function getReportsById(int $mcid): array
  {
    // Get the report indexes for this NL.
    try {
      $query = $this->connection->select(self::NLP_RESULTS_TBL, 'v');
      $query->addField('v','reportIndex');
      $query->condition('mcid',$mcid);
      $result = $query->execute();
    }
    catch (Exception $e) {
      nlp_debug_msg('getReportsById', $e);
      return [];
    }
    $reports = [];
    while ($dbReport = $result->fetchAssoc()) {
      $reportIndex = $dbReport['reportIndex'];
      $reports[$reportIndex] = $reportIndex;
    }
    return $reports;
  }
  
  /**
   * deleteReport
   *
   * Delete a report from the database.
   *
   * @param int $reportIndex
   * @return void
   * @noinspection PhpUnused
   * Used in CancelMovedReport
   */
  public function deleteReport(int $reportIndex): void
  {
    try {
      $this->connection->delete(self::NLP_RESULTS_TBL)
        ->condition('reportIndex', $reportIndex)
        ->execute();
    } catch (Exception $e) {
      nlp_debug_msg('deleteReport', $e);
    }
  }
  
}
