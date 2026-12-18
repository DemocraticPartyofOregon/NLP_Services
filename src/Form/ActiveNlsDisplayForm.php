<?php

namespace Drupal\nlpservices\Form;

use Drupal;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Drupal\nlpservices\NlpReports;
use Drupal\nlpservices\NlpNls;
use Drupal\nlpservices\NlpTurfs;
use Drupal\nlpservices\NlpSearchBar;
use Drupal\nlpservices\NlpNlsListDisplay;
use Drupal\nlpservices\NlpAwards;
use Drupal\nlpservices\NlpSessionData;
use Drupal\nlpservices\ApiSurveyQuestion;
use Drupal\nlpservices\ApiActivistCodes;

/**
 * @noinspection PhpUnused
 */
class ActiveNlsDisplayForm extends FormBase
{
  protected NlpReports $reportsObj;
  protected NlpNls $nlsObj;
  protected NlpTurfs $turfsObj;
  protected NlpNlsListDisplay $nlsListDisplayObj;
  protected NlpSearchBar $searchBarObj;
  protected NlpAwards $awardsObj;
  protected NlpSessionData $sessionDataObj;
  protected ApiSurveyQuestion $apiSurveyQuestionObj;
  protected ApiActivistCodes $apiActivistCodesObj;
  public function __construct(NlpReports $reportsObj, NlpNls $nlsObj, NlpTurfs $turfsObj,
                              NlpSearchBar $searchBarObj, NlpNlsListDisplay $nlsListDisplayObj,
                              NlpAwards $awardsObj, NlpSessionData $sessionDataObj,
                              ApiSurveyQuestion $apiSurveyQuestionObj, ApiActivistCodes $apiActivistCodesObj,
                              RequestStack $requestStack) {
    $this->reportsObj = $reportsObj;
    $this->nlsObj = $nlsObj;
    $this->turfsObj = $turfsObj;
    $this->searchBarObj = $searchBarObj;
    $this->nlsListDisplayObj = $nlsListDisplayObj;
    $this->awardsObj = $awardsObj;
    $this->sessionDataObj = $sessionDataObj;
    $this->apiSurveyQuestionObj = $apiSurveyQuestionObj;
    $this->apiActivistCodesObj = $apiActivistCodesObj;
    $this->requestStack = $requestStack;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): ActiveNlsDisplayForm
  {
    return new static(
      $container->get('nlpservices.reports'),
      $container->get('nlpservices.nls'),
      $container->get('nlpservices.turfs'),
      $container->get('nlpservices.search_bar'),
      $container->get('nlpservices.nls_list_display'),
      $container->get('nlpservices.awards'),
      $container->get('nlpservices.session_data'),
      $container->get('nlpservices.survey_question'),
      $container->get('nlpservices.activist_codes'),
      $container->get('request_stack'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string
  {
    return 'nlpservices_active_nls_display_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array
  {
    if(empty($form_state->get('page'))) {
      $form_state->set('page','data_entry');

      $committee = $this->sessionDataObj->getCommittee();
      $form_state->set('committee',$committee);

      $allNlRecords = $this->nlsObj->getNls($committee, 'All');
      $nlCount = count($allNlRecords);

      $hdOptions = $this->nlsObj->getHdList($committee);
      if($nlCount<$this->nlsObj::NLS_ALL_MAX ) {
        array_unshift($hdOptions , 'All');
      }
      // A legislative district (North Dakota) is narrowed by county instead of by HD.
      $hdOptions = $this->sessionDataObj->limitHdOptions($hdOptions);
      $form_state->set('hdOptions',$hdOptions);
      $this->sessionDataObj->setNewDistricts($hdOptions);
    }

    $committee = $form_state->get('committee');
    if(empty($committee)) {
      $messenger = Drupal::messenger();
      $messenger->addWarning(t('The committee is not specified. Use the "Manage Committee" tab to select a committee.'));
      return [];
    }
    $page = $form_state->get('page');
    $form = [];
    // Select the HD to display.
    if ($page == 'data_entry') {
      $hdOptions = $this->sessionDataObj->getHdOptions();
      $currentHdIndex = $this->sessionDataObj->getSavedHdIndex();
      $currentHd = $this->sessionDataObj->getSavedHd();

      // On a site organized by legislative district (North Dakota), lists are narrowed by county.
      $counties = $this->sessionDataObj->isOrganizedByLd() ? $this->nlsObj->getCountyList($committee, $currentHd) : [];
      [$countyOptions, $currentCountyIndex] = $this->sessionDataObj->setNewCounties($counties);
      $currentCounty = $this->sessionDataObj->getSavedCounty();

      // Build the precinct list for the selected HD (0 means all precincts) and county.
      $rawPctList = $this->nlsObj->getPctList($committee, $currentHd, $currentCounty);
      $pctOptions = array_merge(['All'], $rawPctList);
      $this->sessionDataObj->setNewDistricts($hdOptions, $pctOptions);
      $currentPctIndex = $this->sessionDataObj->getSavedPrecinctIndex();

      // Wrap the search bar and a right-aligned Save Changes button in a
      // position:relative container so the button can be pinned to the right
      // edge of the full-width table using position:absolute.
      $form['options_row'] = [
        '#type'       => 'container',
        '#attributes' => ['style' => ['position:relative;']],
      ];
      $form['options_row']['options_display'] = $this->searchBarObj->searchBar($hdOptions, $currentHdIndex, $pctOptions, $currentPctIndex,
        $countyOptions, $currentCountyIndex);
      $form['options_row']['save-top'] = [
        '#type'       => 'submit',
        '#value'      => t('Save Changes'),
        '#name'       => 'save_changes',
        // unsaved-changes.js adds is-changed after an edit, which turns it light blue.
        '#attributes' => [
          'class' => ['nlp-save-top'],
          'style' => 'position:absolute; right:0; top:50%; transform:translateY(-50%);',
        ],
      ];

      // Fetch the list of NL names and contact information.
      $needle = $form_state->get('search-needle');
      if(!empty($needle)) {
        $form_state->set('search-needle', NULL);
        $nlRecords = $this->nlsObj->searchNls($needle,$committee);
      } else {
        $currentPct = $this->sessionDataObj->getSavedPct();
        $nlRecords = $this->nlsObj->getNls($committee, $currentHd, $currentPct, $currentCounty);
      }
      if(!empty($nlRecords)) {
        // Load the progress and award records for all the NLs up front; one
        // query per NL made a large committee's page slow enough to be cut off.
        $nlKeys = array_keys($nlRecords);
        $progress = $this->reportsObj->getNlsProgress($nlKeys);
        $doorCounts = $this->turfsObj->getDoorCounts($nlKeys);
        $awardRecords = $this->awardsObj->getAwards($nlKeys);
        foreach ($nlKeys as $mcid) {
          $nlRecords[$mcid]['progress'] = $this->getProgress($mcid, $progress, $doorCounts);
          $nlStatus = $nlRecords[$mcid]['status'];
          $statusNote = $nlStatus['notes'];
          $awardRecord = $awardRecords[$mcid];
          $participationNote = $awardRecord['notes'];
          if($statusNote != $participationNote) {
            if(empty($participationNote)) {
              $awardRecord['notes'] = $statusNote;
              $this->awardsObj->mergeAward($awardRecord);
            } else {
              $nlStatus['notes'] = $participationNote;
              $nlRecords[$mcid]['status']['notes'] = $participationNote;
              $this->nlsObj->setNlsStatus($nlStatus);
            }
          }

          $contactMethod = $nlStatus['contact'];
          $preferredContactMethod = (!empty($awardRecord['preferredContactMethod']))?
            $awardRecord['preferredContactMethod']:'canvass';
          if($contactMethod != $preferredContactMethod) {
            if(empty($preferredContactMethod)) {
              $awardRecord['preferredContactMethod'] = $contactMethod;
              $this->awardsObj->mergeAward($awardRecord);
            } else {
              $nlStatus['contact'] = $preferredContactMethod;
              $nlRecords[$mcid]['status']['contact'] = $preferredContactMethod;
              $this->nlsObj->setNlsStatus($nlStatus);
            }
          }

          $nlRecords[$mcid]['nlParticipationDisplay'] = $this->awardsObj->participationDisplay($awardRecord);
        }
      }
      $nlsTable = $this->nlsListDisplayObj->createTableArray($nlRecords);

      // Record the original field values so submitForm can skip unchanged cells.
      $originalValues = [];
      foreach ($nlsTable as $mcid => $row) {
        $orig = [];
        if (isset($row['notes'])) {
          $orig["notes-$mcid"] = $row['notes']['text'];
        }
        if (isset($row['nl'])) {
          $orig["nl-$mcid"] = $row['nl']['default'];
        }
        if (isset($row['tc'])) {
          $orig["tc-$mcid"] = ($row['tc']['default'] == 1) ? "cb_turfCut_$mcid" : '';
        }
        if (isset($row['td'])) {
          $orig["td-$mcid"] = ($row['td']['default'] == 1) ? "cb_turfDelivered_$mcid" : '';
        }
        if (isset($row['co'])) {
          $orig["co-$mcid"] = $row['co']['default'];
        }
        $originalValues[$mcid] = $orig;
      }
      $form_state->set('original_values', $originalValues);

      $request = $this->requestStack->getCurrentRequest();
      $sort = $request->query->get('sort', '');
      if(!empty($sort)) {
        $order = $request->query->get('order', '');
        $this->nlsListDisplayObj->sortNlsTable($nlsTable,$sort,$order);
      }

      $form['nlsForm'] = [
        '#prefix' => '<div id="nlsFormDiv">',
        '#suffix' => '</div>',
        '#type' => 'fieldset',
        '#attributes' => [
          'style' => ['background-image:none;border:0px;padding:0px;margin:0px;background-color:rgb(255,255,255);'],
        ],
      ];

      // Build the table of NLs names and status.
      $form['nlsForm']['nls_table'] = $this->nlsListDisplayObj->buildNlsTable($nlsTable);

      // A right-aligned Save Changes bar at the end of the form that sticks to the
      // bottom of the window while the list scrolls but stays within the form (it
      // never covers the footer). It stays hidden until unsaved-changes.js sees an
      // edit, so it doesn't clutter a page that has nothing to save.
      $form['save-floating'] = [
        '#type'       => 'container',
        '#attributes' => ['class' => ['nlp-floating-save']],
        'save' => [
          '#type'  => 'submit',
          '#value' => t('Save Changes'),
          '#name'  => 'save_changes',
        ],
      ];

    }
    $form['#attached']['library'][] = 'nlpservices/nlp-table';
    $form['#attached']['library'][] = 'nlpservices/search-boxes';
    $form['#attached']['library'][] = 'nlpservices/hint-note';
    $form['#attached']['library'][] = 'nlpservices/unsaved-changes';
    $form['#attributes']['class'][] = 'js-form-changed';
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void
  {
    // Saving is handled in submitForm; nothing to validate here.
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void
  {
    $form_state->setRebuild();
    $triggeringElement = $form_state->getTriggeringElement();
    $elementClicked = $triggeringElement['#name'];

    if ($elementClicked == 'search_submit') {
      $needle = $form_state->getValue('search-needle');
      $form_state->set('search-needle', $needle);
      return;
    }

    if ($elementClicked == 'save_changes') {
      $committee = $form_state->get('committee');
      $contacts = $form_state->getValue('contacts');
      $originalValues = $form_state->get('original_values') ?? [];
      if (!empty($contacts)) {
        foreach ($contacts as $mcid => $columns) {
          $originals = $originalValues[$mcid] ?? [];
          // phpcs:ignore -- loose == intentional: int/string mismatch from form API
          // Browsers send textarea line breaks as \r\n; the original has \n.
          $changed = array_filter($columns, fn($v, $k) => !isset($originals[$k])
            || (is_string($v) ? str_replace("\r\n", "\n", $v) : $v) != $originals[$k], ARRAY_FILTER_USE_BOTH);
          if (!empty($changed)) {
            $this->saveNlRow($mcid, $committee, $changed);
          }
        }
      }
      Drupal::messenger()->addStatus(t('Changes saved.'));
    }
  }

  /** * * * * * * * * * * * * * * * * * * * * * * * * * * * * * *
   * saveNlRow
   *
   * Save all editable column values for a single NL row.
   * Called from submitForm when the user clicks "Save Changes".
   *
   * @param int $mcid
   * @param string $committee
   * @param array $columns  Keyed by "{column}-{mcid}", values are form element values.
   */
  private function saveNlRow(int $mcid, string $committee, array $columns): void
  {
    $status = $this->nlsObj->getNlsStatus($mcid, $committee);
    foreach ($columns as $columnKey => $value) {
      $column = explode('-', $columnKey)[0];
      switch ($column) {
        case 'td':
          if ($value) {
            $this->turfsObj->setAllTurfsDelivered($mcid, $committee);
          }
          $status['turfDelivered'] = $value ? 'Y' : '';
          break;
        case 'tc':
          $status['turfCut'] = $value ? 'Y' : '';
          break;
        case 'notes':
          $status['notes'] = NlpNls::encodeNote($value);
          $awardRecord = $this->awardsObj->getAward($mcid);
          $awardRecord['notes'] = $status['notes'];
          $this->awardsObj->mergeAward($awardRecord);
          break;
        case 'co':
          $contactList = $this->nlsObj->contactList;
          $status['contact'] = $contactList[$value];
          $awardRecord = $this->awardsObj->getAward($mcid);
          $awardRecord['preferredContactMethod'] = $contactList[$value];
          $this->awardsObj->mergeAward($awardRecord);
          break;
        case 'nl':
          $askList = $this->nlsObj->askList;
          $nlProgress = $askList[$value];
          $this->processAsk($mcid, $nlProgress);
          // processAsk saves asked via its own setNlsStatus; keep local copy in sync
          $status['asked'] = $nlProgress;
          break;
      }
    }
    $this->nlsObj->setNlsStatus($status);
  }

  /** * * * * * * * * * * * * * * * * * * * * * * * * * * * * * *
   * processAsk
   *
   * @param int $mcid
   * @param string $askStatus
   * @return void
   */
  function processAsk(int $mcid, string $askStatus): void
  {
    $currentStatus = $this->nlsObj->getNlsStatus($mcid);
    $status = $currentStatus;
    $status['asked'] = $askStatus;
    $this->nlsObj->setNlsStatus($status);
    $this->awardsObj->nlParticipation($mcid,$askStatus);
    // NLPDropoutAC is a MyCampaign activist code, and MyCampaign records
    // belong to a specific committee rather than the State Committee.
    $committee = $this->sessionDataObj->getCommittee();
    $request = [
      'vanid' => $mcid,
      'codeName' => 'NLPDropoutAC',
      'committee' => $committee,
      'source' => 'NL display',
    ];
    if ($askStatus == 'Dropout') {
      $request['action'] = 'Apply';
      $this->apiActivistCodesObj->setApiActivistCode($request);
    } elseif($currentStatus['asked'] == 'Dropout') {
      $request['action'] = 'Remove';
      $this->apiActivistCodesObj->setApiActivistCode($request);
    }
    // '—' is the "not set" sentinel; it has no VAN survey response equivalent.
    if ($askStatus !== NlpNls::DASH) {
      $surveyResponse = [
        'type' => 'nlParticipation',
        'vanid' => $mcid,
        'responseName' => $askStatus,
        'dateCanvassed' => date(DATE_ATOM, time()),
      ];
      $this->apiSurveyQuestionObj->reportSurveyResponse($surveyResponse,$committee);
    }
  }

  /** * * * * * * * * * * * * * * * * * * * * * * * * * * * * * *
   * getProgress
   *
   * Create an associate array with the progress of the NL to make contact with
   * the voters on the turf, the progress on making face-to-face contact, and
   * the number of doors.
   *
   * @param int $mcid
   * @param array $progress - voter counts keyed by mcid, from getNlsProgress.
   * @param array $doorCounts - door counts keyed by mcid, from getDoorCounts.
   * @return array
   */
  function getProgress(int $mcid, array $progress, array $doorCounts): array
  {
    if(empty($progress[$mcid]['voterCount'])) {
      return ['attempts' => 0, 'contacts' => 0, 'voterCount' => 0];
    }
    $nlProgress = $progress[$mcid];
    $nlProgress['doorCount'] = $doorCounts[$mcid] ?? 0;
    return $nlProgress;
  }

}
